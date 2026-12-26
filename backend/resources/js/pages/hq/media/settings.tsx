import { Page, Section } from '@/components/content/ui';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { postJson } from '@/lib/post-json';
import { router, useForm } from '@inertiajs/react';
import { CheckCircle2, Play, XCircle } from 'lucide-react';
import { type FormEvent, useState } from 'react';

type Connected = {
    id: number;
    provider: string;
    is_active: boolean;
    key: string | null;
    region: string | null;
    settings: Record<string, unknown> | null;
    last_checked_at: string | null;
    last_check_ok: boolean | null;
    last_check_message: string | null;
} | null;

type Props = {
    providers: Record<string, string>;
    voiceOptions: Record<string, string[]>;
    voices: Record<string, Connected>;
    avatar: Connected;
    defaultPresenter: string;
    testLine: string;
    kannada: Kannada;
};

const select = 'border-input h-9 w-full rounded-md border bg-transparent px-2 text-sm';

function Health({ c }: { c: Connected }) {
    if (!c?.last_checked_at) return <span className="text-muted-foreground text-sm">Not tested yet</span>;
    return (
        <span className={`flex items-start gap-1.5 text-sm ${c.last_check_ok ? 'text-emerald-700' : 'text-rose-700'}`}>
            {c.last_check_ok ? <CheckCircle2 className="mt-0.5 size-4 shrink-0" /> : <XCircle className="mt-0.5 size-4 shrink-0" />}
            {c.last_check_message} <span className="text-muted-foreground">({c.last_checked_at})</span>
        </span>
    );
}

