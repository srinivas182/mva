import { Page, Section, StatusBadge } from '@/components/content/ui';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, router, useForm } from '@inertiajs/react';
import { CheckCircle2, CloudUpload, RefreshCw, XCircle } from 'lucide-react';
import { type FormEvent } from 'react';

type Host = {
    id: number;
    provider: string;
    key: string | null;
    settings: Record<string, string | null> | null;
    has_cdn_token: boolean;
    has_embed_token: boolean;
    last_checked_at: string | null;
    last_check_ok: boolean | null;
    last_check_message: string | null;
} | null;
type Hosting = { id: number; status: string; current: boolean; error: string | null; progress: number | null };
type Video = {
    id: number;
    title: string;
    kind: string;
    status: string;
    version: number;
    subject: string | null;
    seconds: number;
    sample: boolean;
    hostings: Record<string, Hosting>;
};
type Test = { id: number; title: string; link: string; is_open: boolean; sessions: number; lessons: number; providers: string[]; created_at: string };
type Decision = { provider: string; reason: string; by: string; at: string } | null;
type Props = {
    hosts: Record<string, Host>;
    hostLabels: Record<string, string>;
    providerLabels: Record<string, string>;
    videos: Video[];
    tests: Test[];
    decision: Decision;
};

const mmss = (s: number) => `${Math.floor(s / 60)}:${String(Math.round(s % 60)).padStart(2, '0')}`;
const HOSTING: Record<string, string> = { queued: 'Waiting', uploading: 'Uploading', processing: 'Processing', ready: 'Ready', failed: 'Failed' };

function Health({ h }: { h: Host }) {
    if (!h?.last_checked_at) return <span className="text-muted-foreground text-sm">Not connected</span>;
    return (
        <span className={`flex items-start gap-1.5 text-sm ${h.last_check_ok ? 'text-emerald-700' : 'text-rose-700'}`}>
            {h.last_check_ok ? <CheckCircle2 className="mt-0.5 size-4 shrink-0" /> : <XCircle className="mt-0.5 size-4 shrink-0" />}
            {h.last_check_message}
        </span>
    );
}

