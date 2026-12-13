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
    avatar_id: string | null;
    heygen_voice_id: string | null;
};
type Media = Record<string, { voice: string; avatar_id: string; heygen_voice_id: string }>;

export default function Teachers({ teachers, dailyLimit }: { teachers: Teacher[]; dailyLimit: number }) {
    const form = useForm<{ media: Media; daily_limit: number }>({
        media: Object.fromEntries(
            teachers.map((t) => [t.key, { voice: t.voice ?? '', avatar_id: t.avatar_id ?? '', heygen_voice_id: t.heygen_voice_id ?? '' }]),
        ),
        daily_limit: dailyLimit,
    });
    const set = (key: string, field: 'voice' | 'avatar_id' | 'heygen_voice_id', value: string) =>
        form.setData('media', { ...form.data.media, [key]: { ...form.data.media[key], [field]: value } });

    return (
        <Page
            title="AI teachers"
            breadcrumbs={[{ title: 'AI teachers', href: '/hq/teachers' }]}
            description="One AI teacher per subject, named after India's first scientists, and Gargi as every student's coach. Students always see them as AI teachers. Leave a field blank to use the main voice and presenter from Voice and presenter."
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
                                <div className="grid gap-1.5">
                                    <Label htmlFor={`${t.key}-voice`}>Narration voice</Label>
                                    <Input
                                        id={`${t.key}-voice`}
                                        placeholder="for example en-IN-PrabhatNeural"
                                        value={form.data.media[t.key].voice}
                                        onChange={(e) => set(t.key, 'voice', e.target.value)}
                                    />
                                </div>
                                <div className="grid gap-2 sm:grid-cols-2">
                                    <div className="grid gap-1.5">
                                        <Label htmlFor={`${t.key}-avatar`}>HeyGen avatar ID</Label>
                                        <Input
                                            id={`${t.key}-avatar`}
                                            value={form.data.media[t.key].avatar_id}
                                            onChange={(e) => set(t.key, 'avatar_id', e.target.value)}
                                        />
                                    </div>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor={`${t.key}-hv`}>HeyGen voice ID</Label>
                                        <Input
                                            id={`${t.key}-hv`}
                                            value={form.data.media[t.key].heygen_voice_id}
                                            onChange={(e) => set(t.key, 'heygen_voice_id', e.target.value)}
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
                <div>
                    <Button type="submit" disabled={form.processing}>
                        Save teachers
                    </Button>
                </div>
            </form>
        </Page>
    );
}
