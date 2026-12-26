import type { LiteSetting } from './deviceTier';
import type { ApiClient, ClientReport, Lesson, OfflineSitting, PlanDay, PracticePack } from '@mva/shared';
import { getRandomBytes } from 'expo-crypto';
import { Directory, File, Paths } from 'expo-file-system';
import * as Network from 'expo-network';
import { applyPackChanges } from './offlinePractice';
import { expiresAt, isExpired, lessonsAhead, mayDownload, outboxDecision, practiceAhead } from './offlineRules';
import { report } from './reporting';
import { storage } from './storage';
import { fromBase64, fromUtf8, open, seal, toBase64, utf8 } from './vault';

/**
 * Offline lessons on Android and iOS (Sprint 4B part 2). Lessons and their 3D models are saved
 * encrypted in the app's private folder, work for 7 days, and are removed once watched.
 * Progress made offline waits in an outbox and is sent when the phone is back online.
 */
export const offlineSupported = true;

export interface DownloadMeta {
  id: number;
  title: string;
  subject: string;
  bytes: number;
  version: number;
  saved_at: string;
  expires_at: string;
  models: number[];
}

const KEY = 'mva.vault.key';
const SETTINGS = 'mva.offline.settings';
const root = () => {
  const d = new Directory(Paths.document, 'mva-offline');
  if (!d.exists) d.create({ intermediates: true, idempotent: true });
  return d;
};
const json = (name: string) => new File(root(), name);

async function vaultKey(): Promise<Uint8Array> {
  const saved = await storage.get(KEY);
  if (saved) return fromBase64(saved);
  const key = getRandomBytes(32);
  await storage.set(KEY, toBase64(key));
  return key;
}

async function writeSealed(file: File, key: Uint8Array, bytes: Uint8Array): Promise<void> {
  if (file.exists) file.delete();
  file.create();
  await file.write(seal(key, bytes, getRandomBytes(12)));
}

/** Phone settings: downloads on mobile data (Sprint 4) and light mode (Sprint 8D). */
export interface PhoneSettings {
  mobileData: boolean;
  lite: LiteSetting;
  /** A lesson once had to step down because this phone was too slow. */
  steppedDown: boolean;
}
const DEFAULTS: PhoneSettings = { mobileData: false, lite: 'auto', steppedDown: false };

export async function getSettings(): Promise<PhoneSettings> {
  try {
    return { ...DEFAULTS, ...JSON.parse((await storage.get(SETTINGS)) ?? '{}') };
  } catch {
    return DEFAULTS;
  }
}

/** Changes some settings and keeps the rest. */
export async function setSettings(s: Partial<PhoneSettings>): Promise<void> {
  await storage.set(SETTINGS, JSON.stringify({ ...(await getSettings()), ...s }));
}

export async function canDownloadNow(): Promise<boolean> {
  const net = await Network.getNetworkStateAsync();
  const { mobileData } = await getSettings();
  return mayDownload(net.type, !!net.isConnected, mobileData);
}

export function listDownloads(): DownloadMeta[] {
  return root()
    .list()
    .filter((x): x is Directory => x instanceof Directory)
    .map((d) => {
      try {
        return JSON.parse(new File(d, 'meta.json').textSync()) as DownloadMeta;
      } catch {
        return null;
      }
    })
    .filter((m): m is DownloadMeta => m !== null)
    .sort((a, b) => a.saved_at.localeCompare(b.saved_at));
}

export function removeDownload(id: number): void {
  const d = new Directory(root(), String(id));
  if (d.exists) d.delete();
}

/** Expired copies (older than 7 days) are removed; they download again when needed. */
export function cleanup(now = new Date()): void {
  for (const m of listDownloads()) if (isExpired(m.expires_at, now)) removeDownload(m.id);
}

export async function downloadLesson(api: ApiClient, id: number): Promise<DownloadMeta> {
  const { lesson } = await api.lesson(id, true);
  const key = await vaultKey();
  const dir = new Directory(root(), String(id));
  if (dir.exists) dir.delete();
  dir.create({ intermediates: true });
  for (const m of lesson.models) {
    const tmp = new File(Paths.cache, `mva-model-${m.id}.glb`);
    if (tmp.exists) tmp.delete();
    const got = await File.downloadFileAsync(m.url, tmp);
    await writeSealed(new File(dir, `m-${m.id}.bin`), key, await got.bytes());
    got.delete();
  }
  const copy: Lesson = { ...lesson, video: null, models: lesson.models.map((m) => ({ ...m, url: '' })) };
  await writeSealed(new File(dir, 'lesson.bin'), key, utf8(JSON.stringify(copy)));
  const now = new Date();
  const meta: DownloadMeta = {
    id,
    title: lesson.title,
    subject: lesson.subject,
    bytes: lesson.download.bytes,
    version: lesson.download.version,
    saved_at: now.toISOString(),
    expires_at: expiresAt(now),
    models: lesson.models.map((m) => m.id),
  };
  new File(dir, 'meta.json').write(JSON.stringify(meta));
  return meta;
}

