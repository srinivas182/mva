import { Empty, LEVELS, Page, Section, td, th } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Link, router } from '@inertiajs/react';

type Row = {
    id: number;
    status: string;
    level: number;
    answer_type: string;
    origin: string;
    stem: string;
    variants: number;
    where: string;
    pattern: string | null;
};
type Paged = { data: Row[]; links: { url: string | null; label: string; active: boolean }[] };
const STATUS: Record<string, string> = { draft: 'Draft', approved: 'Approved', retired: 'Retired' };

/** Sprint 16A: every parametric template. */
export default function Templates({ templates, status }: { templates: Paged; status: string | null }) {
    return (
        <Page
            title="Templates"
            breadcrumbs={[{ title: 'Templates', href: '/review/templates' }]}
            description="A template turns one checked question into endless variants: the same skill, question type and level, with new numbers each time. MVA works out every answer and wrong option itself, so a template is reviewed once. Start one from any single-answer or numerical question with “Make a template”."
        >
            <div className="flex gap-2">
                {[null, 'draft', 'approved', 'retired'].map((s) => (
                    <button
                        key={s ?? 'all'}
                        type="button"
                        onClick={() => router.get('/review/templates', s ? { status: s } : {})}
                        className={`rounded-full border px-3 py-1 text-sm ${status === s ? 'bg-primary text-primary-foreground' : ''}`}
                    >
                        {s ? STATUS[s] : 'All'}
                    </button>
                ))}
            </div>
            <Section title="Templates">
                {templates.data.length === 0 ? (
                    <Empty>No templates yet.</Empty>
                ) : (
                    <table className="w-full text-sm">
                        <thead>
                            <tr>
                                <th className={th}>Template</th>
                                <th className={th}>Where</th>
                                <th className={th}>Level</th>
                                <th className={th}>Variants</th>
                                <th className={th}>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {templates.data.map((t) => (
                                <tr key={t.id} className="border-b align-top last:border-0">
                                    <td className={td}>
                                        <Link href={`/review/templates/${t.id}`} className="hover:underline">
                                            {t.stem}
                                        </Link>
                                        {t.pattern ? <div className="text-muted-foreground text-xs">{t.pattern}</div> : null}
                                    </td>
                                    <td className={td}>{t.where}</td>
                                    <td className={td}>{LEVELS[t.level]}</td>
                                    <td className={td}>{t.variants}</td>
                                    <td className={td}>
                                        <Badge variant={t.status === 'approved' ? 'default' : 'secondary'}>{STATUS[t.status]}</Badge>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </Section>
        </Page>
    );
}
