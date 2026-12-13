import { Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useForm } from '@inertiajs/react';

type Rules = {
    spread_days: number;
    max_overload_pct: number;
    horizon_days: number;
    lesson_minutes: number;
    practice_minutes: number;
    revise_minutes: number;
    revise_after_days: number;
};

const FIELDS: { key: keyof Rules; label: string; help: string }[] = [
    { key: 'spread_days', label: 'Spread missed work over (days)', help: 'Unfinished tasks move into this many days, starting today. Decided: 3.' },
    {
        key: 'max_overload_pct',
        label: 'Busiest day allowed (% of daily time)',
        help: 'A day never holds more than this share of the time the student chose.',
    },
    { key: 'horizon_days', label: 'Plan ahead (days)', help: 'How far ahead the plan is kept filled.' },
    { key: 'lesson_minutes', label: 'Lesson (minutes)', help: 'One 3D lesson with its "now you try" moments.' },
    { key: 'practice_minutes', label: 'Practice (minutes)', help: 'Questions that get harder with every right answer.' },
    { key: 'revise_minutes', label: 'Revision (minutes)', help: 'Flashcards and the mistake notebook.' },
    { key: 'revise_after_days', label: 'Revise after (days)', help: 'Revision comes back this many days after practice.' },
];

export default function PlannerRules({ rules, defaults }: { rules: Rules; defaults: Rules }) {
    const form = useForm<Rules>(rules);

    return (
        <Page
            title="Planner rules"
            breadcrumbs={[{ title: 'Planner rules', href: '/hq/planner' }]}
            description="How every student's daily plan is built. Chapters close to strong come first, subjects take turns, and a chapter shared by NEET and JEE is planned once. Missed work is never marked as failed: it is spread over the next few days with a kind note from Gargi."
        >
            <Section title="Rules" description="Changes apply the next time a student opens the app.">
                <form
                    className="grid gap-5 sm:grid-cols-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/hq/planner', { preserveScroll: true });
                    }}
                >
                    {FIELDS.map((f) => (
                        <div key={f.key} className="grid gap-1.5">
                            <Label htmlFor={f.key}>{f.label}</Label>
                            <Input id={f.key} type="number" value={form.data[f.key]} onChange={(e) => form.setData(f.key, Number(e.target.value))} />
                            <p className="text-muted-foreground text-xs">
                                {f.help} Default {defaults[f.key]}.
                            </p>
                            {form.errors[f.key] ? <p className="text-destructive text-xs">{form.errors[f.key]}</p> : null}
                        </div>
                    ))}
                    <div className="sm:col-span-2">
                        <Button type="submit" disabled={form.processing}>
                            Save rules
                        </Button>
                    </div>
                </form>
            </Section>
        </Page>
    );
}
