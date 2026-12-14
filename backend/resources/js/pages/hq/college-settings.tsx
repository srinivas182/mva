import { Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useForm } from '@inertiajs/react';

type Props = {
    items: Record<string, string>;
    hidden: string[];
    never: string;
    pressure: string;
    caseload: number;
    mva_mentors: boolean;
    groups: { open_on: boolean; open_max: number; friends_max: number; report_threshold: number; chat_on: boolean };
};

function Toggle({ label, checked, onChange, help }: { label: string; checked: boolean; onChange: (v: boolean) => void; help?: string }) {
    return (
        <label className="flex items-start gap-2 text-sm">
            <input type="checkbox" className="mt-1" checked={checked} onChange={(e) => onChange(e.target.checked)} />
            <span>
                {label}
                {help ? <span className="text-muted-foreground block text-xs">{help}</span> : null}
            </span>
        </label>
    );
}

export default function CollegeSettings(p: Props) {
    const form = useForm({ hidden: p.hidden, pressure: p.pressure, caseload: p.caseload, mva_mentors: p.mva_mentors, groups: p.groups });
    const g = form.data.groups;
    const setG = (k: keyof Props['groups'], v: boolean | number) => form.setData('groups', { ...g, [k]: v });
    const err = Object.values(form.errors)[0];
    return (
        <Page
            title="Colleges, mentors and groups"
            breadcrumbs={[{ title: 'Colleges, mentors and groups', href: '/hq/college-settings' }]}
            description="The rules agreed for Sprint 10. Students see the same list of what is shared before they join a batch, so changes here change what they are told."
        >
            <Section
                title="What lecturers and mentors may see"
                description="Only for students who agreed to join a batch (and a parent, for under-18s). Untick an item to stop sharing it."
            >
                {Object.entries(p.items).map(([k, v]) => (
                    <Toggle
                        key={k}
                        label={v}
                        checked={!form.data.hidden.includes(k)}
                        onChange={(on) => form.setData('hidden', on ? form.data.hidden.filter((x) => x !== k) : [...form.data.hidden, k])}
                    />
                ))}
                <p className="text-muted-foreground text-sm">{p.never} This cannot be changed.</p>
            </Section>
            <Section
                title="Words that hold back a note or message"
                description="One per line. Mentors' notes and group names, nicknames and chat are checked against these; phone numbers and links are always held back."
            >
                <textarea
                    className="border-input bg-background min-h-40 w-full rounded-md border p-3 text-sm"
                    value={form.data.pressure}
                    onChange={(e) => form.setData('pressure', e.target.value)}
                    aria-label="Pressure words"
                />
            </Section>
            <Section title="Mentors">
                <div className="grid max-w-xs gap-1">
                    <Label htmlFor="caseload">Students per mentor (most)</Label>
                    <Input
                        id="caseload"
                        type="number"
                        min={5}
                        max={100}
                        value={form.data.caseload}
                        onChange={(e) => form.setData('caseload', Number(e.target.value))}
                    />
                </div>
                <Toggle
                    label="MVA mentors"
                    help="Students without a college mentor can ask for one of MVA's own mentors (HQ → Mentors)."
                    checked={form.data.mva_mentors}
                    onChange={(v) => form.setData('mva_mentors', v)}
                />
            </Section>
            <Section title="Study groups">
                <Toggle label="Open groups run by MVA" checked={g.open_on} onChange={(v) => setG('open_on', v)} />
                <div className="grid gap-3 sm:grid-cols-3">
                    <div className="grid gap-1">
                        <Label>Open group size (most)</Label>
                        <Input type="number" min={10} max={100} value={g.open_max} onChange={(e) => setG('open_max', Number(e.target.value))} />
                    </div>
                    <div className="grid gap-1">
                        <Label>Friends group size (most)</Label>
                        <Input type="number" min={2} max={20} value={g.friends_max} onChange={(e) => setG('friends_max', Number(e.target.value))} />
                    </div>
                    <div className="grid gap-1">
                        <Label>Reports that hide a member</Label>
                        <Input
                            type="number"
                            min={2}
                            max={10}
                            value={g.report_threshold}
                            onChange={(e) => setG('report_threshold', Number(e.target.value))}
                        />
                    </div>
                </div>
                <Toggle
                    label="Friends chat (moderated)"
                    help="Free-text chat in friends groups only, never in open or college groups. Every message is screened before it shows; reported messages hide until HQ looks (HQ → Study groups)."
                    checked={g.chat_on}
                    onChange={(v) => setG('chat_on', v)}
                />
            </Section>
            {err ? <p className="text-sm text-red-600">{err}</p> : null}
            <div>
                <Button disabled={form.processing} onClick={() => form.post('/hq/college-settings', { preserveScroll: true })}>
                    Save settings
                </Button>
            </div>
        </Page>
    );
}
