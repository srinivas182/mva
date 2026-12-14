import { Page, Section } from '@/components/content/ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';

type Person = { id: number; name: string; email: string; role: string; owner: boolean; me: boolean };

export default function PartnerTeam({ people, link }: { people: Person[]; link: { name: string; url: string } | null }) {
    const form = useForm<{ name: string; email: string; role: string; is_mentor: boolean }>({
        name: '',
        email: '',
        role: 'faculty',
        is_mentor: false,
    });
    return (
        <Page
            title="Team"
            breadcrumbs={[{ title: 'Team', href: '/partner/team' }]}
            description="Add lecturers, mentors and office staff. Lecturers see the learning of students in their batches; mentors see the students given to them; staff see students and seats. Only you see earnings and payouts. Everyone signs in with two-step sign-in."
        >
            {link ? (
                <div className="rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm">
                    <p className="font-semibold">Set-password link for {link.name}</p>
                    <p className="mt-1 font-mono text-xs break-all">{link.url}</p>
                    <Button className="mt-2" size="sm" variant="outline" onClick={() => navigator.clipboard?.writeText(link.url)}>
                        Copy link
                    </Button>
                    <p className="text-muted-foreground mt-2 text-xs">Send it to them directly. It works once, for 60 minutes.</p>
                </div>
            ) : null}
            <Section title="People">
                <div className="grid gap-2">
                    {people.map((p) => (
                        <div key={p.id} className="flex flex-wrap items-center gap-2 rounded-xl border p-3">
                            <span className="font-semibold">{p.name}</span>
                            <span className="text-muted-foreground text-sm">{p.email}</span>
                            <Badge variant="outline">{p.role}</Badge>
                            {!p.owner ? (
                                <span className="ml-auto flex gap-2">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(`/partner/team/${p.id}/link`, {}, { preserveScroll: true })}
                                    >
                                        New set-password link
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        className="text-red-700"
                                        onClick={() =>
                                            window.confirm(`Remove ${p.name}? They are signed out everywhere.`) &&
                                            router.delete(`/partner/team/${p.id}`, { preserveScroll: true })
                                        }
                                    >
                                        Remove
                                    </Button>
                                </span>
                            ) : null}
                        </div>
                    ))}
                </div>
            </Section>
            <Section title="Add someone">
                <div className="grid gap-3 sm:grid-cols-4">
                    <div className="grid gap-1">
                        <Label htmlFor="role">Role</Label>
                        <select
                            id="role"
                            className="border-input bg-background h-9 rounded-md border px-3 text-sm"
                            value={form.data.role}
                            onChange={(e) => form.setData('role', e.target.value)}
                        >
                            <option value="faculty">Lecturer</option>
                            <option value="mentor">Mentor</option>
                            <option value="partner_staff">Office staff</option>
                        </select>
                        {form.data.role === 'faculty' ? (
                            <label className="flex items-center gap-2 text-xs">
                                <input type="checkbox" checked={form.data.is_mentor} onChange={(e) => form.setData('is_mentor', e.target.checked)} />{' '}
                                Also a mentor
                            </label>
                        ) : null}
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="name">Name</Label>
                        <Input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="email">Email</Label>
                        <Input id="email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                    </div>
                </div>
                {Object.values(form.errors).length ? <p className="text-sm text-red-600">{Object.values(form.errors)[0]}</p> : null}
                <div>
                    <Button
                        size="sm"
                        disabled={form.processing}
                        onClick={() => form.post('/partner/team', { preserveScroll: true, onSuccess: () => form.reset() })}
                    >
                        Add and make a set-password link
                    </Button>
                </div>
            </Section>
        </Page>
    );
}
