import { Page, Section, StatusBadge, Textarea } from '@/components/content/ui';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, useForm } from '@inertiajs/react';
import { Check, Minus } from 'lucide-react';
import { useMemo, useState } from 'react';

type PackItem = { type: string; label: string; status: string };
type TopicRow = {
    id: number;
    title: string;
    script_id: number | null;
    pack: PackItem[];
    scenes: { approved: number; total: number };
    video: { id: number; status: string; sample: boolean; seconds: number } | null;
    traps: number;
    levels: Record<string, number>;
    checks: Record<string, boolean>;
    complete: boolean;
};
type Review = {
    id: number;
    user_id: number;
    judge: string;
    scores: Record<string, number>;
    verdict: 'go' | 'fix';
    comment: string | null;
    at: string;
};
type Chapter = {
    unit: { id: number; title: string; label: string | null; subject: string | null; exam: string | null };
    topics: TopicRow[];
    summary: {
        topics: number;
        complete: number;
        lessons: number;
        minutes: number;
        models: { approved: number; total: number };
        usage: { tts_characters: number; avatar_seconds: number; render_seconds: number };
        cost_rupees: number | null;
        cost_per_lesson: number | null;
    };
    reviews: { items: Review[]; averages: Record<string, number | null>; go: number; fix: number };
};
type Props = {
    chapters: Chapter[];
    criteria: Record<string, string>;
    target: number;
    rates: Record<string, number | null>;
    choices: { id: number; label: string }[];
    selected: number[];
    decision: { verdict: 'go' | 'fix'; note: string | null; by: string; at: string } | null;
    me: number;
    manage: boolean;
};

const PACK_SHORT: Record<string, string> = {
    notes: 'N',
    key_formulas: 'F',
    flashcards: 'C',
    tips: 'T',
    traps: 'Tr',
    examiner_card: 'E',
    lesson_script: 'S',
};
const PACK_TONE: Record<string, string> = {
    approved: 'bg-emerald-600 text-white',
    in_review: 'bg-amber-200 text-amber-900',
    changes_requested: 'bg-orange-200 text-orange-900',
    draft: 'bg-slate-200 text-slate-700',
    missing: 'bg-white text-slate-400 ring-1 ring-slate-200 ring-inset',
};

function Tick({ ok }: { ok: boolean }) {
    return ok ? <Check className="size-4 text-emerald-700" aria-label="Done" /> : <Minus className="size-4 text-slate-400" aria-label="Not yet" />;
}

