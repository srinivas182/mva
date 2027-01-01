import { Markdown } from './markdown';

// Sprint 28A: shared by the review page and the Content Studio topic workspace.
export type Flashcard = { front: string; back: string };
export type Trap = { trap: string; why_students_fall: string; how_to_avoid: string };
export type Scene = { order: number; narration: string; visual: string; models_needed: string[]; checkpoint_question: string | null };
export type ItemBody = {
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
