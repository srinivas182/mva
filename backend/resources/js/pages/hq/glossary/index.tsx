import { Empty, Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router, useForm } from '@inertiajs/react';

type Term = {
    id: number;
    term_en: string;
    term_kn: string | null;
    meaning_en: string;
    meaning_kn: string | null;
    example: string | null;
    status: 'draft' | 'approved';
};
type UnitRow = { id: number; title: string; subject: string | null; exam: string | null; approved: number };

/** Sprint 19D: HQ → Glossary (English–Kannada science words; an expert approves every term). */
export default function Glossary({ units, unitId, terms }: { units: UnitRow[]; unitId: number; terms: Term[] }) {
    const drafts = terms.filter((t) => t.status === 'draft').length;
    return (
        <Page
            title="Glossary"
            breadcrumbs={[{ title: 'Glossary', href: '/hq/glossary' }]}
            description="English–Kannada science words per chapter. AI drafts them; an expert checks the Kannada term (as in Karnataka textbooks), both meanings and the example, then approves. Students see approved terms only."
        >
            <Section title="Chapter">
                <div className="flex flex-wrap items-center gap-2">
                    <select
                        aria-label="Chapter"
                        className="h-9 rounded-md border px-2 text-sm"
                        value={unitId}
                        onChange={(e) => router.get('/hq/glossary', { unit: e.target.value }, { preserveState: false })}
                    >
                        {units.map((u) => (
                            <option key={u.id} value={u.id}>
                                {u.exam} · {u.subject} · {u.title} ({u.approved} approved)
                            </option>
                        ))}
                    </select>
                    <Button onClick={() => router.post(`/hq/glossary/units/${unitId}/draft`, {}, { preserveScroll: true })}>
                        Draft 20 more terms with AI
                    </Button>
                </div>
            </Section>
            <Section title={`Terms (${drafts} waiting for an expert)`}>
                {terms.length === 0 ? <Empty>No terms yet. Draft some with AI.</Empty> : terms.map((t) => <TermRow key={t.id} term={t} />)}
            </Section>
        </Page>
    );
}

function TermRow({ term }: { term: Term }) {
    const form = useForm({
        term_en: term.term_en,
        term_kn: term.term_kn ?? '',
        meaning_en: term.meaning_en,
        meaning_kn: term.meaning_kn ?? '',
        example: term.example ?? '',
        approve: term.status === 'approved',
    });
    const field = (k: 'term_en' | 'term_kn' | 'meaning_en' | 'meaning_kn' | 'example', label: string) => (
        <label className="text-xs">
            {label}
            <Input value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} />
        </label>
    );
    const save = (approve: boolean) => {
        form.transform((d) => ({ ...d, approve }));
        form.put(`/hq/glossary/${term.id}`, { preserveScroll: true });
    };
    return (
        <div className={`mb-3 grid gap-2 rounded-md border p-3 sm:grid-cols-2 ${term.status === 'draft' ? 'border-amber-300' : ''}`}>
            {field('term_en', 'English term')}
            {field('term_kn', 'Kannada term')}
            {field('meaning_en', 'Meaning (English)')}
            {field('meaning_kn', 'Meaning (Kannada)')}
            <div className="sm:col-span-2">{field('example', 'Example')}</div>
            {Object.values(form.errors)[0] && <p className="text-destructive text-sm sm:col-span-2">{Object.values(form.errors)[0]}</p>}
            <div className="flex gap-2 sm:col-span-2">
                <Button size="sm" disabled={form.processing} onClick={() => save(true)}>
                    {term.status === 'approved' ? 'Save (stays approved)' : 'Approve'}
                </Button>
                <Button size="sm" variant="outline" disabled={form.processing} onClick={() => save(false)}>
                    Save as draft
                </Button>
                <Button size="sm" variant="ghost" onClick={() => router.delete(`/hq/glossary/${term.id}`, { preserveScroll: true })}>
                    Remove
                </Button>
            </div>
        </div>
    );
}