function HostCard({ provider, label, host }: { provider: string; label: string; host: Host }) {
    const s = host?.settings ?? {};
    const form = useForm({
        provider,
        api_key: '',
        library_id: s.library_id ?? '',
        cdn_hostname: s.cdn_hostname ?? '',
        cdn_token_key: '',
        embed_token_key: '',
        folder_id: s.folder_id ?? '',
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/hq/video-test/hosts', { preserveScroll: true, onSuccess: () => form.reset('api_key', 'cdn_token_key', 'embed_token_key') });
    };
    const field = (name: keyof typeof form.data, text: string, hint?: string, secret = false) => (
        <div className="grid gap-1.5">
            <Label htmlFor={`${provider}-${name}`}>{text}</Label>
            <Input
                id={`${provider}-${name}`}
                type={secret ? 'password' : 'text'}
                autoComplete="off"
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
                placeholder={hint}
            />
            <InputError message={form.errors[name]} />
        </div>
    );

    return (
        <form onSubmit={submit} className="flex flex-col gap-4 rounded-lg border p-4">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <h3 className="font-semibold">{label}</h3>
                    <p className="text-muted-foreground text-sm">
                        {provider === 'bunny'
                            ? 'Low cost per GB; plain HLS that our own player can measure. DRM is an add-on.'
                            : 'Built-in DRM and watermarking; prepaid yearly bandwidth; its own player.'}
                    </p>
                </div>
                <Health h={host} />
            </div>
            {provider === 'bunny' ? (
                <div className="grid gap-3 sm:grid-cols-2">
                    {field('library_id', 'Video library ID', 'e.g. 123456')}
                    {field('api_key', 'Library API key', host?.key ? `Saved (${host.key}) — leave blank to keep` : 'From Stream → API', true)}
                    {field('cdn_hostname', 'CDN hostname', 'e.g. vz-1a2b3c4d-5e6.b-cdn.net')}
                    {field(
                        'cdn_token_key',
                        'CDN token key (if token authentication is on)',
                        host?.has_cdn_token ? 'Saved — leave blank to keep' : 'Optional',
                        true,
                    )}
                    {field('embed_token_key', 'Embed token key (optional)', host?.has_embed_token ? 'Saved — leave blank to keep' : 'Optional', true)}
                </div>
            ) : (
                <div className="grid gap-3 sm:grid-cols-2">
                    {field('api_key', 'API secret', host?.key ? `Saved (${host.key}) — leave blank to keep` : 'From Config → API keys', true)}
                    {field('folder_id', 'Folder ID (optional)', 'Leave blank for the root folder')}
                </div>
            )}
            <div>
                <Button disabled={form.processing}>{host ? 'Save and test' : 'Connect'}</Button>
            </div>
        </form>
    );
}

function HostingChip({ h, label }: { h?: Hosting; label: string }) {
    if (!h) return <span className="text-muted-foreground text-xs">Not copied</span>;
    const tone = h.status === 'ready' ? (h.current ? 'approved' : 'changes_requested') : h.status === 'failed' ? 'failed' : 'running';
    return (
        <span className="inline-flex flex-col gap-0.5" title={h.error ?? undefined}>
            <span className="inline-flex items-center gap-1">
                <StatusBadge status={tone} />
                <span className="text-xs">{h.status === 'ready' && !h.current ? 'Older build' : HOSTING[h.status]}</span>
                {h.status === 'processing' && h.progress != null && <span className="text-muted-foreground text-xs">{h.progress}%</span>}
            </span>
            {h.error && <span className="max-w-48 text-xs text-rose-700">{h.error}</span>}
            <span className="sr-only">{label}</span>
        </span>
    );
}

function NewTest({ videos, labels }: { videos: Video[]; labels: Record<string, string> }) {
    const form = useForm<{ title: string; video_ids: number[]; providers: string[]; watch_seconds: number }>({
        title: 'Village test — pilot lessons',
        video_ids: [],
        providers: Object.keys(labels),
        watch_seconds: 60,
    });
    const toggle = <K extends 'video_ids' | 'providers'>(key: K, v: (typeof form.data)[K][number]) => {
        const list = form.data[key] as (typeof v)[];
        form.setData(key, (list.includes(v) ? list.filter((x) => x !== v) : [...list, v]) as (typeof form.data)[K]);
    };
    const lessons = videos.filter((v) => v.kind === 'lesson');

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post('/hq/video-test/tests');
            }}
            className="grid gap-4"
        >
            <div className="grid gap-1.5 sm:max-w-md">
                <Label htmlFor="t-title">Name</Label>
                <Input id="t-title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                <InputError message={form.errors.title} />
            </div>
            <fieldset className="grid gap-2">
                <legend className="mb-1 text-sm font-medium">Lessons (choose three: one short, one long, one with fine text)</legend>
                {lessons.length === 0 && <p className="text-muted-foreground text-sm">Build a lesson video first.</p>}
                {lessons.map((v) => (
                    <label key={v.id} className="flex items-center gap-2 text-sm">
                        <Checkbox checked={form.data.video_ids.includes(v.id)} onCheckedChange={() => toggle('video_ids', v.id)} />
                        {v.title} <span className="text-muted-foreground">· {mmss(v.seconds)}</span>
                    </label>
                ))}
                <InputError message={form.errors.video_ids} />
            </fieldset>
            <fieldset className="grid gap-2">
                <legend className="mb-1 text-sm font-medium">Compare</legend>
                {Object.entries(labels).map(([p, l]) => (
                    <label key={p} className="flex items-center gap-2 text-sm">
                        <Checkbox checked={form.data.providers.includes(p)} onCheckedChange={() => toggle('providers', p)} />
                        {l}
                    </label>
                ))}
                <InputError message={form.errors.providers} />
            </fieldset>
            <div className="grid gap-1.5 sm:max-w-48">
                <Label htmlFor="t-watch">Seconds to watch per video</Label>
                <Input
                    id="t-watch"
                    type="number"
                    min={20}
                    max={600}
                    value={form.data.watch_seconds}
                    onChange={(e) => form.setData('watch_seconds', Number(e.target.value))}
                />
                <InputError message={form.errors.watch_seconds} />
            </div>
            <div>
                <Button disabled={form.processing}>Create test link</Button>
            </div>
        </form>
    );
}