/** A downloaded lesson with its 3D models ready for the player (data URLs), or null. */
export async function loadDownloaded(id: number): Promise<{ lesson: Lesson; models: Record<string, string> } | null> {
  const dir = new Directory(root(), String(id));
  const metaFile = new File(dir, 'meta.json');
  if (!metaFile.exists) return null;
  try {
    const meta = JSON.parse(await metaFile.text()) as DownloadMeta;
    if (isExpired(meta.expires_at, new Date())) {
      removeDownload(id);
      return null;
    }
    const key = await vaultKey();
    const lesson = JSON.parse(fromUtf8(open(key, await new File(dir, 'lesson.bin').bytes()))) as Lesson;
    const models: Record<string, string> = {};
    for (const mid of meta.models) {
      models[String(mid)] = `data:model/gltf-binary;base64,${toBase64(open(key, await new File(dir, `m-${mid}.bin`).bytes()))}`;
    }
    return { lesson, models };
  } catch {
    removeDownload(id); // damaged or from an older key: fetch it again online
    return null;
  }
}

// ---- Practice packs (Sprint 5D): questions with answers, encrypted, for practice without a signal ----

const packs = () => {
  const d = new Directory(root(), 'practice');
  if (!d.exists) d.create({ intermediates: true, idempotent: true });
  return d;
};

export async function downloadPracticePack(api: ApiClient, unitId: number): Promise<void> {
  const pack = await api.practicePack(unitId);
  await writeSealed(new File(packs(), `${unitId}.bin`), await vaultKey(), utf8(JSON.stringify(pack)));
  new File(packs(), `${unitId}.json`).write(
    JSON.stringify({ saved_at: new Date().toISOString(), expires_at: expiresAt(new Date()), version: pack.version }),
  );
}

/** The chapter's practice pack, or null when none is on the phone (or it is older than 7 days). */
export async function loadPracticePack(unitId: number): Promise<PracticePack | null> {
  const meta = new File(packs(), `${unitId}.json`);
  if (!meta.exists) return null;
  try {
    const { expires_at } = JSON.parse(await meta.text()) as { expires_at: string };
    if (isExpired(expires_at, new Date())) throw new Error('expired');
    return JSON.parse(fromUtf8(open(await vaultKey(), await new File(packs(), `${unitId}.bin`).bytes()))) as PracticePack;
  } catch {
    for (const f of [meta, new File(packs(), `${unitId}.bin`)]) if (f.exists) f.delete();
    return null;
  }
}

/**
 * Sprint 13D: every practice pack on the phone asks what changed since it was saved, so a fixed
 * question is fixed offline too and hidden ones disappear. Returns how many packs changed.
 */
export async function refreshPracticePacks(api: ApiClient): Promise<number> {
  let changed = 0;
  for (const f of packs().list()) {
    if (!(f instanceof File) || !f.name.endsWith('.json')) continue;
    const unitId = Number(f.name.replace('.json', ''));
    const pack = await loadPracticePack(unitId);
    if (!pack) continue;
    try {
      const { saved_at } = JSON.parse(await f.text()) as { saved_at: string };
      const changes = await api.packChanges(
        unitId,
        pack.questions.map((x) => x.id),
        saved_at,
      );
      if (changes.version === pack.version && changes.add.length === 0 && changes.remove.length === 0 && changes.replace.length === 0)
        continue;
      await savePack(applyPackChanges(pack, changes), JSON.parse(await f.text()) as { expires_at: string });
      changed++;
    } catch {
      /* try again next time */
    }
  }
  return changed;
}

async function savePack(pack: PracticePack, meta: { expires_at: string }): Promise<void> {
  await writeSealed(new File(packs(), `${pack.unit_id}.bin`), await vaultKey(), utf8(JSON.stringify(pack)));
  const m = new File(packs(), `${pack.unit_id}.json`);
  if (m.exists) m.delete();
  m.create();
  m.write(JSON.stringify({ saved_at: new Date().toISOString(), expires_at: meta.expires_at, version: pack.version }));
}

