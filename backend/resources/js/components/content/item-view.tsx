import { Markdown } from './markdown';

// Sprint 28A: shared by the review page and the Content Studio topic workspace.
export type Flashcard = { front: string; back: string };
export type Trap = { trap: string; why_students_fall: string; how_to_avoid: string };
export type Scene = { order: number; narration: string; visual: string; models_needed: string[]; checkpoint_question: string | null };
export type MindMapNode = { label: string; note?: string | null; points?: string[] };
export type MindMapBranch = { key?: string; label: string; children: MindMapNode[]; link?: Record<string, string | number> };
export type ItemBody = {
    center?: string;
    branches?: MindMapBranch[];
    markdown?: string;
    items?: (string | Trap)[];
    cards?: Flashcard[];
    scenes?: Scene[];
    what_gets_asked?: string[];
    common_traps?: string[];
    time_savers?: string[];
};

export function ItemView({ type, body }: { type: string; body: ItemBody }) {
    switch (type) {
        case 'notes':
            return <Markdown text={body.markdown ?? ''} />;
        case 'flashcards':
            return (
                <div className="grid gap-3 sm:grid-cols-2">
                    {(body.cards ?? []).map((c, i) => (
                        <div key={i} className="rounded-lg border p-3 text-sm">
                            <div className="font-medium">{c.front}</div>
                            <div className="text-muted-foreground mt-2 border-t pt-2">{c.back}</div>
                        </div>
                    ))}
                </div>
            );
        case 'traps':
            return (
                <ul className="space-y-3 text-sm">
                    {((body.items ?? []) as Trap[]).map((t, i) => (
                        <li key={i} className="rounded-lg border p-3">
                            <div className="font-medium">{t.trap}</div>
                            <div className="text-muted-foreground">Why: {t.why_students_fall}</div>
                            <div>Avoid it: {t.how_to_avoid}</div>
                        </li>
                    ))}
                </ul>
            );
        case 'examiner_card':
            return (
                <div className="grid gap-4 text-sm sm:grid-cols-3">
                    {(['what_gets_asked', 'common_traps', 'time_savers'] as const).map((k) => (
                        <div key={k}>
                            <div className="mb-1 font-medium">
                                {{ what_gets_asked: 'What gets asked', common_traps: 'Common traps', time_savers: 'Time savers' }[k]}
                            </div>
                            <ul className="list-disc space-y-1 pl-5">
                                {(body[k] ?? []).map((x, i) => (
                                    <li key={i}>{x}</li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </div>
            );
        case 'mind_map':
            return <MindMapView center={body.center ?? ''} branches={body.branches ?? []} />;
        case 'lesson_script':
            return (
                <ol className="space-y-3 text-sm">
                    {(body.scenes ?? []).map((s, i) => (
                        <li key={i} className="rounded-lg border p-3">
                            <div className="text-muted-foreground text-xs">Scene {s.order}</div>
                            <div className="mt-1">{s.narration}</div>
                            <div className="text-muted-foreground mt-1">On screen: {s.visual}</div>
                            {s.models_needed?.length > 0 && <div className="text-muted-foreground">3D models: {s.models_needed.join(', ')}</div>}
                            {s.checkpoint_question && <div className="mt-1">Checkpoint: {s.checkpoint_question}</div>}
                        </li>
                    ))}
                </ol>
            );
        default:
            return <ul className="list-disc space-y-1 pl-5 text-sm">{(body.items as string[] | undefined)?.map((x, i) => <li key={i}>{x}</li>)}</ul>;
    }
}

const BRANCH_COLOURS = ['#0E6B73', '#3B4CCA', '#C98A0B', '#D9541E', '#1A8F91', '#7A3FB0'];

/** Sprint 28D: a mind map as coloured branch cards around the centre idea. */
export function MindMapView({ center, branches }: { center: string; branches: MindMapBranch[] }) {
    return (
        <div className="space-y-4">
            <div className="mx-auto w-fit max-w-full rounded-full border-2 border-[#0e6b73] px-5 py-2 text-center font-bold text-[var(--brand-ink)]">
                {center}
            </div>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                {branches.map((b, i) => (
                    <div
                        key={i}
                        className="rounded-xl border border-t-4 p-3 text-sm"
                        style={{ borderTopColor: BRANCH_COLOURS[i % BRANCH_COLOURS.length] }}
                    >
                        <div className="mb-1 font-bold" style={{ color: BRANCH_COLOURS[i % BRANCH_COLOURS.length] }}>
                            {b.label}
                        </div>
                        <ul className="list-disc space-y-1 pl-5">
                            {b.children.map((c, j) => (
                                <li key={j}>
                                    {c.label}
                                    {c.note && <span className="text-muted-foreground"> ({c.note})</span>}
                                    {c.points && c.points.length > 0 && (
                                        <ul className="text-muted-foreground list-[circle] pl-4 text-xs">
                                            {c.points.map((p, k) => (
                                                <li key={k}>{p}</li>
                                            ))}
                                        </ul>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </div>
        </div>
    );
}

/** Sprint 28D: mind map as plain text for editing — a branch per block ("Label:" then "- child" lines). */
export function mindMapToText(branches: MindMapBranch[]): string {
    return branches.map((b) => [`${b.label}:`, ...b.children.map((c) => `- ${c.label}`)].join('\n')).join('\n\n');
}

export function textToMindMap(text: string, old: MindMapBranch[]): MindMapBranch[] {
    return text
        .split(/\n\s*\n/)
        .map((block) =>
            block
                .split('\n')
                .map((l) => l.trim())
                .filter(Boolean),
        )
        .filter((lines) => lines.length > 0)
        .map((lines) => {
            const label = lines[0].replace(/:$/, '');
            const before = old.find((b) => b.label === label);
            const children = lines
                .slice(1)
                .map((l) => l.replace(/^[-*]\s*/, ''))
                .map((l) => before?.children.find((c) => c.label === l) ?? { label: l });
            return { ...(before ?? {}), label, children };
        });
}
