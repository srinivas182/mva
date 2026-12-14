import { Empty, Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useForm } from '@inertiajs/react';
import { stateColour, stateLabel, type State } from '../faculty/shared';

type Message = {
    id: number;
    kind: string;
    text: string;
    at: string;
    from: string | null;
    goal?: { label: string; target: number; mentor_target: number; status: string; done: number | null };
};
type Props = {
    student: {
        id: number;
        name: string;
        chapters: { title: string; subject: string | null; state: State; level: number | null }[];
        tests: { title: string; score: number | null; max: number | null; on: string | null; batch: boolean }[];
        mistakes: Record<string, number>;
        study_days_14: number | null;
        messages: Message[];
        checkins: { week: string; text: string; by: string | null; mine: boolean }[];
        this_week_checkin: string | null;
        referred: boolean;
    };
    cards: Record<string, string>;
    metrics: Record<string, string>;
    reasons: Record<string, string>;
};

const select = 'border-input bg-background h-9 rounded-md border px-3 text-sm';
const goalStatus: Record<string, string> = {
    proposed: 'Waiting for the student',
    accepted: 'Accepted',
    changed: 'Student changed the number',
    replaced: 'Replaced',
};

export function ReferBox({ url, reasons, referred }: { url: string; reasons: Record<string, string>; referred: boolean }) {
    const form = useForm({ reason: Object.keys(reasons)[0] });
    return (
        <Section
            title="Talk to the counsellor"
            description="If you are worried about this student, tell the counsellor team. Only the reason you pick is shared; they reach out and you will not see what is said."
        >
            {referred ? <p className="text-sm text-emerald-800">The counsellor team already has a referral for this student.</p> : null}
            <div className="flex flex-wrap gap-2">
                <select className={select} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} aria-label="Reason">
                    {Object.entries(reasons).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
                <Button variant="outline" disabled={form.processing} onClick={() => form.post(url, { preserveScroll: true })}>
                    Tell the counsellor
                </Button>
            </div>
        </Section>
    );
}

export default function MentorStudent({ student: s, cards, metrics, reasons }: Props) {
    const cheer = useForm({ kind: 'cheer', card: Object.keys(cards)[0] });
    const note = useForm({ kind: 'note', text: '' });
    const goal = useForm({ kind: 'goal', metric: 'practice_sessions', target: 3 });
    const checkin = useForm({ text: s.this_week_checkin ?? '' });
    const url = `/mentor/students/${s.id}`;
    return (
        <Page
            title={s.name}
            breadcrumbs={[
                { title: 'Mentor', href: '/mentor' },
                { title: s.name, href: url },
            ]}
            description="Their learning, and what you have sent. Nothing about how they feel, and no comparison with others."
        >
            {s.study_days_14 !== null ? <p className="text-sm">Studied on {s.study_days_14} of the last 14 days.</p> : null}
            <div className="grid gap-4 lg:grid-cols-3">
                <Section title="Send a cheer">
                    <select
                        className={select}
                        value={cheer.data.card}
                        onChange={(e) => cheer.setData('card', e.target.value)}
                        aria-label="Cheer card"
                    >
                        {Object.entries(cards).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                    <div>
                        <Button disabled={cheer.processing} onClick={() => cheer.post(`${url}/send`, { preserveScroll: true })}>
                            Send cheer
                        </Button>
                    </div>
                </Section>
                <Section
                    title="Write a short note"
                    description="Kind and specific: what they did, one next step. Words like “rank” or “fail” are held back."
                >
                    <Input
                        value={note.data.text}
                        maxLength={300}
                        onChange={(e) => note.setData('text', e.target.value)}
                        placeholder="Good work on Optics. Try 10 questions on lenses tomorrow."
                    />
                    {note.errors.text ? <p className="text-sm text-red-600">{note.errors.text}</p> : null}
                    <div>
                        <Button
                            disabled={note.processing || !note.data.text}
                            onClick={() => note.post(`${url}/send`, { preserveScroll: true, onSuccess: () => note.reset('text') })}
                        >
                            Send note
                        </Button>
                    </div>
                </Section>
                <Section title="Agree a goal for this week" description="The student accepts it or changes the number.">
                    <div className="flex flex-wrap gap-2">
                        <Input
                            className="w-20"
                            type="number"
                            min={1}
                            max={14}
                            value={goal.data.target}
                            onChange={(e) => goal.setData('target', Number(e.target.value))}
                            aria-label="Target"
                        />
                        <select
                            className={select}
                            value={goal.data.metric}
                            onChange={(e) => goal.setData('metric', e.target.value)}
                            aria-label="Goal"
                        >
                            {Object.entries(metrics).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div>
                        <Button disabled={goal.processing} onClick={() => goal.post(`${url}/send`, { preserveScroll: true })}>
                            Propose goal
                        </Button>
                    </div>
                </Section>
            </div>
            <Section title="Sent">
                {s.messages.length === 0 ? (
                    <Empty>Nothing sent yet.</Empty>
                ) : (
                    <div className="grid gap-1 text-sm">
                        {s.messages.map((m) => (
                            <p key={m.id}>
                                <span className="text-muted-foreground">
                                    {m.at} · {m.from} ·{' '}
                                </span>
                                {m.text}
                                {m.goal ? (
                                    <Badge className="ml-2" variant="outline">
                                        {goalStatus[m.goal.status] ?? m.goal.status}
                                        {m.goal.status === 'changed' ? ` to ${m.goal.target}` : ''}
                                        {m.goal.done !== null ? ` · ${m.goal.done} of ${m.goal.target} so far` : ''}
                                    </Badge>
                                ) : null}
                            </p>
                        ))}
                    </div>
                )}
            </Section>
            <Section
                title="Your check-in record"
                description="A few words for your own continuity. A later mentor sees these on handover. Never shown to the student, lecturers or the college."
            >
                <Input
                    value={checkin.data.text}
                    maxLength={600}
                    onChange={(e) => checkin.setData('text', e.target.value)}
                    placeholder="Called on Tuesday; plans to finish Optics before the class test."
                />
                <div>
                    <Button
                        variant="outline"
                        disabled={checkin.processing || !checkin.data.text}
                        onClick={() => checkin.post(`${url}/checkin`, { preserveScroll: true })}
                    >
                        Save this week's check-in
                    </Button>
                </div>
                {s.checkins.map((c, i) => (
                    <p key={i} className="text-sm">
                        <span className="text-muted-foreground">
                            Week of {c.week}
                            {c.mine ? '' : ` · ${c.by}`}:{' '}
                        </span>
                        {c.text}
                    </p>
                ))}
            </Section>
            <Section title="Chapters started">
                {s.chapters.length === 0 ? (
                    <Empty>No chapters started yet.</Empty>
                ) : (
                    <div className="flex flex-wrap gap-2">
                        {s.chapters.map((c) => (
                            <span key={c.title} className="flex items-center gap-1 rounded-full border px-3 py-1 text-xs">
                                <span className="inline-block h-2.5 w-2.5 rounded-full" style={{ background: stateColour[c.state] }} />
                                {c.title}: {stateLabel[c.state]}
                            </span>
                        ))}
                    </div>
                )}
            </Section>
            <Section title="Recent tests">
                {s.tests.length === 0 ? (
                    <Empty>No tests yet.</Empty>
                ) : (
                    s.tests.map((t, i) => (
                        <p key={i} className="text-sm">
                            {t.on} · {t.title} · {t.score ?? 0} of {t.max ?? 0}
                        </p>
                    ))
                )}
            </Section>
            <ReferBox url={`${url}/refer`} reasons={reasons} referred={s.referred} />
        </Page>
    );
}