function VoiceCard({
    provider,
    label,
    current,
    options,
    testLine,
}: {
    provider: string;
    label: string;
    current: Connected;
    options: string[];
    testLine: string;
}) {
    const form = useForm({
        provider,
        api_key: '',
        region: current?.region ?? (provider === 'azure' ? 'centralindia' : ''),
        voice: (current?.settings?.voice as string) ?? options[0] ?? '',
        rate: String((current?.settings?.rate as number) ?? 0.95),
        activate: current ? current.is_active : true,
    });
    const [line, setLine] = useState(testLine);
    const [testing, setTesting] = useState(false);
    const [result, setResult] = useState<string | null>(null);

    const save = (e: FormEvent) => {
        e.preventDefault();
        form.post('/hq/media/voice', { preserveScroll: true, onSuccess: () => form.setData('api_key', '') });
    };
    const test = async () => {
        if (!current) return;
        setTesting(true);
        setResult(null);
        try {
            const r = await postJson<{ ok: boolean; audio?: string; message?: string }>(`/hq/media/integrations/${current.id}/test-voice`, {
                text: line,
            });
            if (r.ok && r.audio) {
                await new Audio(`data:audio/mpeg;base64,${r.audio}`).play();
                setResult('Playing the sample.');
            } else setResult(r.message ?? 'Test failed.');
        } catch (err) {
            setResult((err as Error).message);
        } finally {
            setTesting(false);
        }
    };

    return (
        <Section
            title={label}
            description={current?.is_active ? 'In use for narration.' : current ? 'Connected, not in use.' : 'Not connected.'}
            className={current?.is_active ? 'ring-primary/40 ring-2' : undefined}
        >
            <form onSubmit={save} className="grid gap-4">
                <div className="grid gap-2">
                    <Label htmlFor={`${provider}-key`}>API key</Label>
                    <Input
                        id={`${provider}-key`}
                        type="password"
                        autoComplete="off"
                        placeholder={current?.key ? `Saved (${current.key}) — leave blank to keep` : 'Paste the key'}
                        value={form.data.api_key}
                        onChange={(e) => form.setData('api_key', e.target.value)}
                    />
                    <InputError message={form.errors.api_key} />
                </div>
                {provider === 'azure' && (
                    <div className="grid gap-2">
                        <Label htmlFor="azure-region">Region</Label>
                        <Input
                            id="azure-region"
                            value={form.data.region}
                            onChange={(e) => form.setData('region', e.target.value)}
                            placeholder="centralindia"
                        />
                        <InputError message={form.errors.region} />
                    </div>
                )}
                <div className="grid grid-cols-2 gap-3">
                    <div className="grid gap-2">
                        <Label htmlFor={`${provider}-voice`}>Voice (English, India)</Label>
                        <select
                            id={`${provider}-voice`}
                            className={select}
                            value={form.data.voice}
                            onChange={(e) => form.setData('voice', e.target.value)}
                        >
                            {options.map((v) => (
                                <option key={v} value={v}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor={`${provider}-rate`}>Speed</Label>
                        <select
                            id={`${provider}-rate`}
                            className={select}
                            value={form.data.rate}
                            onChange={(e) => form.setData('rate', e.target.value)}
                        >
                            <option value="0.85">Slower (0.85)</option>
                            <option value="0.95">Clear (0.95) — recommended</option>
                            <option value="1">Normal (1.0)</option>
                        </select>
                    </div>
                </div>
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox checked={form.data.activate} onCheckedChange={(v) => form.setData('activate', !!v)} /> Use this voice for lesson
                    narration
                </label>
                <div className="flex flex-wrap items-center gap-3">
                    <Button disabled={form.processing}>Save</Button>
                </div>
            </form>
            {current && (
                <div className="mt-5 space-y-2 border-t pt-4">
                    <Label htmlFor={`${provider}-line`}>Test line</Label>
                    <div className="flex gap-2">
                        <Input id={`${provider}-line`} value={line} onChange={(e) => setLine(e.target.value)} />
                        <Button type="button" variant="outline" onClick={test} disabled={testing}>
                            <Play className="size-4" /> {testing ? 'Speaking…' : 'Play'}
                        </Button>
                    </div>
                    {result && <p className="text-muted-foreground text-sm">{result}</p>}
                    <Health c={current} />
                </div>
            )}
        </Section>
    );
}

type Avatar = { avatar_id: string; name: string; gender: string | null; preview_image_url: string | null };

function AvatarCard({ avatar, defaultPresenter }: { avatar: Connected; defaultPresenter: string }) {
    const settings = avatar?.settings ?? {};
    const form = useForm({
        api_key: '',
        presenter_name: (settings.presenter_name as string) ?? defaultPresenter,
        avatar_id: (settings.avatar_id as string) ?? '',
        voice_id: (settings.voice_id as string) ?? '',
        use_for: (settings.use_for as string[]) ?? ['opening', 'summary', 'encouragement'],
        activate: avatar ? avatar.is_active : true,
    });
    const [list, setList] = useState<Avatar[]>([]);
    const [message, setMessage] = useState<string | null>(null);
    const [filter, setFilter] = useState('female');

    const load = async () => {
        if (!avatar) return;
        const r = await postJson<{ ok: boolean; avatars: Avatar[]; message: string }>(`/hq/media/integrations/${avatar.id}/test-avatar`);
        setList(r.avatars);
        setMessage(r.message);
    };
    const uses: Record<string, string> = { opening: 'Lesson opening', summary: 'Summary', encouragement: 'Encouragement' };

    return (
        <Section
            title="Presenter (HeyGen)"
            description="A friendly teacher face for lesson openings, summaries and encouragement only — the concept itself is taught with 3D scenes."
        >
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post('/hq/media/avatar', { preserveScroll: true, onSuccess: () => form.setData('api_key', '') });
                }}
                className="grid gap-4 md:grid-cols-2"
            >
                <div className="grid gap-2">
                    <Label htmlFor="heygen-key">HeyGen API key</Label>
                    <Input
                        id="heygen-key"
                        type="password"
                        autoComplete="off"
                        placeholder={avatar?.key ? `Saved (${avatar.key}) — leave blank to keep` : 'Paste the key'}
                        value={form.data.api_key}
                        onChange={(e) => form.setData('api_key', e.target.value)}
                    />
                    <InputError message={form.errors.api_key} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="presenter">Presenter name shown to students</Label>
                    <Input id="presenter" value={form.data.presenter_name} onChange={(e) => form.setData('presenter_name', e.target.value)} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="heygen-voice">HeyGen voice ID (English, India)</Label>
                    <Input
                        id="heygen-voice"
                        value={form.data.voice_id}
                        onChange={(e) => form.setData('voice_id', e.target.value)}
                        placeholder="From HeyGen → Voices"
                    />
                </div>
                <div className="grid gap-2 md:col-span-2">
                    <Label>Use the presenter for</Label>
                    <div className="flex flex-wrap gap-4">
                        {Object.entries(uses).map(([k, v]) => (
                            <label key={k} className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={form.data.use_for.includes(k)}
                                    onCheckedChange={(on) =>
                                        form.setData('use_for', on ? [...form.data.use_for, k] : form.data.use_for.filter((x) => x !== k))
                                    }
                                />
                                {v}
                            </label>
                        ))}
                    </div>
                </div>
                <div className="md:col-span-2">
                    <Button disabled={form.processing}>Save presenter</Button>
                </div>
            </form>

            {avatar && (
                <div className="mt-5 space-y-3 border-t pt-4">
                    <div className="flex flex-wrap items-center gap-3">
                        <Button variant="outline" onClick={load}>
                            Connect and choose a look
                        </Button>
                        {list.length > 0 && (
                            <select className={`${select} w-40`} value={filter} onChange={(e) => setFilter(e.target.value)} aria-label="Filter">
                                <option value="female">Women</option>
                                <option value="male">Men</option>
                                <option value="">Everyone</option>
                            </select>
                        )}
                        <Health c={avatar} />
                    </div>
                    {message && <p className="text-muted-foreground text-sm">{message}</p>}
                    {list.length > 0 && (
                        <div className="grid max-h-[480px] grid-cols-2 gap-3 overflow-y-auto sm:grid-cols-4 lg:grid-cols-6">
                            {list
                                .filter((a) => !filter || a.gender === filter)
                                .map((a) => (
                                    <button
                                        type="button"
                                        key={a.avatar_id}
                                        onClick={() => form.setData('avatar_id', a.avatar_id)}
                                        className={`overflow-hidden rounded-lg border text-left text-xs transition ${form.data.avatar_id === a.avatar_id ? 'ring-primary ring-2' : 'hover:border-primary'}`}
                                    >
                                        {a.preview_image_url ? (
                                            <img src={a.preview_image_url} alt={a.name} className="aspect-[3/4] w-full object-cover" loading="lazy" />
                                        ) : (
                                            <div className="bg-muted aspect-[3/4]" />
                                        )}
                                        <div className="truncate p-1.5">{a.name}</div>
                                    </button>
                                ))}
                        </div>
                    )}
                    {form.data.avatar_id && <p className="text-sm">Chosen look: {form.data.avatar_id}. Save the presenter to keep it.</p>}
                </div>
            )}
        </Section>
    );
}

type Kannada = { on: boolean; voice: string | null; per_minute: number; list_price: boolean; minutes: number; total: number };

/** Sprint 24E: Kannada narration for lesson videos, off until HQ switches it on (it costs money per minute). */
function KannadaCard({ k }: { k: Kannada }) {
    const [voice, setVoice] = useState(k.voice ?? '');
    return (
        <section className="mt-6 grid gap-3 rounded-xl border p-4 text-sm">
            <h2 className="text-base font-semibold">Kannada voice for lesson videos</h2>
            <p>
                About ₹{k.per_minute} per minute of narration{k.list_price ? ' (list price; enter your invoice rate in HQ → Costs)' : ''}. Lessons
                with Kannada narration today: about {k.minutes} minutes, so about ₹{k.total} to voice them all once. Rebuilds reuse unchanged scenes.
            </p>
            <label className="grid max-w-sm gap-1">
                <span>Kannada voice</span>
                <Input value={voice} placeholder="kn-IN-SapnaNeural" onChange={(e) => setVoice(e.target.value)} />
            </label>
            <div>
                <Button
                    onClick={() => router.post('/hq/media/kannada', { on: !k.on, voice: voice || null }, { preserveScroll: true })}
                    variant={k.on ? 'outline' : 'default'}
                >
                    {k.on ? 'Switch Kannada videos off' : 'Switch Kannada videos on'}
                </Button>
            </div>
            <p className="text-muted-foreground">
                {k.on ? 'On: "Build Kannada video" works on each lesson.' : 'Off: no Kannada voice is bought until you switch this on.'}
            </p>
        </section>
    );
}

export default function MediaSettings({ providers, voiceOptions, voices, avatar, defaultPresenter, testLine, kannada }: Props) {
    return (
        <Page
            title="Voice and presenter"
            breadcrumbs={[{ title: 'Voice and presenter', href: '/hq/media' }]}
            description="Choose the narration voice for every lesson and the presenter students meet at the start and end. Keys are stored encrypted and never shown again."
        >
            <div className="grid gap-6 lg:grid-cols-2">
                {Object.entries(providers).map(([p, label]) => (
                    <VoiceCard key={p} provider={p} label={label} current={voices[p]} options={voiceOptions[p] ?? []} testLine={testLine} />
                ))}
            </div>
            <AvatarCard avatar={avatar} defaultPresenter={defaultPresenter} />
            <KannadaCard k={kannada} />
        </Page>
    );
}
