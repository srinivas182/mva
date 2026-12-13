import { Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, router, useForm } from '@inertiajs/react';

type Item = {
    type: 'question' | 'scene' | 'model' | 'item';
    id: number;
    kind: string | null;
    what: string;
    edit_url: string | null;
    paused: boolean;
    students: number;
    reasons: Record<string, number>;
    notes: string[];
    first_at: string | null;
};

const REASONS: Record<string, string> = {
    wrong_answer: 'Wrong answer',
    unclear: 'Unclear',
    typo: 'Typo',
    model_wrong: '3D looks wrong',
    other: 'Other',
};

const KINDS: Record<string, string> = {
    question: 'Question',
    scene: 'Lesson scene',
    flashcard: 'Flashcard',
    examiner: 'Examiner card',
    model: '3D model',
};

export default function Reports({
    items,
    rules,
    canManage,
}: {
    items: Item[];
    rules: { expert_approval: boolean; pause_after_reports: number };
    canManage: boolean;
}) {
    const form = useForm(rules);
    const resolve = (i: Item, outcome: 'fixed' | 'dismissed' | 'removed') =>
        router.post(`/hq/reports/${i.type}/${i.id}`, { outcome }, { preserveScroll: true });

    return (
        <Page
            title="Student reports"
            breadcrumbs={[{ title: 'Student reports', href: '/hq/reports' }]}
            description="Problems reported from the student app by students and by experts using it. Open the item, fix it (a new version, history kept), then mark it fixed: the students who reported it get a thank-you note. A fixed answer key checks earlier answers again and takes wrong mistakes out of notebooks."
        >
            {canManage ? (
                <Section
                    title="Publishing"
                    description="Off (decided 13 Dec 2026): content goes live once it passes the automatic checks; content that failed a check still waits here. On: only expert-approved content reaches students."
                >
                    <form
                        className="grid gap-5 sm:grid-cols-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post('/hq/reports/settings', { preserveScroll: true });
                        }}
                    >
                        <label className="flex items-start gap-3 text-sm">
                            <input
                                type="checkbox"
                                className="mt-1 size-4"
                                checked={form.data.expert_approval}
                                onChange={(e) => form.setData('expert_approval', e.target.checked)}
                            />
                            <span>
                                <span className="font-medium">Expert approval before students see content</span>
                                <span className="text-muted-foreground block">Turn on once subject experts are reviewing.</span>
                            </span>
                        </label>
                        <div className="grid gap-1.5">
                            <Label htmlFor="pause">Hide an item after reports from (students)</Label>
                            <Input
                                id="pause"
                                type="number"
                                value={form.data.pause_after_reports}
                                onChange={(e) => form.setData('pause_after_reports', Number(e.target.value))}
                            />
                            <p className="text-muted-foreground text-xs">It stays hidden until it is fixed or closed. Default 3.</p>
                            {form.errors.pause_after_reports ? <p className="text-destructive text-xs">{form.errors.pause_after_reports}</p> : null}
                        </div>
                        <div className="sm:col-span-2">
                            <Button type="submit" disabled={form.processing}>
                                Save publishing
                            </Button>
                        </div>
                    </form>
                </Section>
            ) : null}

            <Section title={`Open reports (${items.length})`} description="Most-reported first.">
                {items.length === 0 ? <p className="text-muted-foreground text-sm">Nothing reported. Every report from the app lands here.</p> : null}
                <div className="grid gap-3">
                    {items.map((i) => (
                        <div key={`${i.type}-${i.id}`} className="rounded-xl border p-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge variant="secondary">{KINDS[i.kind ?? ''] ?? 'Item'}</Badge>
                                {i.paused ? <Badge variant="destructive">Hidden from students</Badge> : null}
                                <span className="text-muted-foreground text-xs">
                                    {i.students} student{i.students === 1 ? '' : 's'} · first {i.first_at}
                                </span>
                            </div>
                            <p className="mt-2 font-medium">{i.what}</p>
                            <div className="mt-2 flex flex-wrap gap-2">
                                {Object.entries(i.reasons).map(([r, n]) => (
                                    <Badge key={r} variant="outline">
                                        {REASONS[r] ?? r} × {n}
                                    </Badge>
                                ))}
                            </div>
                            {i.notes.length ? (
                                <ul className="text-muted-foreground mt-2 list-disc pl-5 text-sm">
                                    {i.notes.map((n, k) => (
                                        <li key={k}>{n}</li>
                                    ))}
                                </ul>
                            ) : null}
                            <div className="mt-3 flex flex-wrap gap-2">
                                {i.edit_url ? (
                                    <Button asChild size="sm" variant="outline">
                                        <Link href={i.edit_url}>Open and fix</Link>
                                    </Button>
                                ) : null}
                                <Button size="sm" onClick={() => resolve(i, 'fixed')}>
                                    Mark fixed
                                </Button>
                                <Button size="sm" variant="outline" onClick={() => resolve(i, 'dismissed')}>
                                    Nothing wrong
                                </Button>
                                <Button size="sm" variant="destructive" onClick={() => resolve(i, 'removed')}>
                                    Remove from students
                                </Button>
                            </div>
                        </div>
                    ))}
                </div>
            </Section>
        </Page>
    );
}
