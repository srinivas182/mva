import { Section, StatusBadge } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { router, usePage } from '@inertiajs/react';
import { Play, Send } from 'lucide-react';
import { useMemo, useState } from 'react';

type Row = {
    topic_id: number;
    title: string;
    pack: boolean;
    parts: number;
    questions: number;
    levels: number[];
    minutes_en: number;
    minutes_kn: number;
    ai: number;
    voice: number;
    render: number | null;
    text_total: number;
    video_total: number;
    nothing: boolean;
};
export type ProductionData = {
    estimate: { rows: Row[]; prices: { voice_name: string; kannada_on: boolean; render_minute: number | null } };
    runs: {
        id: number;
        status: string;
        budget: number;
        estimate: number;
        spent: number;
        topics: number;
        by: string | null;
        questions: number;
        items: number;
        at: string | null;
    }[];
    publishable: { items: number; questions: number; blocked: number };
    published_at: string | null;
};

const rupees = (n: number) => `₹${Math.round(n).toLocaleString('en-IN')}`;
const levelRange = (l: number[]) => (l.length === 0 ? '' : l.length === 1 ? `L${l[0]}` : `L${l[0]}–L${l[l.length - 1]}`);
const RUN: Record<string, string> = { running: 'running', done: 'completed', stopped: 'failed' };

