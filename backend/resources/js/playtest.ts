/**
 * Video playback field test (Sprint 2D). Testers open this page on their own phone, on their
 * own network, and play the same lessons from each provider in a shuffled order. Providers
 * are hidden ("Video 1, 2 …") so testers judge the picture, not the brand.
 *
 * Measured per round: time from play to first picture, number and length of stalls, seconds
 * watched, picture height (HLS rounds), and the tester's answers. Kept dependency-light: hls.js
 * and VdoCipher's player script load only when a round needs them.
 */

export {};

type Round = { video_id: number; provider: 'bunny' | 'vdocipher' | 'mva'; title: string };
type Config = { code: string; title: string; watch: number; rounds: Round[]; networks: Record<string, string> };
type Profile = { tester: string; place: string; network: string; phone: string };
type Playback = { type: 'hls' | 'embed' | 'vdocipher'; hls?: string | null; embed?: string; otp?: string; playbackInfo?: string; message?: string };
type Result = {
    startup_ms: number | null;
    stalls: number;
    stall_ms: number;
    watched_seconds: number;
    avg_height: number | null;
    min_height: number | null;
    failed: boolean;
    error: string | null;
};

type ProxyVideo = {
    addEventListener: (e: string, f: () => void) => void;
    play: () => unknown;
    pause: () => unknown;
};
declare global {
    interface Window {
        PLAYTEST: Config;
        VdoPlayer?: { getInstance: (iframe: HTMLIFrameElement) => { video: ProxyVideo } };
    }
}

const cfg = window.PLAYTEST;
const app = document.getElementById('app') as HTMLElement;
const storeKey = `mva-playtest-${cfg.code}`;
const START_TIMEOUT_MS = 45000;

const esc = (s: string) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c] as string);

type Saved = { profile?: Profile; order?: number[]; done?: number };
const load = (): Saved => {
    try {
        return JSON.parse(localStorage.getItem(storeKey) ?? '{}') as Saved;
    } catch {
        return {};
    }
};
const save = (s: Saved) => {
    try {
        localStorage.setItem(storeKey, JSON.stringify(s));
    } catch {
        /* private mode: progress is kept only for this visit */
    }
};

/** Same lessons in order; providers shuffled within each lesson so no provider always goes first. */
function shuffledOrder(): number[] {
    const byLesson = new Map<number, number[]>();
    cfg.rounds.forEach((r, i) => byLesson.set(r.video_id, [...(byLesson.get(r.video_id) ?? []), i]));
    return [...byLesson.values()].flatMap((idx) =>
        idx
            .map((v) => [Math.random(), v] as const)
            .sort((a, b) => a[0] - b[0])
            .map(([, v]) => v),
    );
}

function connection() {
    const c = (navigator as Navigator & { connection?: { effectiveType?: string; downlink?: number; rtt?: number } }).connection;
    return c ? { type: c.effectiveType ?? null, downlink: c.downlink ?? null, rtt: c.rtt ?? null } : null;
}

async function send(url: string, body: unknown) {
    const token = (document.querySelector('meta[name=csrf-token]') as HTMLMetaElement).content;
    const res = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });
    if (!res.ok) throw new Error(`Could not send (${res.status})`);
}

function loadScript(src: string): Promise<void> {
    return new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = src;
        s.onload = () => resolve();
        s.onerror = () => reject(new Error('Could not load the player'));
        document.head.appendChild(s);
    });
}

/* ---------- Screen 1: who and where ---------- */