/** Downloads the next few days' lessons and practice packs that are not on the phone yet. Returns how many lessons were saved. */
export async function downloadAhead(api: ApiClient): Promise<number> {
  cleanup();
  if (!(await canDownloadNow())) return 0;
  const have = new Set(listDownloads().map((m) => m.id));
  await refreshPracticePacks(api);
  const { days } = await api.planWeek();
  for (const unitId of practiceAhead(days)) {
    if (await loadPracticePack(unitId)) continue;
    try {
      await downloadPracticePack(api, unitId);
    } catch {
      /* try again next time */
    }
  }
  let saved = 0;
  for (const id of lessonsAhead(days)) {
    if (have.has(id)) continue;
    try {
      await downloadLesson(api, id);
      saved++;
    } catch {
      /* try again next time */
    }
  }
  return saved;
}

// ---- Outbox: progress and "done" taps made offline, sent when back online ----

type OutItem = (
  | { kind: 'progress'; lesson: number; body: Parameters<ApiClient['lessonProgress']>[1] }
  | { kind: 'done'; task: number }
  | { kind: 'practice'; sitting: OfflineSitting }
) & { tries?: number };

function readOutbox(): OutItem[] {
  const f = json('outbox.json');
  try {
    return f.exists ? (JSON.parse(f.textSync()) as OutItem[]) : [];
  } catch {
    return [];
  }
}

function writeOutbox(items: OutItem[]): void {
  const f = json('outbox.json');
  if (f.exists) f.delete();
  f.create();
  f.write(JSON.stringify(items));
}

export function queue(item: OutItem): void {
  writeOutbox([...readOutbox(), item].slice(-500));
}

export async function flush(api: ApiClient): Promise<number> {
  const items = readOutbox();
  const left: OutItem[] = [];
  for (const item of items) {
    try {
      if (item.kind === 'progress') await api.lessonProgress(item.lesson, item.body);
      else if (item.kind === 'practice') await api.practiceSync([item.sitting]);
      else await api.completeTask(item.task);
    } catch (e) {
      const status = (e as { status?: number }).status;
      const tries = (item.tries ?? 0) + (status === undefined ? 0 : 1);
      // Sprint 15A: server trouble is retried; a refusal is reported and dropped so it never blocks the rest.
      if (outboxDecision(status, tries) === 'keep') left.push({ ...item, tries });
      else report({ kind: 'sync', message: `${item.kind} (${status})`, screen: 'outbox' });
    }
  }
  writeOutbox(left);
  return items.length - left.length;
}

// ---- Sprint 15A: crash reports survive the crash: written here, sent on the next start ----

export function saveCrash(r: ClientReport): void {
  const f = json('crashes.json');
  let list: ClientReport[] = [];
  try {
    list = f.exists ? (JSON.parse(f.textSync()) as ClientReport[]) : [];
  } catch {
    list = [];
  }
  if (f.exists) f.delete();
  f.create();
  f.write(JSON.stringify([...list, r].slice(-10)));
}

export function takeCrashes(): ClientReport[] {
  const f = json('crashes.json');
  if (!f.exists) return [];
  try {
    return JSON.parse(f.textSync()) as ClientReport[];
  } catch {
    return [];
  } finally {
    f.delete();
  }
}

// ---- Tests in progress (Sprint 6): answers kept on the phone so nothing is lost offline ----

export function saveTestState(id: number, state: unknown): void {
  const f = json(`test-${id}.json`);
  if (f.exists) f.delete();
  f.create();
  f.write(JSON.stringify(state));
}

export function loadTestState<T>(id: number): T | null {
  const f = json(`test-${id}.json`);
  try {
    return f.exists ? (JSON.parse(f.textSync()) as T) : null;
  } catch {
    return null;
  }
}

export function clearTestState(id: number): void {
  const f = json(`test-${id}.json`);
  if (f.exists) f.delete();
}

// ---- Today's plan, kept for offline mornings ----

export function cachePlan(day: PlanDay): void {
  const f = json('today.json');
  if (f.exists) f.delete();
  f.create();
  f.write(JSON.stringify(day));
}

export function cachedPlan(): PlanDay | null {
  const f = json('today.json');
  try {
    return f.exists ? (JSON.parse(f.textSync()) as PlanDay) : null;
  } catch {
    return null;
  }
}

/**
 * Sprint 23F: on a shared tablet, one student's own things go when they switch out: their unsent
 * answers are sent first, then today's plan and tests in progress are removed. Downloaded lessons
 * and practice packs stay for the next student, which saves data.
 */
export async function wipePersonal(api: ApiClient): Promise<void> {
  await flush(api).catch(() => 0);
  for (const f of root().list()) {
    if (f instanceof File && (f.name === 'outbox.json' || f.name === 'today.json' || /^test-\d+\.json$/.test(f.name))) f.delete();
  }
}

/** Removes everything offline (sign-out on this phone). */
export async function wipe(): Promise<void> {
  const d = new Directory(Paths.document, 'mva-offline');
  if (d.exists) d.delete();
  await storage.remove(KEY);
}
