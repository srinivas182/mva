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
    sarvamModels: Record<string, string>;
    kannadaDefaults: Record<string, string>;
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
    models,
    kannadaDefault,
    recommended,
}: {
    provider: string;
    label: string;
    current: Connected;
    options: string[];
    testLine: string;
    models: Record<string, string>;
    kannadaDefault: string;
    recommended: boolean;
}) {
    const sarvam = provider === 'sarvam';
    const englishOptions = sarvam ? options : options.filter((v) => v.startsWith('en-IN'));
    const kannadaOptions = sarvam ? options : options.filter((v) => v.startsWith('kn-IN'));
    const form = useForm({
        provider,
        api_key: '',
        region: current?.region ?? (provider === 'azure' ? 'centralindia' : ''),
        model: (current?.settings?.model as string) ?? 'bulbul:v3',
        voice: (current?.settings?.voice as string) ?? englishOptions[0] ?? '',
        voice_kn: (current?.settings?.voice_kn as string) ?? kannadaDefault,
        rate: String((current?.settings?.rate as number) ?? 0.95),
        // Sprint 27: Sarvam is the first choice, so a new Sarvam key is put to use straight away.
        activate: current ? current.is_active : recommended,
    });
    const [line, setLine] = useState(testLine);
    const [testing, setTesting] = useState(false);
    const [result, setResult] = useState<string | null>(null);

    const save = (e: FormEvent) => {
        e.preventDefault();
        form.post('/hq/media/voice', { preserveScroll: true, onSuccess: () => form.setData('api_key', '') });
    };
    const test = async (lang: 'en' | 'kn') => {
        if (!current) return;
        setTesting(true);
        setResult(null);
        try {
            const r = await postJson<{ ok: boolean; audio?: string; message?: string }>(`/hq/media/integrations/${current.id}/test-voice`, {
                text: lang === 'en' ? line : null,
                lang,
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
            description={
                (current?.is_active ? 'In use for narration.' : current ? 'Connected, not in use.' : 'Not connected.') +
                (recommended ? ' Recommended: native Indian English and Kannada voices, data processed in India.' : '')
            }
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
                {sarvam && (
                    <div className="grid gap-2">
                        <Label htmlFor="sarvam-model">Model</Label>
                        <select id="sarvam-model" className={select} value={form.data.model} onChange={(e) => form.setData('model', e.target.value)}>
                            {Object.entries(models).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </div>
                )}
                <div className="grid grid-cols-2 gap-3">
                    <div className="grid gap-2">
                        <Label htmlFor={`${provider}-voice`}>English voice (India)</Label>
                        <select
                            id={`${provider}-voice`}
                            className={select}
                            value={form.data.voice}
                            onChange={(e) => form.setData('voice', e.target.value)}
                        >
                            {englishOptions.map((v) => (
                                <option key={v} value={v}>
                                    {voiceLabel(v)}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor={`${provider}-voice-kn`}>Kannada voice</Label>
                        <select
                            id={`${provider}-voice-kn`}
                            className={select}
                            value={form.data.voice_kn}
                            onChange={(e) => form.setData('voice_kn', e.target.value)}
                        >
                            {kannadaOptions.map((v) => (
                                <option key={v} value={v}>
                                    {voiceLabel(v)}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="col-span-2 grid gap-2">
                        <Label htmlFor={`${provider}-rate`}>Speed</Label>
                        <select
                            id={`${provider}-rate`}
                            className={select}
                            value={form.data.rate}
                            onChange={(e) => form.setData('rate', e.target.value)}
                        >
                            <option value="0.85">Slower (0.85)</option>
                            <option value="0.95">Clear (0.95), recommended for lessons</option>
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
                        <Button type="button" variant="outline" onClick={() => test('en')} disabled={testing}>
                            <Play className="size-4" /> {testing ? 'Speaking…' : 'Play English'}
                        </Button>
                        <Button type="button" variant="outline" onClick={() => test('kn')} disabled={testing}>
                            <Play className="size-4" /> Play Kannada
                        </Button>
                    </div>
                    {result && <p className="text-muted-foreground text-sm">{result}</p>}
                    <Health c={current} />
                </div>
            )}
        </Section>
    );
}

// Sarvam speaker names are lowercase ids; show them as names with the voice type (Sprint 27B walkthrough).
const SARVAM_VOICES: Record<string, string> = { shubh: 'Shubh (male)', shreya: 'Shreya (female)', manan: 'Manan (male)', ishita: 'Ishita (female)' };

function voiceLabel(v: string): string {
    return SARVAM_VOICES[v] ?? v;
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
                <Input value={voice} placeholder="shreya (Sarvam) or kn-IN-SapnaNeural (Azure)" onChange={(e) => setVoice(e.target.value)} />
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

/** HQ → Voice. Sprint 27: Sarvam first; Azure and Google as alternatives; no presenter avatars. */
export default function MediaSettings({ providers, voiceOptions, voices, sarvamModels, kannadaDefaults, testLine, kannada }: Props) {
    return (
        <Page
            title="Voice"
            breadcrumbs={[{ title: 'Voice', href: '/hq/media' }]}
            description="Choose the narration voice for every lesson, in Indian English and Kannada. There are no avatars: each video shows the AI teacher's name badge. To pick the most natural voice, play the same lesson in each service and let a Kannada teacher choose by ear. Keys are stored encrypted and never shown again."
        >
            <div className="grid gap-6 lg:grid-cols-2">
                {Object.entries(providers).map(([p, label], i) => (
                    <VoiceCard
                        key={p}
                        provider={p}
                        label={label}
                        current={voices[p]}
                        options={voiceOptions[p] ?? []}
                        testLine={testLine}
                        models={sarvamModels}
                        kannadaDefault={kannadaDefaults[p] ?? ''}
                        recommended={i === 0}
                    />
                ))}
            </div>
            <KannadaCard k={kannada} />
        </Page>
    );
}
