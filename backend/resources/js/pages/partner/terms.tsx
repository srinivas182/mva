import { Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';
import { useForm } from '@inertiajs/react';

type Props = { blocks: { title: string; body: string }[]; accepted: string | null; version: string; can_accept: boolean };

export default function PartnerTerms({ blocks, accepted, version, can_accept }: Props) {
    const form = useForm<{ agree: boolean }>({ agree: false });
    return (
        <Page title="Partner terms" breadcrumbs={[{ title: 'Partner terms', href: '/partner/terms' }]} description={`Version ${version}.`}>
            <Section title={accepted ? `Accepted on ${accepted}` : 'Please read and accept'}>
                <div className="grid max-w-3xl gap-5 text-sm leading-relaxed">
                    {blocks.map((b) => (
                        <div key={b.title}>
                            <h3 className="text-base font-semibold">{b.title}</h3>
                            {b.body.split('\n\n').map((para, i) => (
                                <p key={i} className="mt-2">
                                    {para}
                                </p>
                            ))}
                        </div>
                    ))}
                </div>
                {!accepted ? (
                    can_accept ? (
                        <div className="grid gap-3">
                            <label className="flex items-start gap-2 text-sm">
                                <input
                                    className="mt-1"
                                    type="checkbox"
                                    checked={form.data.agree}
                                    onChange={(e) => form.setData('agree', e.target.checked)}
                                />
                                <span>I have read these terms and accept them for our organisation.</span>
                            </label>
                            {form.errors.agree ? <p className="text-sm text-red-600">Please tick the box to accept.</p> : null}
                            <div>
                                <Button disabled={!form.data.agree || form.processing} onClick={() => form.post('/partner/terms')}>
                                    Accept and continue
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm">
                            Your organisation's owner needs to accept these terms before the portal opens.
                        </p>
                    )
                ) : null}
            </Section>
        </Page>
    );
}
