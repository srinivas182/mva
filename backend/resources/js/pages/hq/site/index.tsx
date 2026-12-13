import { Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, router, useForm } from '@inertiajs/react';

type Row = { slug: string; title: string; live: boolean; url: string; waiting: boolean; updated: string | null };

export default function SitePages({ pages, second_approver }: { pages: Row[]; second_approver: boolean }) {
    const form = useForm({ slug: '', title: '' });
    return (
        <Page
            title="Website"
            breadcrumbs={[{ title: 'Website', href: '/hq/site' }]}
            description="Every public page is made of blocks you can edit. Changes go live only after approval, and every published version is kept, so you can go back in one click."
        >
            <Section title="Pages">
                <div className="grid gap-2">
                    {pages.map((p) => (
                        <div key={p.slug} className="flex flex-wrap items-center gap-3 rounded-lg border p-3">
                            <Link href={`/hq/site/${p.slug}`} className="font-semibold underline-offset-4 hover:underline">
                                {p.title}
                            </Link>
                            <code className="text-muted-foreground text-xs">/{p.slug === 'home' ? '' : p.slug}</code>
                            {p.live ? <Badge variant="secondary">Live</Badge> : <Badge variant="outline">Not on the website</Badge>}
                            {p.waiting ? <Badge className="bg-amber-100 text-amber-900">Waiting for approval</Badge> : null}
                            <span className="text-muted-foreground ml-auto text-xs">{p.updated}</span>
                            {p.live ? (
                                <a className="text-primary text-sm underline" href={p.url} target="_blank" rel="noreferrer">
                                    Open
                                </a>
                            ) : null}
                        </div>
                    ))}
                </div>
            </Section>
            <Section title="New page" description="For example About us, Fees, For colleges or Scholarships. It starts as a draft.">
                <div className="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                    <div className="grid gap-1.5">
                        <Label htmlFor="title">Page title</Label>
                        <Input
                            id="title"
                            value={form.data.title}
                            onChange={(e) => {
                                const t = e.target.value;
                                form.setData({
                                    title: t,
                                    slug: t
                                        .toLowerCase()
                                        .replace(/[^a-z0-9]+/g, '-')
                                        .replace(/^-|-$/g, '')
                                        .slice(0, 60),
                                });
                            }}
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="slug">Address</Label>
                        <Input id="slug" value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} />
                    </div>
                    <Button onClick={() => form.post('/hq/site')} disabled={!form.data.slug || !form.data.title || form.processing}>
                        Create page
                    </Button>
                </div>
                {form.errors.slug ? <p className="mt-2 text-sm text-red-600">{form.errors.slug}</p> : null}
            </Section>
            <Section title="Approval">
                <label className="flex items-start gap-2 text-sm">
                    <input
                        className="mt-1"
                        type="checkbox"
                        checked={second_approver}
                        onChange={(e) => router.post('/hq/site/settings', { second_approver: e.target.checked }, { preserveScroll: true })}
                    />
                    <span>
                        A different HQ person must approve each change
                        <span className="text-muted-foreground block text-xs">
                            Off while the team is small: the editor can approve their own change after previewing it.
                        </span>
                    </span>
                </label>
            </Section>
        </Page>
    );
}