function ChapterCard({ c, criteria, target, me }: { c: Chapter; criteria: Record<string, string>; target: number; me: number }) {
    const mine = c.reviews.items.find((r) => r.user_id === me);
    const form = useForm({
        scores: Object.fromEntries(Object.keys(criteria).map((k) => [k, mine?.scores[k] ?? 0])) as Record<string, number>,
        verdict: (mine?.verdict ?? '') as 'go' | 'fix' | '',
        comment: mine?.comment ?? '',
    });
    const s = c.summary;
    const filled = Object.values(form.data.scores).every((v) => v > 0) && form.data.verdict !== '';

    return (
        <Section
            title={
                <span>
                    {c.unit.subject} · {c.unit.label ? `${c.unit.label} ` : ''}
                    {c.unit.title}
                </span>
            }
            description={`${c.unit.exam ?? ''} · ${s.complete} of ${s.topics} topics complete`}
        >
            <dl className="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-5">
                {[
                    ['Topics complete', `${s.complete} / ${s.topics}`],
                    ['Lesson videos', `${s.lessons} · ${s.minutes} min`],
                    ['3D models approved', `${s.models.approved} / ${s.models.total}`],
                    ['Production cost', s.cost_rupees != null ? `₹${s.cost_rupees.toLocaleString('en-IN')}` : 'Enter rates'],
                    ['Cost per lesson', s.cost_per_lesson != null ? `₹${s.cost_per_lesson.toLocaleString('en-IN')}` : '—'],
                ].map(([k, v]) => (
                    <div key={k} className="rounded-lg bg-[var(--brand-ink)]/[0.04] px-3 py-2.5">
                        <dt className="text-muted-foreground text-xs">{k}</dt>
                        <dd className="text-lg font-semibold tabular-nums">{v}</dd>
                    </div>
                ))}
            </dl>

            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground text-left text-xs">
                        <tr className="border-b">
                            <th className="py-2 pr-3 font-medium">Topic</th>
                            <th className="py-2 pr-3 font-medium" title="Notes, Formulas, Cards, Tips, Traps, Examiner card, Script">
                                Topic pack
                            </th>
                            <th className="py-2 pr-3 font-medium">Scenes</th>
                            <th className="py-2 pr-3 font-medium">Lesson video</th>
                            <th className="py-2 pr-3 font-medium">Trap clips</th>
                            <th className="py-2 pr-3 font-medium">Questions L1–L5 (target {target} each)</th>
                            <th className="py-2 font-medium">Ready</th>
                        </tr>
                    </thead>
                    <tbody>
                        {c.topics.length === 0 && (
                            <tr>
                                <td colSpan={7} className="text-muted-foreground py-6">
                                    No topics in this chapter yet. Confirm the syllabus import and generate the topic packs.
                                </td>
                            </tr>
                        )}
                        {c.topics.map((t) => (
                            <tr key={t.id} className="border-b last:border-0">
                                <td className="py-2.5 pr-3">
                                    {t.script_id ? (
                                        <Link href={`/lessons/${t.script_id}`} className="font-medium hover:underline">
                                            {t.title}
                                        </Link>
                                    ) : (
                                        <span className="font-medium">{t.title}</span>
                                    )}
                                </td>
                                <td className="py-2.5 pr-3">
                                    <div className="flex gap-1">
                                        {t.pack.map((p) => (
                                            <span
                                                key={p.type}
                                                title={`${p.label}: ${p.status.replaceAll('_', ' ')}`}
                                                className={`inline-flex h-6 min-w-6 items-center justify-center rounded px-1 text-[11px] font-semibold ${PACK_TONE[p.status] ?? PACK_TONE.draft}`}
                                            >
                                                {PACK_SHORT[p.type]}
                                            </span>
                                        ))}
                                    </div>
                                </td>
                                <td className="py-2.5 pr-3 tabular-nums">
                                    {t.scenes.approved} / {t.scenes.total}
                                </td>
                                <td className="py-2.5 pr-3">
                                    {t.video ? (
                                        <Link href={`/videos/${t.video.id}`} className="inline-flex items-center gap-1.5">
                                            {t.video.status === 'ready' ? (
                                                <span className="text-xs font-semibold">Built, not reviewed</span>
                                            ) : (
                                                <StatusBadge status={t.video.status} />
                                            )}
                                            {t.video.sample && <span className="text-xs text-amber-700">sample voice</span>}
                                        </Link>
                                    ) : (
                                        <span className="text-muted-foreground text-xs">Not built</span>
                                    )}
                                </td>
                                <td className="py-2.5 pr-3 tabular-nums">{t.traps}</td>
                                <td className="py-2.5 pr-3">
                                    <div className="flex gap-1">
                                        {Object.entries(t.levels).map(([l, n]) => (
                                            <span
                                                key={l}
                                                title={`L${l}: ${n} approved`}
                                                className={`inline-flex h-6 min-w-8 items-center justify-center rounded text-[11px] font-semibold tabular-nums ${n >= target ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-800'}`}
                                            >
                                                {n}
                                            </span>
                                        ))}
                                    </div>
                                </td>
                                <td className="py-2.5">
                                    <Tick ok={t.complete} />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <div className="mt-8 grid gap-8 lg:grid-cols-2">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`/gate/units/${c.unit.id}/score`, { preserveScroll: true });
                    }}
                    className="grid gap-4"
                >
                    <h3 className="font-semibold">Your scorecard</h3>
                    {s.complete < s.topics && (
                        <p className="text-muted-foreground -mt-2 text-sm">
                            {s.topics - s.complete} topic{s.topics - s.complete === 1 ? ' is' : 's are'} not complete yet. You can score what is ready
                            now and update later.
                        </p>
                    )}
                    {Object.entries(criteria).map(([k, label]) => (
                        <fieldset key={k} className="grid gap-1.5">
                            <legend className="text-sm">{label}</legend>
                            <div className="flex gap-1.5" role="radiogroup">
                                {[1, 2, 3, 4, 5].map((n) => (
                                    <button
                                        key={n}
                                        type="button"
                                        role="radio"
                                        aria-checked={form.data.scores[k] === n}
                                        onClick={() => form.setData('scores', { ...form.data.scores, [k]: n })}
                                        className={`size-9 rounded-md border text-sm font-semibold ${form.data.scores[k] === n ? 'border-[var(--primary)] bg-[var(--primary)] text-white' : 'bg-white'}`}
                                    >
                                        {n}
                                    </button>
                                ))}
                            </div>
                        </fieldset>
                    ))}
                    <fieldset className="grid gap-1.5">
                        <legend className="text-sm">Verdict</legend>
                        <div className="flex gap-2">
                            {(['go', 'fix'] as const).map((v) => (
                                <button
                                    key={v}
                                    type="button"
                                    aria-pressed={form.data.verdict === v}
                                    onClick={() => form.setData('verdict', v)}
                                    className={`rounded-md border px-4 py-2 text-sm font-semibold ${form.data.verdict === v ? (v === 'go' ? 'border-emerald-700 bg-emerald-700 text-white' : 'border-orange-600 bg-orange-600 text-white') : 'bg-white'}`}
                                >
                                    {v === 'go' ? 'Go' : 'Fix first'}
                                </button>
                            ))}
                        </div>
                    </fieldset>
                    <div className="grid gap-1.5">
                        <Label htmlFor={`comment-${c.unit.id}`}>Comments {form.data.verdict === 'fix' && '(what needs fixing)'}</Label>
                        <Textarea
                            id={`comment-${c.unit.id}`}
                            rows={3}
                            value={form.data.comment}
                            onChange={(e) => form.setData('comment', e.target.value)}
                        />
                        <InputError message={form.errors.comment} />
                    </div>
                    <div>
                        <Button disabled={!filled || form.processing}>{mine ? 'Update scorecard' : 'Save scorecard'}</Button>
                    </div>
                </form>

                <div className="grid h-fit gap-3">
                    <h3 className="font-semibold">
                        Judges · {c.reviews.go} go, {c.reviews.fix} fix first
                    </h3>
                    {c.reviews.items.length === 0 ? (
                        <p className="text-muted-foreground text-sm">No scorecards yet.</p>
                    ) : (
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left text-xs">
                                <tr className="border-b">
                                    <th className="py-2 pr-2 font-medium">Judge</th>
                                    {Object.keys(criteria).map((k) => (
                                        <th key={k} className="py-2 pr-2 font-medium" title={criteria[k]}>
                                            {criteria[k].split(' ')[0]}
                                        </th>
                                    ))}
                                    <th className="py-2 font-medium">Verdict</th>
                                </tr>
                            </thead>
                            <tbody>
                                {c.reviews.items.map((r) => (
                                    <tr key={r.id} className="border-b align-top">
                                        <td className="py-2 pr-2">
                                            {r.judge}
                                            {r.comment && <div className="text-muted-foreground max-w-56 text-xs">{r.comment}</div>}
                                        </td>
                                        {Object.keys(criteria).map((k) => (
                                            <td key={k} className="py-2 pr-2 tabular-nums">
                                                {r.scores[k]}
                                            </td>
                                        ))}
                                        <td className={`py-2 font-semibold ${r.verdict === 'go' ? 'text-emerald-700' : 'text-orange-700'}`}>
                                            {r.verdict === 'go' ? 'Go' : 'Fix'}
                                        </td>
                                    </tr>
                                ))}
                                <tr className="font-semibold">
                                    <td className="py-2 pr-2">Average</td>
                                    {Object.keys(criteria).map((k) => (
                                        <td key={k} className="py-2 pr-2 tabular-nums">
                                            {c.reviews.averages[k] ?? '—'}
                                        </td>
                                    ))}
                                    <td />
                                </tr>
                            </tbody>
                        </table>
                    )}
                </div>
            </div>
        </Section>
    );
}

