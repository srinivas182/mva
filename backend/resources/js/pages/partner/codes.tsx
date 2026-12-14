import { Page, Section } from '@/components/content/ui';
import { Button } from '@/components/ui/button';

export default function PartnerCodes({ code, link, qr }: { code: string; link: string; qr: string }) {
    const text = `Study for NEET and JEE on your phone with Mayura Virtual Academy. Use my code ${code} for extra free days: ${link}`;
    return (
        <Page
            title="Code and poster"
            breadcrumbs={[{ title: 'Code and poster', href: '/partner/codes' }]}
            description="Students enter your code in the app (Me → Your plan → Have a code?) within 30 days of joining, or open your link. Please do not post it on coupon or deal sites or in paid ads."
        >
            <Section title="Your code">
                <div className="flex flex-wrap items-center gap-6">
                    <img src={qr} alt={`QR code for ${link}`} className="h-48 w-48 rounded-lg border bg-white p-2" />
                    <div className="grid gap-2">
                        <p className="font-mono text-4xl font-bold tracking-widest">{code}</p>
                        <p className="font-mono text-sm break-all">{link}</p>
                        <div className="flex flex-wrap gap-2">
                            <Button size="sm" variant="outline" onClick={() => navigator.clipboard?.writeText(link)}>
                                Copy link
                            </Button>
                            <Button size="sm" variant="outline" asChild>
                                <a href={`https://wa.me/?text=${encodeURIComponent(text)}`} target="_blank" rel="noreferrer">
                                    Share on WhatsApp
                                </a>
                            </Button>
                            <Button size="sm" asChild>
                                <a href="/partner/poster" target="_blank" rel="noreferrer">
                                    Open the A4 poster
                                </a>
                            </Button>
                        </div>
                    </div>
                </div>
            </Section>
        </Page>
    );
}
