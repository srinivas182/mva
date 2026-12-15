import { Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useForm } from '@inertiajs/react';

type Block = { weekday: number; start_time: string; end_time: string };
const days = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

export default function Availability({ blocks, hours }: { blocks: Block[]; hours: [string, string] }) {
    const form = useForm<{ blocks: Block[] }>({ blocks });
    const set = (i: number, k: keyof Block, v: string | number) =>
        form.setData(
            'blocks',
            form.data.blocks.map((b, j) => (j === i ? { ...b, [k]: v } : b)),
        );
    return (
        <Page
            title="My weekly hours"
            breadcrumbs={[
                { title: 'Counsellor', href: '/counsellor' },
                { title: 'My weekly hours', href: '/counsellor/availability' },
            ]}
            description={`Students book 30-minute sessions inside these hours (and inside call-back hours, ${hours[0]}–${hours[1]}).`}
        >
            <Section title="Hours">
                {form.data.blocks.map((b, i) => (
                    <div key={i} className="flex flex-wrap items-center gap-2">
                        <select
                            className="border-input bg-background h-9 rounded-md border px-3 text-sm"
                            value={b.weekday}
                            onChange={(e) => set(i, 'weekday', Number(e.target.value))}
                            aria-label="Day"
                        >
                            {days.slice(1).map((d, k) => (
                                <option key={d} value={k + 1}>
                                    {d}
                                </option>
                            ))}
                        </select>
                        <Input
                            className="w-32"
                            type="time"
                            value={b.start_time}
                            onChange={(e) => set(i, 'start_time', e.target.value)}
                            aria-label="From"
                        />
                        <Input className="w-32" type="time" value={b.end_time} onChange={(e) => set(i, 'end_time', e.target.value)} aria-label="To" />
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() =>
                                form.setData(
                                    'blocks',
                                    form.data.blocks.filter((_, j) => j !== i),
                                )
                            }
                        >
                            Remove
                        </Button>
                    </div>
                ))}
                <div className="flex gap-2">
                    <Button
                        variant="outline"
                        onClick={() => form.setData('blocks', [...form.data.blocks, { weekday: 1, start_time: '16:00', end_time: '19:00' }])}
                    >
                        Add hours
                    </Button>
                    <Button disabled={form.processing} onClick={() => form.post('/counsellor/availability', { preserveScroll: true })}>
                        Save
                    </Button>
                </div>
            </Section>
        </Page>
    );
}