function Setup({ choices, selected, target }: { choices: Props['choices']; selected: number[]; target: number }) {
    const [q, setQ] = useState('');
    const form = useForm({ unit_ids: selected, target });
    const list = useMemo(() => {
        const words = q.toLowerCase().split(/\s+/).filter(Boolean);
        return choices.filter((c) => form.data.unit_ids.includes(c.id) || words.every((w) => c.label.toLowerCase().includes(w))).slice(0, 40);
    }, [q, choices, form.data.unit_ids]);

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post('/gate/units', { preserveScroll: true });
            }}
            className="grid gap-3"
        >
            <Input placeholder="Search chapters, e.g. ray optics or cell" value={q} onChange={(e) => setQ(e.target.value)} className="max-w-md" />
            <div className="grid max-h-64 gap-1.5 overflow-y-auto rounded-md border p-3">
                {list.length === 0 && <p className="text-muted-foreground text-sm">No chapters match. Import a syllabus first.</p>}
                {list.map((c) => (
                    <label key={c.id} className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.data.unit_ids.includes(c.id)}
                            onCheckedChange={() =>
                                form.setData(
                                    'unit_ids',
                                    form.data.unit_ids.includes(c.id) ? form.data.unit_ids.filter((x) => x !== c.id) : [...form.data.unit_ids, c.id],
                                )
                            }
                        />
                        {c.label}
                    </label>
                ))}
            </div>
            <InputError message={form.errors.unit_ids} />
            <div className="flex items-end gap-3">
                <div className="grid gap-1">
                    <Label htmlFor="target" className="text-xs">
                        Approved questions needed per level
                    </Label>
                    <Input
                        id="target"
                        type="number"
                        min={1}
                        max={50}
                        className="w-28"
                        value={form.data.target}
                        onChange={(e) => form.setData('target', Number(e.target.value))}
                    />
                </div>
                <Button disabled={form.processing}>Save chapters</Button>
            </div>
        </form>
    );
}

