import { ModelStatus, QuotaPill } from '@/components/content/models';
import { Empty, Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Link, router } from '@inertiajs/react';
import { AlertTriangle, Check, Copy } from 'lucide-react';
import { useState } from 'react';

type Req = {
    id: number;
    name: string;
    subject: string | null;
    prompt: string | null;
    parts: string[];
    high_risk: boolean;
    used_in: string[];
    status: string;
    asset_id: number | null;
    generated_at: string | null;
};

function PromptRow({ r }: { r: Req }) {
    const [copied, setCopied] = useState(false);
    const copy = async () => {
        if (!r.prompt) return;
        await navigator.clipboard.writeText(r.prompt);
        setCopied(true);
        setTimeout(() => setCopied(false), 1500);
    };
    return (
        <li className="grid gap-3 py-4 md:grid-cols-[1fr_auto]">
            <div className="space-y-1.5">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="font-semibold">{r.name}</span>
                    <ModelStatus status={r.status} />
                    {r.high_risk && (
                        <span className="inline-flex items-center gap-1 text-xs text-amber-700">
                            <AlertTriangle className="size-3" /> expert check
                        </span>
                    )}
                </div>
                {r.prompt ? (
                    <p className="bg-muted/60 rounded-md p-3 text-sm leading-relaxed">{r.prompt}</p>
                ) : (
                    <p className="text-muted-foreground text-sm">Prompt not written yet.</p>
                )}
                {r.parts.length > 0 && <p className="text-muted-foreground text-xs">Separate parts: {r.parts.join(', ')}</p>}
                {r.used_in.length > 0 && <p className="text-muted-foreground text-xs">Used in: {r.used_in.join('; ')}</p>}
            </div>
            <div className="flex flex-wrap items-start gap-2 md:flex-col md:items-stretch">
                <Button size="sm" variant="outline" onClick={copy} disabled={!r.prompt}>
                    {copied ? <Check className="size-4" /> : <Copy className="size-4" />} {copied ? 'Copied' : 'Copy prompt'}
                </Button>
                {!r.generated_at && !r.asset_id && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => router.post(`/hq/model-shopping/${r.id}/generated`, {}, { preserveScroll: true })}
                    >
                        Mark generated
                    </Button>
                )}
                {r.asset_id ? (
                    <Button size="sm" asChild>
                        <Link href={`/models/${r.asset_id}`}>Open model</Link>
                    </Button>
                ) : (
                    <Button size="sm" asChild>
                        <Link href="/models">Upload</Link>
                    </Button>
                )}
            </div>
        </li>
    );
}

export default function Shopping({ requests, quota }: { requests: Req[]; quota: { used: number; limit: number } }) {
    const [limit, setLimit] = useState(String(quota.limit));
    const bySubject = requests.reduce<Record<string, Req[]>>((acc, r) => {
        (acc[r.subject ?? 'Other'] ??= []).push(r);
        return acc;
    }, {});
    const done = requests.filter((r) => r.status === 'approved').length;

    return (
        <Page
            title="Model shopping list"
            breadcrumbs={[
                { title: '3D models', href: '/models' },
                { title: 'Shopping list', href: '/hq/model-shopping' },
            ]}
            description={`Every 3D model the lesson scripts need, merged across topics and exams. ${done} of ${requests.length} approved.`}
            actions={
                <>
                    <QuotaPill {...quota} />
                    <Button onClick={() => router.post('/hq/model-shopping/refresh', {}, { preserveScroll: true })}>
                        Update from lesson scripts
                    </Button>
                </>
            }
        >
            <Section
                title="How to use it"
                description="Copy a prompt, paste it into CGTrader AI, export the result as GLB and upload it against the same line. The list counts generations against your monthly allowance; unused generations do not carry over."
            >
                <form
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post('/hq/model-shopping/quota', { limit: Number(limit) }, { preserveScroll: true });
                    }}
                >
                    <label className="grid gap-1 text-sm">
                        Monthly AI generations in your CGTrader plan
                        <Input type="number" min={1} max={1000} className="w-32" value={limit} onChange={(e) => setLimit(e.target.value)} />
                    </label>
                    <Button variant="outline">Save</Button>
                </form>
            </Section>
            {requests.length === 0 && <Empty>No models yet. Generate lesson scripts, then update the list.</Empty>}
            {Object.entries(bySubject).map(([subject, rows]) => (
                <Section key={subject} title={subject} description={`${rows.length} models`}>
                    <ul className="divide-y">
                        {rows.map((r) => (
                            <PromptRow key={r.id} r={r} />
                        ))}
                    </ul>
                </Section>
            ))}
        </Page>
    );
}
