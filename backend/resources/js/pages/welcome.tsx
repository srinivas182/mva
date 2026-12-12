import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

/**
 * Placeholder landing page for the portals (HQ, partners, faculty, counsellors, contributors).
 * The public marketing site is planned separately for fast loading and search visibility.
 */
export default function Welcome() {
    const { auth } = usePage<SharedData>().props;

    return (
        <>
            <Head title="Mayura Virtual Academy" />
            <div className="flex min-h-screen flex-col items-center justify-center bg-[#F3F6F7] p-6 text-[#0F1B2D]">
                <main className="w-full max-w-xl rounded-2xl bg-white p-10 shadow-sm">
                    <p className="text-sm font-semibold tracking-wide text-[#0E6B73]">MAYURA VIRTUAL ACADEMY</p>
                    <h1 className="mt-3 text-3xl font-bold">Portals for HQ, partners, faculty and counsellors</h1>
                    <p className="mt-4 text-base text-[#5E6E78]">
                        Mastery-level preparation for NEET UG, JEE Main and JEE Advanced, built for every student.
                    </p>
                    <div className="mt-8">
                        {auth.user ? (
                            <Link
                                href={route('dashboard')}
                                className="inline-block rounded-xl bg-[#0E6B73] px-6 py-3 text-sm font-semibold text-white"
                            >
                                Go to dashboard
                            </Link>
                        ) : (
                            <Link href={route('login')} className="inline-block rounded-xl bg-[#0E6B73] px-6 py-3 text-sm font-semibold text-white">
                                Log in
                            </Link>
                        )}
                    </div>
                </main>
            </div>
        </>
    );
}
