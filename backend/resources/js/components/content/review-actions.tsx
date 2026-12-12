import { Textarea } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { router } from '@inertiajs/react';
import { useState } from 'react';

/** Approve / request changes / reject, with the comment rules enforced by the server. */
export function ReviewActions({ url, flagged, hasNext }: { url: string; flagged: boolean; hasNext: boolean }) {
    const [comment, setComment] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    const decide = (decision: 'approved' | 'changes_requested' | 'rejected') => {
        setBusy(true);
        router.post(
            url,
            { decision, comment, go_next: hasNext },
            { preserveScroll: true, onError: (e) => setErrors(e), onSuccess: () => setComment(''), onFinish: () => setBusy(false) },
        );
    };

    return (
        <div className="space-y-3">
            <Textarea
                placeholder={
                    flagged ? 'An automatic check failed — say what you verified before approving' : 'Comment (needed to reject or ask for changes)'
                }
                value={comment}
                onChange={(e) => setComment(e.target.value)}
                aria-label="Review comment"
            />
            {(errors.comment || errors.decision) && <p className="text-sm text-rose-600">{errors.comment ?? errors.decision}</p>}
            <div className="flex flex-wrap gap-2">
                <Button disabled={busy} onClick={() => decide('approved')} className="bg-emerald-600 hover:bg-emerald-700">
                    Approve{hasNext ? ' & next' : ''}
                </Button>
                <Button disabled={busy} variant="outline" onClick={() => decide('changes_requested')}>
                    Ask for changes
                </Button>
                <Button disabled={busy} variant="outline" className="text-rose-700" onClick={() => decide('rejected')}>
                    Reject
                </Button>
            </div>
        </div>
    );
}

export type History = {
    decisions: { decision: string; comment: string | null; version: number; by: string | null; at: string }[];
    versions: { version: number; note: string | null; by: string; at: string }[];
};

export function HistoryList({ history }: { history: History }) {
    return (
        <div className="space-y-3 text-sm">
            {history.decisions.map((d, i) => (
                <div key={`d${i}`}>
                    <span className="font-medium">{d.decision.replaceAll('_', ' ')}</span> · v{d.version} · {d.by} ·{' '}
                    <span className="text-muted-foreground">{d.at}</span>
                    {d.comment && <div className="text-muted-foreground">“{d.comment}”</div>}
                </div>
            ))}
            <div className="text-muted-foreground border-t pt-2">
                {history.versions.map((v) => (
                    <div key={v.version}>
                        v{v.version} · {v.note ?? '—'} · {v.by} · {v.at}
                    </div>
                ))}
            </div>
        </div>
    );
}
