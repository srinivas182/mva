import { Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useForm } from '@inertiajs/react';

type Teacher = {
    key: string;
    name: string;
    subject: string;
    tribute: string;
    voice: string | null;
    voice_kn: string | null;
};
// Suggestions while typing (Sprint 27B walkthrough): Sarvam voices first, then Azure and Google ones for Indian English and Kannada.
const SARVAM = ['shubh', 'shreya', 'manan', 'ishita'];
const VOICES_EN = [...SARVAM, 'en-IN-NeerjaNeural', 'en-IN-PrabhatNeural', 'en-IN-Neural2-A', 'en-IN-Neural2-B'];
const VOICES_KN = [...SARVAM, 'kn-IN-SapnaNeural', 'kn-IN-GaganNeural', 'kn-IN-Standard-A', 'kn-IN-Standard-B'];

type Media = Record<string, { voice: string; voice_kn: string }>;

export default function Teachers({ teachers, dailyLimit }: { teachers: Teacher[]; dailyLimit: number }) {
    const form = useForm<{ media: Media; daily_limit: number }>({
        media: Object.fromEntries(teachers.map((t) => [t.key, { voice: t.voice ?? '', voice_kn: t.voice_kn ?? '' }])),
        daily_limit: dailyLimit,
    });
    const set = (key: string, field: 'voice' | 'voice_kn', value: string) =>
        form.setData('media', { ...form.data.media, [key]: { ...form.data.media[key], [field]: value } });

    return (
        <Page
            title="AI teachers"
            breadcrumbs={[{ title: 'AI teachers', href: '/hq/teachers' }]}
            description="One AI teacher per subject, named after India's first scientists, and Gargi as every student's coach. Students always see them as AI teachers. Each teacher can have its own English and Kannada voice (with Sarvam, for example shubh or shreya). Leave a field blank to use the main voices from HQ → Voice. There are no avatars: videos show the teacher's name badge."
        >
            <form
                className="grid gap-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post('/hq/teachers', { preserveScroll: true });
                }}
            >
                <div className="grid gap-4 lg:grid-cols-2">
                    {teachers.map((t) => (
                        <Section key={t.key} title={`${t.name} · ${t.subject}`} description={t.tribute}>
                            <div className="grid gap-3">
                                <div className="grid gap-2 sm:grid-cols-2">
                                    <div className="grid gap-1.5">
                                        <Label htmlFor={`${t.key}-voice`}>English voice</Label>
                                        <Input
                                            id={`${t.key}-voice`}
                                            list="voices-en"
                                            placeholder="for example shubh"
                                            value={form.data.media[t.key].voice}
                                            onChange={(e) => set(t.key, 'voice', e.target.value)}
                                        />
                                    </div>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor={`${t.key}-voice-kn`}>Kannada voice</Label>
                                        <Input
                                            id={`${t.key}-voice-kn`}
                                            list="voices-kn"
                                            placeholder="for example shreya"
                                            value={form.data.media[t.key].voice_kn}
                                            onChange={(e) => set(t.key, 'voice_kn', e.target.value)}
                                        />
                                    </div>
                                </div>
                            </div>
                        </Section>
                    ))}
                    <Section
                        title="Questions per student per day"
                        description="Students can ask their AI teacher up to this many questions a day. This keeps AI cost per student predictable."
                    >
                        <div className="grid max-w-40 gap-1.5">
                            <Label htmlFor="limit">Daily limit</Label>
                            <Input
                                id="limit"
                                type="number"
                                value={form.data.daily_limit}
                                onChange={(e) => form.setData('daily_limit', Number(e.target.value))}
                            />
                            {form.errors.daily_limit ? <p className="text-destructive text-xs">{form.errors.daily_limit}</p> : null}
                        </div>
                    </Section>
                </div>
                <datalist id="voices-en">
                    {VOICES_EN.map((v) => (
                        <option key={v} value={v} />
                    ))}
                </datalist>
                <datalist id="voices-kn">
                    {VOICES_KN.map((v) => (
                        <option key={v} value={v} />
                    ))}
                </datalist>
                <div>
                    <Button type="submit" disabled={form.processing}>
                        Save teachers
                    </Button>
                </div>
            </form>
        </Page>
    );
}
