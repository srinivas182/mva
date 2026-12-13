import { Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';

type Person = {
    id: number;
    name: string;
    email: string;
    role: string;
    subjects: string[];
    two_factor: boolean;
    me: boolean;
    last_sign_in: string | null;
};
type Props = {
    people: Person[];
    roles: Record<string, string>;
    subjects: string[];
    link: { name: string; url: string } | null;
    two_factor_required: boolean;
};

const select = 'border-input bg-background h-9 rounded-md border px-3 text-sm';

function PersonForm({ p, roles, subjects }: { p?: Person; roles: Record<string, string>; subjects: string[] }) {
    const form = useForm({ name: p?.name ?? '', email: p ? '' : '', role: p?.role ?? 'subject_expert', subjects: p?.subjects ?? [] });
    const d = form.data;
    const k = p?.id ?? 'new';
    return (
        <div className="grid gap-3">
            <div className="grid gap-3 sm:grid-cols-3">
                <div className="grid gap-1">
                    <Label htmlFor={`n${k}`}>Name</Label>
                    <Input id={`n${k}`} value={d.name} onChange={(e) => form.setData('name', e.target.value)} />
                </div>
                {!p ? (
                    <div className="grid gap-1">
                        <Label htmlFor={`e${k}`}>Email</Label>
                        <Input id={`e${k}`} type="email" value={d.email} onChange={(e) => form.setData('email', e.target.value)} />
                    </div>
                ) : null}
                <div className="grid gap-1">
                    <Label htmlFor={`r${k}`}>Role</Label>
                    <select id={`r${k}`} className={select} value={d.role} onChange={(e) => form.setData('role', e.target.value)}>
                        {Object.entries(roles).map(([v, l]) => (
                            <option key={v} value={v}>
                                {l}
                            </option>
                        ))}
                    </select>
                </div>
            </div>
            {d.role === 'subject_expert' ? (
                <div className="flex flex-wrap gap-3 text-sm">
                    <span className="font-medium">Checks:</span>
                    {subjects.map((s) => (
                        <label key={s} className="flex items-center gap-1.5">
                            <input
                                type="checkbox"
                                checked={d.subjects.includes(s)}
                                onChange={() =>
                                    form.setData('subjects', d.subjects.includes(s) ? d.subjects.filter((x) => x !== s) : [...d.subjects, s])
                                }
                            />
                            {s}
                        </label>
                    ))}
                </div>
            ) : null}
            {Object.values(form.errors).length ? <p className="text-sm text-red-600">{Object.values(form.errors)[0]}</p> : null}
            <div>
                <Button
                    size="sm"
                    disabled={form.processing}
                    onClick={() => form.post(p ? `/hq/team/${p.id}` : '/hq/team', { preserveScroll: true, onSuccess: () => !p && form.reset() })}
                >
                    {p ? 'Save' : 'Add and make a set-password link'}
                </Button>
            </div>
        </div>
    );
}

export default function Team({ people, roles, subjects, link, two_factor_required }: Props) {
    return (
        <Page
            title="Team"
            breadcrumbs={[{ title: 'Team', href: '/hq/team' }]}
            description="Everyone who can sign in to HQ or review content. New people get a one-time link to set their own password, valid for 60 minutes; nobody shares passwords."
        >
            {link ? (
                <div className="rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm">
                    <p className="font-semibold">Set-password link for {link.name}</p>
                    <p className="mt-1 font-mono text-xs break-all">{link.url}</p>
                    <div className="mt-2 flex gap-2">
                        <Button size="sm" variant="outline" onClick={() => navigator.clipboard?.writeText(link.url)}>
                            Copy link
                        </Button>
                    </div>
                    <p className="text-muted-foreground mt-2 text-xs">Send it to them directly (WhatsApp or email). It works once, for 60 minutes.</p>
                </div>
            ) : null}
            <Section title="People">
                <div className="grid gap-3">
                    {people.map((p) => (
                        <details key={p.id} className="rounded-xl border">
                            <summary className="flex cursor-pointer flex-wrap items-center gap-2 p-3">
                                <span className="font-semibold">{p.name}</span>
                                <span className="text-muted-foreground text-sm">{p.email}</span>
                                <Badge variant="outline">{roles[p.role] ?? p.role}</Badge>
                                {p.subjects.length ? <span className="text-muted-foreground text-xs">{p.subjects.join(', ')}</span> : null}
                                {p.two_factor ? (
                                    <Badge variant="secondary">Two-step on</Badge>
                                ) : (
                                    <Badge className="bg-amber-100 text-amber-900">
                                        {two_factor_required ? 'Two-step needed at next sign-in' : 'Two-step off'}
                                    </Badge>
                                )}
                                <span className="text-muted-foreground ml-auto text-xs">
                                    {p.last_sign_in ? `Last sign-in ${p.last_sign_in}` : 'Not signed in yet'}
                                </span>
                            </summary>
                            <div className="grid gap-3 border-t p-3">
                                <PersonForm p={p} roles={roles} subjects={subjects} />
                                <div className="flex gap-2">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(`/hq/team/${p.id}/link`, {}, { preserveScroll: true })}
                                    >
                                        New set-password link
                                    </Button>
                                    {!p.me ? (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            className="text-red-700"
                                            onClick={() =>
                                                window.confirm(`Remove ${p.name}? They are signed out everywhere.`) &&
                                                router.delete(`/hq/team/${p.id}`, { preserveScroll: true })
                                            }
                                        >
                                            Remove
                                        </Button>
                                    ) : null}
                                </div>
                            </div>
                        </details>
                    ))}
                </div>
            </Section>
            <Section title="Add someone">
                <PersonForm roles={roles} subjects={subjects} />
            </Section>
        </Page>
    );
}
