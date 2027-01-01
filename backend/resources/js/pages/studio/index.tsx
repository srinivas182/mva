import { Page } from '@/components/content/ui';
import { Count, ExamFilter, plural, Progress, SubjectIcon, type Exam } from '@/components/studio/ui';
import { Link } from '@inertiajs/react';

type Card = { name: string; slug: string; chapters: number; topics: number; progress: number; feedback: number; attention: number; exams: string[] };

/** Sprint 28A: Content Studio home — one card per subject. */
export default function StudioIndex({ subjects, exams, exam }: { subjects: Card[]; exams: Exam[]; exam: string | null }) {
    const q = exam ? `?exam=${exam}` : '';
    return (
        <Page
            title="Content Studio"
            breadcrumbs={[{ title: 'Content Studio', href: '/studio' }]}
            description="Everything students learn, organised by subject, class, chapter and topic. Open a subject to see each chapter's progress, fix feedback and publish."
            actions={<ExamFilter exams={exams} exam={exam} base="/studio" />}
        >
            {subjects.length === 0 && (
                <p className="text-muted-foreground rounded-xl border border-dashed p-8 text-center text-sm">
                    No subjects yet. Upload and confirm a syllabus in Exams and syllabus first.
                </p>
            )}
            <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                {subjects.map((s) => (
                    <Link
                        key={s.slug}
                        href={`/studio/${s.slug}${q}`}
                        className="group bg-card flex flex-col gap-4 rounded-2xl border p-5 transition-shadow hover:shadow-md focus-visible:ring-2 focus-visible:ring-[#0e6b73] focus-visible:outline-none"
                    >
                        <div className="flex items-center gap-3">
                            <span className="grid size-11 place-items-center rounded-xl bg-[#0e6b73]/10 text-[#0e6b73]">
                                <SubjectIcon name={s.name} className="size-6" />
                            </span>
                            <div>
                                <div className="text-lg font-bold text-[var(--brand-ink)] group-hover:underline">{s.name}</div>
                                <div className="text-muted-foreground text-xs">
                                    {plural(s.chapters, 'chapter')}, {plural(s.topics, 'topic')}
                                </div>
                            </div>
                        </div>
                        <Progress value={s.progress} />
                        <div className="flex flex-wrap items-center gap-1.5">
                            <Count n={s.feedback} label="feedback" tone="orange" />
                            <Count n={s.attention} label={s.attention === 1 ? 'topic needs attention' : 'topics need attention'} tone="indigo" />
                            {!s.feedback && !s.attention && <span className="text-muted-foreground text-xs">Nothing waiting</span>}
                        </div>
                        <div className="text-muted-foreground mt-auto text-xs">{s.exams.join(', ')}</div>
                    </Link>
                ))}
            </div>
        </Page>
    );
}
