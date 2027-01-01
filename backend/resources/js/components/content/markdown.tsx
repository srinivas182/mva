import { Fragment, type ReactNode } from 'react';

/**
 * Sprint 28A: a small, safe Markdown view for notes (## headings, - bullets, 1. numbered lists, **bold**).
 * It builds React elements, never raw HTML, so nothing in the text can run as code.
 */
function inline(text: string): ReactNode[] {
    return text
        .split(/(\*\*[^*]+\*\*)/g)
        .map((part, i) =>
            part.startsWith('**') && part.endsWith('**') ? <strong key={i}>{part.slice(2, -2)}</strong> : <Fragment key={i}>{part}</Fragment>,
        );
}

export function Markdown({ text }: { text: string }) {
    const blocks: ReactNode[] = [];
    let list: { ordered: boolean; items: string[] } | null = null;
    const flush = () => {
        if (!list) return;
        const Tag = list.ordered ? 'ol' : 'ul';
        blocks.push(
            <Tag key={blocks.length} className={list.ordered ? 'list-decimal space-y-1 pl-5' : 'list-disc space-y-1 pl-5'}>
                {list.items.map((x, i) => (
                    <li key={i}>{inline(x)}</li>
                ))}
            </Tag>,
        );
        list = null;
    };
    for (const raw of text.split('\n')) {
        const line = raw.trimEnd();
        const bullet = line.match(/^\s*[-*]\s+(.*)$/);
        const numbered = line.match(/^\s*\d+[.)]\s+(.*)$/);
        if (bullet || numbered) {
            const ordered = !!numbered;
            if (list && list.ordered !== ordered) flush();
            list ??= { ordered, items: [] };
            list.items.push((bullet ?? numbered)![1]);
            continue;
        }
        flush();
        const heading = line.match(/^(#{1,4})\s+(.*)$/);
        if (heading) {
            const size = heading[1].length <= 2 ? 'text-base' : 'text-sm';
            blocks.push(
                <h3 key={blocks.length} className={`${size} mt-3 font-bold text-[var(--brand-ink)] first:mt-0`}>
                    {inline(heading[2])}
                </h3>,
            );
        } else if (line.trim() !== '') {
            blocks.push(<p key={blocks.length}>{inline(line)}</p>);
        }
    }
    flush();
    return <div className="space-y-2 text-sm leading-relaxed">{blocks}</div>;
}