export default function VideoTestIndex({ hosts, hostLabels, providerLabels, videos, tests, decision }: Props) {
    const publish = (v: Video) =>
        router.post(
            `/hq/video-test/videos/${v.id}/publish`,
            { providers: Object.keys(hostLabels).filter((p) => hosts[p]) },
            { preserveScroll: true },
        );
    const anyHost = Object.values(hosts).some(Boolean);

    return (
        <Page
            title="Video provider test"
            breadcrumbs={[{ title: 'Video provider test', href: '/hq/video-test' }]}
            description="Copy the same lessons to Bunny Stream and VdoCipher, send one link to testers in the pilot villages, and choose by the numbers: start time, buffering, readability on low-cost phones, and cost at scale."
        >
            {decision && (
                <div className="rounded-lg border border-[var(--brand-ink)]/15 bg-white px-4 py-3 text-sm">
                    <b>Decision:</b> {hostLabels[decision.provider]} for lesson videos — {decision.reason}{' '}
                    <span className="text-muted-foreground">
                        ({decision.by}, {decision.at})
                    </span>
                </div>
            )}

            <Section title="1. Connect the two services" description="Use trial accounts. Keys are stored encrypted and never shown again.">
                <div className="grid gap-4 lg:grid-cols-2">
                    {Object.entries(hostLabels).map(([p, l]) => (
                        <HostCard key={p} provider={p} label={l} host={hosts[p]} />
                    ))}
                </div>
            </Section>

            <Section
                title="2. Copy lessons to both"
                description="Each service makes its own quality ladder from our 720p master. Copy again after a rebuild."
            >
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left text-xs">
                            <tr className="border-b">
                                <th className="py-2 pr-3 font-medium">Video</th>
                                <th className="py-2 pr-3 font-medium">Length</th>
                                {Object.entries(hostLabels).map(([p, l]) => (
                                    <th key={p} className="py-2 pr-3 font-medium">
                                        {l}
                                    </th>
                                ))}
                                <th className="py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            {videos.length === 0 && (
                                <tr>
                                    <td colSpan={5} className="text-muted-foreground py-6">
                                        No built videos yet. Build one from a lesson first.
                                    </td>
                                </tr>
                            )}
                            {videos.map((v) => (
                                <tr key={v.id} className="border-b last:border-0">
                                    <td className="py-2.5 pr-3">
                                        <Link href={`/videos/${v.id}`} className="font-medium hover:underline">
                                            {v.title}
                                        </Link>
                                        <div className="text-muted-foreground text-xs">
                                            {v.kind === 'trap' ? 'Trap clip' : 'Lesson'} · {v.subject} · build {v.version}
                                            {v.sample && ' · sample voice'}
                                        </div>
                                    </td>
                                    <td className="py-2.5 pr-3 tabular-nums">{mmss(v.seconds)}</td>
                                    {Object.entries(hostLabels).map(([p, l]) => (
                                        <td key={p} className="py-2.5 pr-3">
                                            <div className="flex items-center gap-1">
                                                <HostingChip h={v.hostings[p]} label={l} />
                                                {v.hostings[p]?.status === 'processing' && (
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        className="size-7"
                                                        aria-label={`Check ${l} progress`}
                                                        onClick={() =>
                                                            router.post(
                                                                `/hq/video-test/hostings/${v.hostings[p].id}/refresh`,
                                                                {},
                                                                { preserveScroll: true },
                                                            )
                                                        }
                                                    >
                                                        <RefreshCw className="size-3.5" />
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    ))}
                                    <td className="py-2.5 text-right">
                                        <Button size="sm" variant="outline" disabled={!anyHost} onClick={() => publish(v)}>
                                            <CloudUpload className="size-4" /> Copy
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Section>

            <Section
                title="3. Field tests"
                description="One link per round of testing. Testers need no login; they see “Video 1, 2, 3”, not the provider names."
            >
                {tests.length > 0 && (
                    <ul className="mb-6 divide-y rounded-lg border">
                        {tests.map((t) => (
                            <li key={t.id} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                                <div>
                                    <Link href={`/hq/video-test/tests/${t.id}`} className="font-medium hover:underline">
                                        {t.title}
                                    </Link>
                                    <div className="text-muted-foreground text-xs">
                                        {t.lessons} lessons · {t.providers.map((p) => providerLabels[p]).join(', ')} · {t.created_at}
                                    </div>
                                </div>
                                <div className="flex items-center gap-3">
                                    <span className="tabular-nums">
                                        {t.sessions} result{t.sessions === 1 ? '' : 's'}
                                    </span>
                                    <span className={`text-xs font-semibold ${t.is_open ? 'text-emerald-700' : 'text-muted-foreground'}`}>
                                        {t.is_open ? 'Link open' : 'Link closed'}
                                    </span>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                <NewTest videos={videos} labels={providerLabels} />
            </Section>
        </Page>
    );
}
