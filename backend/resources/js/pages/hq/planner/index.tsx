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

type PracticeRules = {
    session_size: number;
    revise_size: number;
    mistakes_size: number;
    max_level: number;
    down_after_wrong: number;
    mistakes_mixed_in: number;
    repeat_after_days: number;
    repeat_family_days: number;
    return_days: string;
    fixed_after_right: number;
};

const PRACTICE_FIELDS: { key: keyof PracticeRules; label: string; help: string }[] = [
    { key: 'session_size', label: 'Questions in a practice sitting', help: 'Decided: 15.' },
    { key: 'revise_size', label: 'Questions in a revision sitting', help: 'Revision starts one level below where the student finished.' },
    { key: 'mistakes_size', label: 'Questions in a mistake round', help: 'Mistakes the student was sure about come first.' },
    { key: 'max_level', label: 'Top level', help: 'L1 recall up to L7 JEE Advanced depth (NEET tops out at L5).' },
    {
        key: 'down_after_wrong',
        label: 'Step down after (wrong in a row)',
        help: 'A right answer without a hint or a guess moves up one level; this many wrong in a row moves down one.',
    },
    { key: 'mistakes_mixed_in', label: 'Due mistakes mixed into practice', help: 'Every fourth question can be a mistake from the same chapter.' },
    {
        key: 'repeat_after_days',
        label: 'Repeat a right answer after (days)',
        help: 'While other questions remain, a question answered right waits this long.',
    },
    {
        key: 'repeat_family_days',
        label: 'Same question with new numbers after (days)',
        help: 'Questions from one template, or the same question with different numbers, are one family. A student meets one of a family in this window.',
    },
    { key: 'return_days', label: 'Mistakes come back after (days)', help: 'Rising gaps, separated by commas.' },
    { key: 'fixed_after_right', label: 'Fixed after (right in a row)', help: 'Then the mistake leaves the notebook.' },
];

export default function PlannerRules({
    rules,
    defaults,
    practice,
    practiceDefaults,
}: {
    rules: Rules;
    defaults: Rules;
    practice: PracticeRules;
    practiceDefaults: PracticeRules;
}) {
    const form = useForm<Rules>(rules);
    const practiceForm = useForm<PracticeRules>(practice);

    return (
        <Page
            title="Planner and practice rules"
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
            <Section
                title="Practice rules"
                description="How the question ladder and the mistake notebook work. There is no score or rank: students see the level they reached and what is left to fix."
            >
                <form
                    className="grid gap-5 sm:grid-cols-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        practiceForm.post('/hq/planner/practice', { preserveScroll: true });
                    }}
                >
                    {PRACTICE_FIELDS.map((f) => (
                        <div key={f.key} className="grid gap-1.5">
                            <Label htmlFor={`p-${f.key}`}>{f.label}</Label>
                            <Input
                                id={`p-${f.key}`}
                                type={f.key === 'return_days' ? 'text' : 'number'}
                                value={practiceForm.data[f.key]}
                                onChange={(e) =>
                                    practiceForm.setData(f.key, (f.key === 'return_days' ? e.target.value : Number(e.target.value)) as never)
                                }
                            />
                            <p className="text-muted-foreground text-xs">
                                {f.help} Default {practiceDefaults[f.key]}.
                            </p>
                            {practiceForm.errors[f.key] ? <p className="text-destructive text-xs">{practiceForm.errors[f.key]}</p> : null}
                        </div>
                    ))}
                    <div className="sm:col-span-2">
                        <Button type="submit" disabled={practiceForm.processing}>
                            Save practice rules
                        </Button>
                    </div>
                </form>
            </Section>
        </Page>
    );
}
