import { Empty, Page, Section, StatusBadge, Textarea } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router, usePoll } from '@inertiajs/react';
import { AlertTriangle, Plus, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';

type TreeUnit = { label: string; title: string; section: string | null; text: string; topics: { title: string }[] };
type Tree = { subjects: { name: string; units: TreeUnit[] }[] };
type Props = {
    import: {
        id: number;
        name: string;
        status: string;
        style: string | null;
        title: string | null;
        tree: Tree | null;
        warnings: string[];
        removed_lines: number;
        error: string | null;
        editable: boolean;
    };
    exam: { id: number; name: string; has_curriculum: boolean };
};

type EditUnit = TreeUnit & { topicsText: string };

export default function SyllabusReview({ import: imp, exam }: Props) {
    usePoll(2500, {}, { autoStart: imp.status === 'uploaded' });

    const initial = useMemo(
        () =>
            (imp.tree?.subjects ?? []).map((s) => ({
                name: s.name,
                units: s.units.map((u) => ({ ...u, topicsText: u.topics.map((t) => t.title).join('\n') })),
            })),
        [imp.tree],
    );
    const [subjects, setSubjects] = useState<{ name: string; units: EditUnit[] }[]>(initial);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);

    const update = (si: number, ui: number, patch: Partial<EditUnit>) => {
        setSubjects((all) => all.map((s, i) => (i !== si ? s : { ...s, units: s.units.map((u, j) => (j !== ui ? u : { ...u, ...patch })) })));
        setDirty(true);
    };
    const removeUnit = (si: number, ui: number) => {
        setSubjects((all) => all.map((s, i) => (i !== si ? s : { ...s, units: s.units.filter((_, j) => j !== ui) })));
        setDirty(true);
    };
    const addUnit = (si: number) => {
        setSubjects((all) =>
            all.map((s, i) =>
                i !== si
                    ? s
                    : {
                          ...s,
                          units: [
                              ...s.units,
                              { label: String(s.units.length + 1), title: 'New unit', section: null, text: '', topics: [], topicsText: '' },
                          ],
                      },
            ),
        );
        setDirty(true);
    };

    const payload = () => ({
        tree: {
            subjects: subjects.map((s) => ({
                name: s.name,
                units: s.units.map((u) => ({
                    label: u.label,
                    title: u.title,
                    section: u.section,
                    text: u.text,
                    topics: u.topicsText
                        .split('\n')
                        .map((t) => ({ title: t.trim() }))
                        .filter((t) => t.title),
                })),
            })),
        },
    });

    const save = (then?: () => void) => {
        setSaving(true);
        router.put(`/hq/syllabus-imports/${imp.id}`, payload(), {
            preserveScroll: true,
            onSuccess: () => {
                setDirty(false);
                then?.();
            },
            onFinish: () => setSaving(false),
        });
    };
    const confirm = () => {
        const go = () => router.post(`/hq/syllabus-imports/${imp.id}/confirm`);
        if (dirty) save(go);
        else go();
    };

    const counts = subjects.map(
        (s) =>
            `${s.name}: ${s.units.length} units, ${s.units.reduce((n, u) => n + u.topicsText.split('\n').filter((t) => t.trim()).length, 0)} topics`,
    );

    return (
        <Page
            title={`Check syllabus — ${exam.name}`}
            breadcrumbs={[
                { title: 'Exams', href: '/hq/exams' },
                { title: exam.name, href: `/hq/exams/${exam.id}` },
                { title: 'Syllabus', href: `/hq/syllabus-imports/${imp.id}` },
            ]}
            description={
                <span className="flex flex-wrap items-center gap-2">
                    {imp.name} <StatusBadge status={imp.status} />
                    {imp.removed_lines > 0 && <span>· {imp.removed_lines} stamp and header lines removed</span>}
                </span>
            }
            actions={
                imp.editable && (
                    <>
                        <Button variant="outline" disabled={!dirty || saving} onClick={() => save()}>
                            Save changes
                        </Button>
                        <Button disabled={saving} onClick={confirm}>
                            Confirm syllabus
                        </Button>
                    </>
                )
            }
        >
            {imp.status === 'uploaded' && <Empty>Reading the PDF… this page updates by itself.</Empty>}
            {imp.error && <div className="rounded-lg border border-rose-300 bg-rose-50 p-4 text-sm text-rose-900">{imp.error}</div>}
            {imp.warnings.length > 0 && (
                <div className="flex gap-2 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950">
                    <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                    <ul>
                        {imp.warnings.map((w) => (
                            <li key={w}>{w}</li>
                        ))}
                    </ul>
                </div>
            )}
            {imp.editable && (
                <Section>
                    <p className="text-sm">
                        Check every unit against the PDF. Topics are one per line — split, merge or correct them as you want students to see them.
                        {exam.has_curriculum &&
                            ' This exam already has a curriculum: new units and topics are added, changed unit text is updated, and nothing is deleted.'}
                    </p>
                    <p className="text-muted-foreground mt-2 text-sm">{counts.join(' · ')}</p>
                </Section>
            )}
            {subjects.map((s, si) => (
                <Section
                    key={s.name}
                    title={s.name}
                    actions={
                        imp.editable && (
                            <Button size="sm" variant="ghost" onClick={() => addUnit(si)}>
                                <Plus className="size-4" /> Add unit
                            </Button>
                        )
                    }
                >
                    <div className="space-y-4">
                        {s.units.map((u, ui) => (
                            <div key={`${si}-${ui}`} className="grid gap-3 rounded-lg border p-3 md:grid-cols-[1fr_2fr]">
                                <div className="space-y-2">
                                    <div className="flex gap-2">
                                        <Input
                                            className="w-16"
                                            value={u.label}
                                            disabled={!imp.editable}
                                            onChange={(e) => update(si, ui, { label: e.target.value })}
                                            aria-label="Unit number"
                                        />
                                        <Input
                                            value={u.title}
                                            disabled={!imp.editable}
                                            onChange={(e) => update(si, ui, { title: e.target.value })}
                                            aria-label="Unit title"
                                        />
                                    </div>
                                    {u.section && <div className="text-muted-foreground text-xs">{u.section}</div>}
                                    <details className="text-muted-foreground text-xs">
                                        <summary className="cursor-pointer">Official text</summary>
                                        <p className="mt-1 whitespace-pre-wrap">{u.text}</p>
                                    </details>
                                    {imp.editable && (
                                        <Button size="sm" variant="ghost" className="text-rose-600" onClick={() => removeUnit(si, ui)}>
                                            <Trash2 className="size-4" /> Remove unit
                                        </Button>
                                    )}
                                </div>
                                <Textarea
                                    rows={Math.min(14, Math.max(4, u.topicsText.split('\n').length + 1))}
                                    value={u.topicsText}
                                    disabled={!imp.editable}
                                    onChange={(e) => update(si, ui, { topicsText: e.target.value })}
                                    aria-label={`Topics in ${u.title}`}
                                />
                            </div>
                        ))}
                    </div>
                </Section>
            ))}
        </Page>
    );
}