/** Sprint 28C: what each topic still needs and what it costs, a run with a budget cap, and "Publish chapter". */
export function Production({ unitId, data }: { unitId: number; data: ProductionData }) {
    const rows = data.estimate.rows;
    const [selected, setSelected] = useState<number[]>(rows.filter((r) => r.text_total > 0).map((r) => r.topic_id));
    const chosen = useMemo(() => rows.filter((r) => selected.includes(r.topic_id)), [rows, selected]);
    const text = chosen.reduce((n, r) => n + r.text_total, 0);
    const video = chosen.reduce((n, r) => n + r.video_total, 0);
    const minutes = chosen.reduce((n, r) => n + r.minutes_en + r.minutes_kn, 0);
    const [budget, setBudget] = useState<string>('');
    const suggested = Math.max(10, Math.ceil((text * 1.2) / 10) * 10);
    const errors = usePage().props.errors as Record<string, string>;
    const [busy, setBusy] = useState(false);
    const start = () => {
        setBusy(true);
        router.post(
            `/studio/chapters/${unitId}/run`,
            { topic_ids: selected, budget: Number(budget || suggested) },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    };
    const publish = () => {
        if (window.confirm('Publish this chapter? Everything that passed its automatic checks is approved and students see it.')) {
            router.post(`/studio/chapters/${unitId}/publish`, {}, { preserveScroll: true });
        }
    };

    return (
        <>
            <Section
                title="Make what is missing"
                description={`Only what each topic still needs is counted. Text (topic pack, video parts, questions) is made now. Videos are built from their lesson pages once experts approve every 3D scene; their cost is shown so you can plan. Voice: ${data.estimate.prices.voice_name}${data.estimate.prices.kannada_on ? ', English and Kannada' : ', English (Kannada is switched off)'}.`}
            >
                <div className="-mx-2 overflow-x-auto">
                    <table className="w-full min-w-[760px] text-sm">
                        <thead>
                            <tr className="text-muted-foreground text-left text-xs">
                                <th className="w-8 px-2 pb-2">
                                    <Checkbox
                                        aria-label="Choose all topics"
                                        checked={selected.length === rows.length && rows.length > 0}
                                        onCheckedChange={(on) => setSelected(on ? rows.map((r) => r.topic_id) : [])}
                                    />
                                </th>
                                <th className="px-2 pb-2 font-semibold">Topic</th>
                                <th className="px-2 pb-2 font-semibold">Topic pack</th>
                                <th className="px-2 pb-2 font-semibold">Video parts</th>
                                <th className="px-2 pb-2 font-semibold">Questions</th>
                                <th className="px-2 pb-2 text-right font-semibold">Text now</th>
                                <th className="px-2 pb-2 text-right font-semibold">Videos later</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {rows.map((r) => (
                                <tr key={r.topic_id} className={r.nothing ? 'text-muted-foreground' : ''}>
                                    <td className="px-2 py-2">
                                        <Checkbox
                                            aria-label={`Choose ${r.title}`}
                                            checked={selected.includes(r.topic_id)}
                                            onCheckedChange={(on) =>
                                                setSelected(on ? [...selected, r.topic_id] : selected.filter((x) => x !== r.topic_id))
                                            }
                                        />
                                    </td>
                                    <td className="px-2 py-2 font-medium">{r.title}</td>
                                    <td className="px-2 py-2">{r.pack ? 'To make' : 'Done'}</td>
                                    <td className="px-2 py-2">{r.parts ? `${r.parts} to make` : 'Done'}</td>
                                    <td className="px-2 py-2">{r.questions ? `${r.questions} (${levelRange(r.levels)})` : 'Enough'}</td>
                                    <td className="px-2 py-2 text-right tabular-nums">{r.text_total ? rupees(r.text_total) : '–'}</td>
                                    <td className="px-2 py-2 text-right tabular-nums">
                                        {r.video_total ? `${rupees(r.video_total)} (${r.minutes_en + r.minutes_kn} min)` : '–'}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="border-t-2 font-semibold">
                                <td />
                                <td className="px-2 py-2" colSpan={4}>
                                    {chosen.length} of {rows.length} topics chosen
                                </td>
                                <td className="px-2 py-2 text-right tabular-nums">{rupees(text)}</td>
                                <td className="px-2 py-2 text-right tabular-nums">
                                    {rupees(video)} ({minutes} min)
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                {data.estimate.prices.render_minute === null && (
                    <p className="text-muted-foreground mt-2 text-xs">
                        Rendering is not priced yet: enter the render server's rate in Unit economics.
                    </p>
                )}
                <div className="mt-4 flex flex-wrap items-end gap-3">
                    <label className="grid gap-1 text-sm font-medium">
                        Budget for this run (₹)
                        <Input
                            type="number"
                            min={1}
                            className="w-40"
                            value={budget}
                            placeholder={String(suggested)}
                            onChange={(e) => setBudget(e.target.value)}
                        />
                    </label>
                    <Button onClick={start} disabled={busy || chosen.length === 0 || text === 0}>
                        <Play className="mr-1 size-4" /> Run {chosen.length} topic{chosen.length === 1 ? '' : 's'}
                    </Button>
                    <span className="text-muted-foreground text-xs">
                        The run stops by itself when it reaches the budget. Leave blank for the estimate plus 20%.
                    </span>
                </div>
                {(errors?.budget || errors?.topics) && (
                    <p role="alert" className="mt-2 text-sm text-rose-700">
                        {errors.budget ?? errors.topics}
                    </p>
                )}
                {data.runs.length > 0 && (
                    <div className="mt-6">
                        <h3 className="mb-2 text-sm font-semibold">Runs</h3>
                        <ul className="divide-y text-sm">
                            {data.runs.map((r) => (
                                <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 py-2">
                                    <div>
                                        <span className="font-medium">
                                            {r.topics} topic{r.topics === 1 ? '' : 's'}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {' '}
                                            {r.at ? `started ${r.at}` : ''}
                                            {r.by ? ` by ${r.by}` : ''}. {r.questions} questions and {r.items} items made.
                                        </span>
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <span className="tabular-nums">
                                            {rupees(r.spent)} spent of {rupees(r.budget)} (estimate {rupees(r.estimate)})
                                        </span>
                                        <StatusBadge status={RUN[r.status] ?? r.status} />
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </Section>

            <Section
                title="Publish chapter"
                description="Approves every topic item and question of this chapter that passed its automatic checks, so students see them. Anything with a failed check, a report or requested changes waits for a person. 3D scenes and videos are approved on their own pages."
            >
                <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                    <div>
                        <strong>{data.publishable.items}</strong> topic items and <strong>{data.publishable.questions}</strong> questions ready to
                        publish
                        {data.publishable.blocked > 0 && <span className="text-orange-700">, {data.publishable.blocked} need fixing first</span>}.
                        {data.published_at && <div className="text-muted-foreground text-xs">Last published {data.published_at}.</div>}
                    </div>
                    <Button onClick={publish} disabled={data.publishable.items + data.publishable.questions === 0}>
                        <Send className="mr-1 size-4" /> Publish chapter
                    </Button>
                </div>
            </Section>
        </>
    );
}
