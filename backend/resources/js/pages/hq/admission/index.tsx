import { Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

type Counts = { not_started: number; applied: number; ready: number; not_needed: number };
type Item = { key: string; name: string; usual_days: number; link: string | null; counts: Counts };
type Override = { days?: number; link?: string; off?: boolean };

function ItemForm({ item, override, onDone }: { item: Item; override?: Override; onDone: () => void }) {
    const form = useForm({ days: override?.days ?? item.usual_days, link: override?.link ?? item.link ?? '', off: override?.off ?? false });
    return (
        <form
            className="bg-muted/30 grid gap-3 rounded-lg border p-3 sm:grid-cols-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => ({ ...d, link: d.link || null }));
                form.post(`/hq/admission/certificates/${item.key}`, { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <div className="grid gap-1">
                <Label htmlFor={`d-${item.key}`}>Usual days</Label>
                <Input
                    id={`d-${item.key}`}
                    type="number"
                    min={0}
                    max={180}
                    value={form.data.days}
                    onChange={(e) => form.setData('days', Number(e.target.value))}
                />
            </div>
            <div className="grid gap-1 sm:col-span-3">
                <Label htmlFor={`l-${item.key}`}>Official link (.gov.in or .nic.in)</Label>
                <Input id={`l-${item.key}`} value={form.data.link} onChange={(e) => form.setData('link', e.target.value)} />
                {form.errors.link ? <p className="text-destructive text-sm">{form.errors.link}</p> : null}
            </div>
            <label className="flex items-center gap-2 text-sm sm:col-span-3">
                <input type="checkbox" checked={form.data.off} onChange={(e) => form.setData('off', e.target.checked)} />
                Hide this certificate from students (for example when a counselling stops asking for it)
            </label>
            <div>
                <Button type="submit" size="sm" disabled={form.processing}>
                    Save
                </Button>
            </div>
        </form>
    );
}

export default function Admission({
    certificates,
    overrides,
}: {
    certificates: { students_answered: number; items: Item[] };
    overrides: Record<string, Override>;
}) {
    const [open, setOpen] = useState<string | null>(null);
    return (
        <Page
            title="Admission"
            breadcrumbs={[{ title: 'Admission', href: '/hq/admission' }]}
            description="Sprint 22: from exam to college seat. Students see their own certificate list from seven questions; reminders go monthly from Class 12 term 1 and weekly before results, to the student and (with consent) to the parent in Kannada. Only statuses are stored, never certificate or RD numbers."
        >
            <Section
                title="Certificates ready early"
                description={`${certificates.students_answered} students have answered the questions. Counts are across all students.`}
            >
                <div className="grid gap-2">
                    {certificates.items.map((i) => (
                        <div key={i.key} className="rounded-xl border p-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-medium">{i.name}</span>
                                {overrides[i.key]?.off ? <Badge variant="destructive">Hidden</Badge> : null}
                                <span className="text-muted-foreground text-sm">usually {i.usual_days} days</span>
                                <Badge variant="default">{i.counts.ready} ready</Badge>
                                <Badge variant="secondary">{i.counts.applied} applied</Badge>
                                <Badge variant="outline">{i.counts.not_started} not started</Badge>
                                <Badge variant="outline">{i.counts.not_needed} not needed</Badge>
                                <Button size="sm" variant="ghost" className="ml-auto" onClick={() => setOpen(open === i.key ? null : i.key)}>
                                    {open === i.key ? 'Close' : 'Edit'}
                                </Button>
                            </div>
                            {i.link ? (
                                <a className="text-muted-foreground mt-1 block text-sm underline" href={i.link} target="_blank" rel="noreferrer">
                                    {i.link}
                                </a>
                            ) : null}
                            {open === i.key ? (
                                <div className="mt-2">
                                    <ItemForm item={i} override={overrides[i.key]} onDone={() => setOpen(null)} />
                                </div>
                            ) : null}
                        </div>
                    ))}
                </div>
            </Section>
        </Page>
    );
}
