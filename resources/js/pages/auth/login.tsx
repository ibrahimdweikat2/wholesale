import { Form, Head, Link, usePage } from '@inertiajs/react';
import type { CSSProperties } from 'react';
import { Btn, ErrorText, Wordmark } from '@/components/lw/ui';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

/** SignIn artboard: photo on the left, form on the right. */
export default function Login({ status, canResetPassword }: { status?: string; canResetPassword: boolean }) {
    const { theme } = usePage().props;

    return (
        <div className="flex min-h-screen flex-wrap bg-canvas text-ink" style={(theme?.vars ?? {}) as CSSProperties}>
            <Head title="Sign in" />
            <div className="relative min-h-[320px] min-w-0 flex-[1_1_520px] bg-surface">
                <img src="/storage/products/design/b321.jpg" alt="Packs of 9 mm hair beads in fifteen colors" className="absolute inset-0 size-full object-cover" />
                <div className="absolute right-8 bottom-8 left-8 max-w-[420px] rounded-[22px] bg-canvas px-6 py-5">
                    <div className="font-display text-[30px] leading-tight">Restock your shelves in minutes.</div>
                    <div className="mt-2 text-[15px] text-mute">Reorder past orders, mix cartons and track deliveries from one account.</div>
                </div>
            </div>
            <div className="flex min-w-0 flex-[1_1_520px] flex-col justify-center px-6 py-14 md:px-8">
                <div className="mx-auto w-full max-w-[420px]">
                    <Link href="/" className="mb-10 inline-block">
                        <Wordmark size={30} />
                    </Link>
                    <h1 className="font-display text-[52px] leading-none tracking-tight">Sign in</h1>
                    <p className="mt-2.5 mb-7 text-base text-mute">For approved wholesale accounts.</p>

                    {status && <div className="mb-4 rounded-xl bg-mint px-4 py-3 text-sm font-medium">{status}</div>}

                    <Form {...store.form()} resetOnSuccess={['password']} className="flex flex-col gap-4">
                        {({ processing, errors }) => (
                            <>
                                <label className="label text-sm font-medium">
                                    Email
                                    <input className="field h-12" type="email" name="email" required autoFocus autoComplete="email" placeholder="you@yourstore.example" />
                                    <ErrorText message={errors.email} />
                                </label>
                                <label className="label text-sm font-medium">
                                    Password
                                    <input className="field h-12" type="password" name="password" required autoComplete="current-password" placeholder="Your password" />
                                    <ErrorText message={errors.password} />
                                </label>
                                <div className="flex items-center justify-between text-sm">
                                    <label className="flex items-center gap-2">
                                        <input type="checkbox" name="remember" defaultChecked className="size-[18px]" />
                                        Keep me signed in
                                    </label>
                                    {canResetPassword && (
                                        <Link href={request()} className="font-medium hover:underline">
                                            Forgot password?
                                        </Link>
                                    )}
                                </div>
                                <Btn type="submit" size="lg" className="mt-1.5 w-full" disabled={processing}>
                                    Sign in
                                </Btn>
                            </>
                        )}
                    </Form>

                    <div className="mt-7 border-t border-line pt-6 text-[15px] text-mute">
                        New to Lumière?{' '}
                        <Link href="/apply" className="font-semibold text-ink">
                            Apply for a wholesale account
                        </Link>
                    </div>
                    <div className="mt-6 rounded-2xl bg-surface p-4 text-[13px] leading-relaxed text-mute">
                        <b className="text-ink">Demo accounts</b> (password <code>password</code>): buyer@lumiere.test · rose@lumiere.test (pending) · owner@lumiere.test (super admin) · admin@lumiere.test ·
                        warehouse@lumiere.test (packing)
                    </div>
                </div>
            </div>
        </div>
    );
}