function intro(state: Saved) {
    const p: Profile = state.profile ?? { tester: '', place: '', network: '', phone: '' };
    const minutes = Math.ceil((cfg.rounds.length * (cfg.watch + 40)) / 60);
    app.innerHTML = `
        <h1>${esc(cfg.title)}</h1>
        <p>Thank you for helping! You will watch ${cfg.rounds.length} short videos (about ${minutes} minutes) and answer two quick questions after each.</p>
        <p class="muted">Please use <b>mobile data</b>, as students would. Keep the screen on and stay in one place.</p>
        <label for="tester">Your name</label><input id="tester" autocomplete="name" value="${esc(p.tester)}">
        <label for="place">Village or town</label><input id="place" value="${esc(p.place)}">
        <label id="netl">Network</label>
        <div class="chips" role="group" aria-labelledby="netl">${Object.entries(cfg.networks)
            .map(([k, v]) => `<button type="button" class="chip" data-net="${k}" aria-pressed="${p.network === k}">${esc(v)}</button>`)
            .join('')}</div>
        <label for="phone">Phone model <span class="muted">(for example Redmi 12C)</span></label><input id="phone" value="${esc(p.phone)}">
        <button class="go" id="start" disabled>Start</button>`;
    const field = (id: string) => app.querySelector<HTMLInputElement>(`#${id}`) as HTMLInputElement;
    const ready = () => ((app.querySelector('#start') as HTMLButtonElement).disabled = !(field('tester').value.trim() && p.network));
    app.querySelectorAll<HTMLButtonElement>('[data-net]').forEach((b) =>
        b.addEventListener('click', () => {
            p.network = b.dataset.net as string;
            app.querySelectorAll('[data-net]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
            ready();
        }),
    );
    field('tester').addEventListener('input', ready);
    ready();
    (app.querySelector('#start') as HTMLButtonElement).addEventListener('click', () => {
        state.profile = {
            tester: field('tester').value.trim(),
            place: field('place').value.trim(),
            network: p.network,
            phone: field('phone').value.trim(),
        };
        state.order ??= shuffledOrder();
        state.done ??= 0;
        save(state);
        next(state);
    });
}

/* ---------- Screen 2: one round ---------- */

function next(state: Saved) {
    const order = state.order as number[];
    const i = state.done ?? 0;
    if (i >= order.length) return finished(state);
    void round(state, cfg.rounds[order[i]], i + 1, order.length);
}

async function round(state: Saved, r: Round, n: number, total: number) {
    app.innerHTML = `
        <p class="muted">Video ${n} of ${total}</p>
        <h1>${esc(r.title)}</h1>
        <div class="stage" id="stage"><span class="badge" id="badge">Getting ready…</span></div>
        <div class="bar"><i id="bar"></i></div>
        <div class="row"><span id="state">Tap play to start</span><span id="time"></span></div>
        <p class="err" id="err" hidden></p>
        <button class="link" id="skip">It did not play — skip</button>`;
    const stage = app.querySelector('#stage') as HTMLElement;
    const badge = app.querySelector('#badge') as HTMLElement;
    const say = (s: string) => ((app.querySelector('#state') as HTMLElement).textContent = s);

    const m = { t0: 0, first: 0, stalls: 0, stallMs: 0, stallStart: 0, playMs: 0, playStart: 0, heights: [] as number[], done: false };
    let stop: () => void = () => {};
    let timer = 0;
    const tick = window.setInterval(() => {
        const watched = (m.playMs + (m.playStart ? performance.now() - m.playStart : 0)) / 1000;
        (app.querySelector('#bar') as HTMLElement).style.width = `${Math.min(100, (watched / cfg.watch) * 100)}%`;
        (app.querySelector('#time') as HTMLElement).textContent = `${Math.floor(watched)} / ${cfg.watch} s`;
        if (watched >= cfg.watch) finish(false, null);
    }, 500);

    const result = (failed: boolean, error: string | null): Result => {
        const hs = m.heights.filter((h) => h > 0);
        return {
            startup_ms: m.first ? Math.round(m.first - m.t0) : null,
            stalls: m.stalls,
            stall_ms: Math.round(m.stallMs),
            watched_seconds: Math.round(m.playMs / 1000),
            avg_height: hs.length ? Math.round(hs.reduce((a, b) => a + b, 0) / hs.length) : null,
            min_height: hs.length ? Math.min(...hs) : null,
            failed,
            error,
        };
    };
    const finish = (failed: boolean, error: string | null) => {
        if (m.done) return;
        if (m.playStart) m.playMs += performance.now() - m.playStart;
        if (m.stallStart) m.stallMs += performance.now() - m.stallStart;
        m.playStart = m.stallStart = 0;
        m.done = true;
        clearInterval(tick);
        clearTimeout(timer);
        stop();
        questions(state, r, result(failed, error));
    };
    const events = {
        play: () => {
            if (!m.t0) {
                m.t0 = performance.now();
                say('Starting…');
                timer = window.setTimeout(() => !m.first && finish(true, 'Did not start within 45 seconds'), START_TIMEOUT_MS);
            }
        },
        playing: () => {
            const now = performance.now();
            if (!m.first) m.first = now;
            if (m.stallStart) {
                m.stallMs += now - m.stallStart;
                m.stallStart = 0;
            }
            if (!m.playStart) m.playStart = now;
            say('Playing');
        },
        waiting: () => {
            const now = performance.now();
            if (m.playStart) {
                m.playMs += now - m.playStart;
                m.playStart = 0;
            }
            if (m.first && !m.stallStart) {
                m.stalls++;
                m.stallStart = now;
            }
            say('Buffering…');
        },
        pause: () => {
            if (m.playStart) {
                m.playMs += performance.now() - m.playStart;
                m.playStart = 0;
            }
            if (!m.done) say('Paused — tap play to continue');
        },
        ended: () => finish(false, null),
    };
    (app.querySelector('#skip') as HTMLButtonElement).onclick = () => finish(true, 'Tester skipped: did not play');

    let pb: Playback;
    try {
        const res = await fetch(`/t/${cfg.code}/play/${r.video_id}/${r.provider}`, { headers: { Accept: 'application/json' } });
        pb = (await res.json()) as Playback;
        if (res.status === 409) {
            // Not copied to this provider yet: move on without counting it against the provider.
            clearInterval(tick);
            m.done = true;
            badge.textContent = 'Not ready';
            say('This video is not ready yet');
            const skip = app.querySelector('#skip') as HTMLButtonElement;
            skip.textContent = 'Skip this video';
            skip.className = 'go';
            skip.onclick = () => {
                state.done = (state.done ?? 0) + 1;
                save(state);
                next(state);
            };
            return;
        }
        if (!res.ok) throw new Error(pb.message ?? `Error ${res.status}`);
    } catch (e) {
        finish(true, (e as Error).message);
        return;
    }

    if (pb.type === 'hls' && pb.hls) {
        const video = document.createElement('video');
        video.controls = true;
        video.playsInline = true;
        video.preload = 'auto';
        stage.prepend(video);
        const height = window.setInterval(() => m.playStart && m.heights.push(video.videoHeight), 1000);
        for (const [name, f] of Object.entries(events)) video.addEventListener(name, f);
        video.addEventListener('error', () => finish(true, 'The video could not play'));
        let destroy = () => {};
        if (video.canPlayType('application/vnd.apple.mpegurl')) {
            video.src = pb.hls; // Safari / iPhone plays HLS natively
        } else {
            const { default: Hls } = await import('hls.js/light');
            if (!Hls.isSupported()) return finish(true, 'This browser cannot play HLS');
            const hls = new Hls({ startLevel: 0, capLevelToPlayerSize: true });
            hls.on(Hls.Events.ERROR, (_e: unknown, d: { fatal: boolean; details: string }) => d.fatal && finish(true, `Player error: ${d.details}`));
            hls.loadSource(pb.hls);
            hls.attachMedia(video);
            destroy = () => hls.destroy();
        }
        badge.textContent = 'Tap ▶ to play';
        video.addEventListener('playing', () => (badge.hidden = true), { once: true });
        stop = () => {
            clearInterval(height);
            video.pause();
            destroy();
        };
    } else if (pb.type === 'vdocipher' && pb.otp) {
        const iframe = document.createElement('iframe');
        iframe.allow = 'encrypted-media; fullscreen; autoplay';
        iframe.allowFullscreen = true;
        iframe.src = `https://player.vdocipher.com/v2/?otp=${encodeURIComponent(pb.otp)}&playbackInfo=${encodeURIComponent(pb.playbackInfo ?? '')}&primaryColor=0e6b73`;
        stage.prepend(iframe);
        badge.textContent = 'Tap ▶ to play';
        try {
            if (!window.VdoPlayer) await loadScript('https://player.vdocipher.com/v2/api.js');
            const player = window.VdoPlayer!.getInstance(iframe);
            for (const [name, f] of Object.entries(events)) player.video.addEventListener(name, f);
            player.video.addEventListener('playing', () => (badge.hidden = true));
            stop = () => void player.video.pause();
        } catch (e) {
            finish(true, (e as Error).message);
        }
    } else if (pb.embed) {
        // Bunny embed without a CDN host: watch-only (no measurements), the tester still answers.
        const iframe = document.createElement('iframe');
        iframe.allow = 'encrypted-media; fullscreen; autoplay';
        iframe.src = pb.embed;
        stage.prepend(iframe);
        badge.textContent = 'Watch, then tap Done';
        const done = document.createElement('button');
        done.className = 'go';
        done.textContent = 'Done watching';
        done.onclick = () => finish(false, 'Embed player: not measured');
        app.appendChild(done);
    }
}

/* ---------- Screen 3: two questions ---------- */

function questions(state: Saved, r: Round, res: Result) {
    const a: { readable: boolean | null; smooth: number | null } = { readable: null, smooth: null };
    const labels = ['Very jerky', 'Jerky', 'OK', 'Smooth', 'Very smooth'];
    app.innerHTML = `
        <h1>${res.failed ? 'That video did not play well' : 'How was that video?'}</h1>
        ${res.failed ? `<p class="muted">${esc(res.error ?? '')}</p>` : ''}
        <div class="card">
            <label id="ql">Could you read the words, labels and formulas clearly?</label>
            <div class="yn" role="group" aria-labelledby="ql"><button class="chip" data-r="1" aria-pressed="false">Yes</button><button class="chip" data-r="0" aria-pressed="false">No</button></div>
            <label id="sl">How smooth was it?</label>
            <div class="scale" role="group" aria-labelledby="sl">${labels.map((l, i) => `<button data-s="${i + 1}" aria-pressed="false" aria-label="${l}">${i + 1}</button>`).join('')}</div>
            <div class="row"><span>Very jerky</span><span>Very smooth</span></div>
            <label for="c">Anything else? <span class="muted">(optional)</span></label>
            <textarea id="c" rows="2" maxlength="500"></textarea>
        </div>
        <p class="err" id="err" hidden></p>
        <button class="go" id="send" ${res.failed ? '' : 'disabled'}>Send and continue</button>`;
    const send_ = app.querySelector('#send') as HTMLButtonElement;
    const ready = () => (send_.disabled = !res.failed && (a.readable === null || a.smooth === null));
    app.querySelectorAll<HTMLButtonElement>('[data-r]').forEach((b) =>
        b.addEventListener('click', () => {
            a.readable = b.dataset.r === '1';
            app.querySelectorAll('[data-r]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
            ready();
        }),
    );
    app.querySelectorAll<HTMLButtonElement>('[data-s]').forEach((b) =>
        b.addEventListener('click', () => {
            a.smooth = Number(b.dataset.s);
            app.querySelectorAll('[data-s]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
            ready();
        }),
    );
    send_.addEventListener('click', async () => {
        send_.disabled = true;
        try {
            await send(`/t/${cfg.code}/results`, {
                ...(state.profile as Profile),
                lesson_video_id: r.video_id,
                provider: r.provider,
                connection: connection(),
                ...res,
                error: res.error?.slice(0, 300) ?? null,
                readable: a.readable,
                smooth: a.smooth,
                comment: (app.querySelector('#c') as HTMLTextAreaElement).value.trim() || null,
            });
            state.done = (state.done ?? 0) + 1;
            save(state);
            next(state);
        } catch (e) {
            const err = app.querySelector('#err') as HTMLElement;
            err.hidden = false;
            err.textContent = `${(e as Error).message}. Check the signal and tap again.`;
            send_.disabled = false;
        }
    });
}

function finished(state: Saved) {
    app.innerHTML = `
        <h1>All done — thank you, ${esc(state.profile?.tester ?? '')}!</h1>
        <p>Your answers help us choose the video service that works best for students in villages like yours.</p>
        <button class="link" id="again">Test again on another network</button>`;
    (app.querySelector('#again') as HTMLButtonElement).addEventListener('click', () => {
        save({ profile: state.profile });
        intro({ profile: { ...(state.profile as Profile), network: '' } });
    });
}

const state = load();
if (state.profile && state.order && (state.done ?? 0) > 0) next(state);
else intro(state);
