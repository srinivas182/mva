import { Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Link, router, useForm } from '@inertiajs/react';
import { useEffect } from 'react';

type Props = {
    session: {
        id: number;
        student_id: number;
        name: string | null;
        when: string;
        mode: string;
        status: string;
        video_url: string | null;
        chat_open: boolean;
        mine: boolean;
    };
    messages: { id: number; from: string; text: string; at: string }[];
};

export default function CounsellorSession({ session: s, messages }: Props) {
    const form = useForm({ text: '' });
    useEffect(() => {
        if (!s.chat_open) return;
        const t = setInterval(() => router.reload({ only: ['messages', 'session'] }), 5000);
        return () => clearInterval(t);
    }, [s.chat_open]);
    const act = (action: string) => router.post(`/counsellor/sessions/${s.id}`, { action }, { preserveScroll: true });
    return (
        <Page
            title={`Session with ${s.name ?? 'student'}`}
            breadcrumbs={[
                { title: 'Counsellor', href: '/counsellor' },
                { title: s.when, href: `/counsellor/sessions/${s.id}` },
            ]}
            description={`${s.when} · ${s.mode}`}
        >
            <div className="flex flex-wrap items-center gap-2">
                <Badge variant="outline">{s.status}</Badge>
                <Button variant="outline" asChild>
                    <Link href={`/counsellor/students/${s.student_id}`}>Student record</Link>
                </Button>
                {s.mode === 'phone' ? (
                    <Button onClick={() => router.post(`/counsellor/students/${s.student_id}/call`)}>Call the student</Button>
                ) : null}
                {s.video_url ? (
                    <Button asChild>
                        <a href={s.video_url} target="_blank" rel="noreferrer">
                            Join the video call
                        </a>
                    </Button>
                ) : null}
                {s.status === 'booked' ? (
                    <span className="ml-auto flex gap-2">
                        <Button size="sm" onClick={() => act('done')}>
                            Mark done
                        </Button>
                        <Button size="sm" variant="outline" onClick={() => act('missed')}>
                            Student did not come
                        </Button>
                        <Button size="sm" variant="ghost" onClick={() => act('cancel')}>
                            Cancel (student is told)
                        </Button>
                    </span>
                ) : null}
            </div>
            {s.mode === 'chat' ? (
                <Section
                    title="Chat"
                    description={s.chat_open ? 'Open now.' : 'The chat opens 5 minutes before the session and closes 15 minutes after it.'}
                >
                    <div className="grid gap-1">
                        {messages.map((m) => (
                            <p
                                key={m.id}
                                className={`max-w-xl rounded-lg p-2 text-sm ${m.from === 'counsellor' ? 'bg-muted justify-self-end' : 'border'}`}
                            >
                                <span className="text-muted-foreground text-xs">{m.at} </span>
                                {m.text}
                            </p>
                        ))}
                    </div>
                    {s.chat_open ? (
                        <div className="flex gap-2">
                            <Input value={form.data.text} onChange={(e) => form.setData('text', e.target.value)} placeholder="Write to the student" />
                            <Button
                                disabled={!form.data.text.trim()}
                                onClick={() =>
                                    form.post(`/counsellor/sessions/${s.id}/chat`, { preserveScroll: true, onSuccess: () => form.reset() })
                                }
                            >
                                Send
                            </Button>
                        </div>
                    ) : null}
                </Section>
            ) : null}
        </Page>
    );
}
