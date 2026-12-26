import { Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Coverage = { ui: [number, number]; questions: [number, number]; lessons: [number, number] };
type Lang = { code: string; name: string; published: boolean; built_in: boolean; coverage: Coverage };
type Word = { key: string; en: string; text: string | null; source: 'ai' | 'hq' | 'app' | null };
type Job = { state: 'queued' | 'running' | 'done' | 'failed'; saved?: number; error?: string; at: string } | null;

const PARTS: { part: 'ui' | 'questions' | 'lessons'; label: string }[] = [
    { part: 'ui', label: 'App words' },
    { part: 'questions', label: 'Questions' },
    { part: 'lessons', label: 'Lesson narration' },
];

const pct = ([d, t]: [number, number]) => (t ? Math.round((100 * d) / t) : 0);

/** Sprint 24D: HQ → Languages. Add a language, draft what is missing with AI, check and edit words, publish. */
export default function Languages({
    languages,
    current,
    words,
    q,
    jobs,
}: {
    languages: Lang[];
    current: string;
    words: Word[];
    q: string;
    jobs: Record<string, Job>;
}) {
    const add = useForm({ code: '', name: '' });
    const lang = languages.find((l) => l.code === current)!;
    return (
        <Page
            title="Languages"
            breadcrumbs={[{ title: 'Languages', href: '/hq/languages' }]}
            description="Kannada and English at launch. Add a language, let AI draft what is missing, check it, then publish. A line that loses a number, unit, formula or placeholder is never saved, so it stays in English until you write it. Exam papers follow NTA: English is final."
        >
            <Section title="Languages">
                <div className="grid gap-2">
                    {languages.map((l) => (
                        <div
                            key={l.code}
                            className={`flex flex-wrap items-center gap-3 rounded-lg border p-3 text-sm ${l.code === current ? 'border-teal-600' : ''}`}
                        >
                            <button
                                className="text-left font-medium underline-offset-2 hover:underline"
                                onClick={() => router.get('/hq/languages', { lang: l.code })}
                            >
                                {l.name} <span className="text-muted-foreground">({l.code})</span>
                            </button>
                            <span>App words {pct(l.coverage.ui)}%</span>
                            <span>Questions {pct(l.coverage.questions)}%</span>
                            <span>Lessons {pct(l.coverage.lessons)}%</span>
                            {l.built_in ? (
                                <span className="text-muted-foreground ml-auto">Built in</span>
                            ) : (
                                <Button
                                    size="sm"
                                    className="ml-auto"
                                    variant={l.published ? 'outline' : 'default'}
                                    onClick={() =>
                                        router.post(`/hq/languages/${l.code}/publish`, { published: !l.published }, { preserveScroll: true })
                                    }
                                >
                                    {l.published ? 'Hide from students' : 'Publish to students'}
                                </Button>
                            )}
                        </div>
                    ))}
                </div>
                <div className="mt-3 flex flex-wrap items-center gap-2">
                    <Input className="w-24" placeholder="Code (hi)" value={add.data.code} onChange={(e) => add.setData('code', e.target.value)} />
                    <Input
                        className="w-48"
                        placeholder="Name in its own script"
                        value={add.data.name}
                        onChange={(e) => add.setData('name', e.target.value)}
                    />
                    <Button disabled={add.processing} onClick={() => add.post('/hq/languages', { onSuccess: () => add.reset() })}>
                        Add language
                    </Button>
                </div>
            </Section>
            <Section
                title={`Draft what is missing in ${lang.name}`}
                description="Uses the AI key from HQ → Integrations. Drafts are marked AI; students see the same AI note as on all content, and repeated reports hide a line until it is fixed."
            >
                <div className="flex flex-wrap gap-2">
                    {PARTS.map(({ part, label }) => {
                        const j = jobs[part];
                        return (
                            <div key={part} className="flex items-center gap-2 rounded-lg border p-2 text-sm">
                                <span>{label}</span>
                                <Button
                                    size="sm"
                                    disabled={j?.state === 'queued' || j?.state === 'running'}
                                    onClick={() => router.post(`/hq/languages/${current}/translate`, { part }, { preserveScroll: true })}
                                >
                                    Draft missing
                                </Button>
                                {j ? (
                                    <span className="text-muted-foreground">
                                        {j.state === 'done'
                                            ? `${j.saved} drafted`
                                            : j.state === 'failed'
                                              ? `Stopped: ${j.error}`
                                              : j.state === 'queued'
                                                ? 'Waiting…'
                                                : 'Drafting…'}
                                    </span>
                                ) : null}
                            </div>
                        );
                    })}
                </div>
            </Section>
            <Section
                title="App words"
                description="Missing words first. Edit any line; your edits are marked HQ and are kept when AI drafts again. Words shipped with the app can be improved here too."
            >
                <Input
                    className="mb-2 max-w-sm"
                    placeholder="Search English or key"
                    defaultValue={q}
                    onKeyDown={(e) => {
                        if (e.key === 'Enter')
                            router.get('/hq/languages', { lang: current, q: (e.target as HTMLInputElement).value }, { preserveState: true });
                    }}
                />
                <div className="grid gap-1">
                    {words.map((w) => (
                        <WordRow key={w.key} code={current} word={w} />
                    ))}
                </div>
            </Section>
        </Page>
    );
}

function WordRow({ code, word }: { code: string; word: Word }) {
    const [text, setText] = useState(word.text ?? '');
    const changed = text !== (word.text ?? '');
    return (
        <div className="grid grid-cols-1 items-center gap-2 border-b py-1 text-sm md:grid-cols-[14rem_1fr_1fr_auto]">
            <span className="text-muted-foreground truncate font-mono text-xs" title={word.key}>
                {word.key}
            </span>
            <span>{word.en}</span>
            <Input
                aria-label={`${word.key} in ${code}`}
                value={text}
                placeholder="Not written yet (shows English)"
                onChange={(e) => setText(e.target.value)}
            />
            <span className="flex items-center gap-2">
                {word.source ? (
                    <span className="text-muted-foreground text-xs">{word.source === 'ai' ? 'AI' : word.source === 'hq' ? 'HQ' : 'App'}</span>
                ) : null}
                <Button
                    size="sm"
                    variant="outline"
                    disabled={!changed}
                    onClick={() => router.post(`/hq/languages/${code}/word`, { key: word.key, text }, { preserveScroll: true })}
                >
                    Save
                </Button>
            </span>
        </div>
    );
}