function Rates({ rates }: { rates: Props['rates'] }) {
    const form = useForm<Record<string, string>>(Object.fromEntries(Object.entries(rates).map(([k, v]) => [k, v == null ? '' : String(v)])));
    const labels: Record<string, string> = {
        voice_per_million_chars: 'Voice: ₹ per 1 million characters',
        presenter_per_minute: 'Presenter (HeyGen): ₹ per minute',
        render_per_hour: 'Rendering server: ₹ per hour',
    };
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post('/gate/rates', { preserveScroll: true });
            }}
            className="flex flex-wrap items-end gap-3"
        >
            {Object.keys(labels).map((k) => (
                <div key={k} className="grid gap-1">
                    <Label htmlFor={k} className="text-xs">
                        {labels[k]}
                    </Label>
                    <Input
                        id={k}
                        type="number"
                        min={0}
                        step="0.01"
                        className="w-48"
                        value={form.data[k]}
                        onChange={(e) => form.setData(k, e.target.value)}
                    />
                </div>
            ))}
            <Button variant="outline" disabled={form.processing}>
                Save rates
            </Button>
        </form>
    );
}

export default function GateIndex({ chapters, criteria, target, rates, choices, selected, decision, me, manage }: Props) {
    const decide = useForm({ verdict: decision?.verdict ?? 'go', note: decision?.note ?? '' });

    return (
        <Page
            title="Gate 1 — pilot chapters"
            breadcrumbs={[{ title: 'Gate 1', href: '/gate' }]}
            description="One finished chapter per subject (Physics ray optics, Biology cell structure). Every topic needs an approved pack, approved scenes, an approved lesson video, trap clips and questions at every level. Srini and the experts then score it: go, or fix before the student app is built."
        >
            {decision && (
                <div
                    className={`rounded-lg border px-4 py-3 text-sm ${decision.verdict === 'go' ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-orange-200 bg-orange-50 text-orange-900'}`}
                >
                    <b>{decision.verdict === 'go' ? 'Gate 1 passed.' : 'Gate 1: fix first.'}</b> {decision.note}{' '}
                    <span className="opacity-75">
                        ({decision.by}, {decision.at})
                    </span>
                </div>
            )}

            {manage && (
                <Section title="Pilot chapters" description="Choose the chapters being judged.">
                    <Setup choices={choices} selected={selected} target={target} />
                </Section>
            )}

            {chapters.length === 0 && (
                <Section>
                    <p className="text-muted-foreground text-sm">No pilot chapters chosen yet.</p>
                </Section>
            )}
            {chapters.map((c) => (
                <ChapterCard key={c.unit.id} c={c} criteria={criteria} target={target} me={me} />
            ))}

            {manage && (
                <Section
                    title="Production cost rates"
                    description="Turns each build’s voice characters, presenter minutes and render time into rupees, for the cost-per-lesson figure."
                >
                    <Rates rates={rates} />
                </Section>
            )}

            {manage && chapters.length > 0 && (
                <Section title="HQ decision">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            decide.post('/gate/decision', { preserveScroll: true });
                        }}
                        className="grid max-w-2xl gap-3"
                    >
                        <div className="flex gap-4">
                            {(['go', 'fix'] as const).map((v) => (
                                <label key={v} className="flex items-center gap-2 text-sm">
                                    <input
                                        type="radio"
                                        name="verdict"
                                        checked={decide.data.verdict === v}
                                        onChange={() => decide.setData('verdict', v)}
                                    />
                                    {v === 'go' ? 'Go — start the student app' : 'Fix first'}
                                </label>
                            ))}
                        </div>
                        <Textarea
                            rows={3}
                            value={decide.data.note}
                            onChange={(e) => decide.setData('note', e.target.value)}
                            placeholder="Note for the team"
                            aria-label="Note for the team"
                        />
                        <InputError message={decide.errors.verdict} />
                        <div>
                            <Button disabled={decide.processing}>Record decision</Button>
                        </div>
                    </form>
                </Section>
            )}
        </Page>
    );
}
