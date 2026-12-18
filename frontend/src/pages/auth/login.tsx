import type { CSSProperties } from 'react';
import { useLocation } from 'react-router';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { Logo } from '@/components/lw/logo';
import { Btn, ErrorText } from '@/components/lw/ui';
import { login } from '@/features/auth/authThunks';
import { useSession } from '@/hooks/use-session';
import { useThunkForm } from '@/hooks/use-thunk-form';

/** SignIn artboard, with the logo on the left instead of the photo (owner's choice), form on the right. */
export default function Login() {
    const { theme } = useSession();
    // "Your password has been reset." after the reset screen.
    const status = (useLocation().state as { status?: string } | null)?.status;
    const form = useThunkForm({ email: '', password: '', remember: true });

    // Signs in with the session cookie, loads the session, then opens the screen the API names.
    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        void form.submit(login, { onError: () => form.reset('password') });
    };

    return (
        <div className="flex min-h-screen flex-wrap bg-canvas text-ink" style={(theme?.vars ?? {}) as CSSProperties}>
            <Head title="Sign in" />
            {/* Black, as in the logo's artwork. 1040px = two columns. */}
            <div className="flex min-w-0 flex-[1_1_520px] flex-col items-center gap-7 bg-black px-6 py-10 text-center min-[1040px]:p-12">
                <div className="flex flex-1 items-center justify-center">
                    <Logo onDark sizes="(min-width: 1040px) 460px, 260px" className="h-auto w-[260px] min-[1040px]:w-[460px]" />
                </div>
                <div className="max-w-[420px] text-white">
                    <div className="font-display text-[26px] leading-tight min-[1040px]:text-[30px]">Restock your shelves in minutes.</div>
                    <div className="mt-2 text-[15px] text-white/70">Reorder past orders and track deliveries from one account.</div>
                </div>
            </div>
            <div className="flex min-w-0 flex-[1_1_520px] flex-col justify-center px-6 py-14 md:px-8">
                <div className="mx-auto w-full max-w-[420px]">
                    <Link href="/" className="mb-10 inline-block">
                        <Logo className="h-[60px]" sizes="190px" />
                    </Link>
                    <h1 className="font-display text-[52px] leading-none tracking-tight">Sign in</h1>
                    <p className="mt-2.5 mb-7 text-base text-mute">For approved wholesale accounts.</p>

                    {status && <div className="mb-4 rounded-xl bg-mint px-4 py-3 text-sm font-medium">{status}</div>}

                    <form onSubmit={submit} className="flex flex-col gap-4">
                                <label className="label text-sm font-medium">
                                    Email
                                    <input className="field h-12" type="email" name="email" required autoFocus autoComplete="email" placeholder="you@yourstore.example" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                                    <ErrorText message={form.errors.email} />
                                </label>
                                <label className="label text-sm font-medium">
                                    Password
                                    <input className="field h-12" type="password" name="password" required autoComplete="current-password" placeholder="Your password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                                    <ErrorText message={form.errors.password} />
                                </label>
                                <div className="flex items-center justify-between text-sm">
                                    <label className="flex items-center gap-2">
                                        <input type="checkbox" name="remember" checked={form.data.remember} onChange={(e) => form.setData('remember', e.target.checked)} className="size-[18px]" />
                                        Keep me signed in
                                    </label>
                                    <Link href="/forgot-password" className="font-medium hover:underline">
                                        Forgot password?
                                    </Link>
                                </div>
                                <Btn type="submit" size="lg" className="mt-1.5 w-full" disabled={form.processing}>
                                    Sign in
                                </Btn>
                    </form>

                    <div className="mt-7 border-t border-line pt-6 text-[15px] text-mute">
                        New to AMANA?{' '}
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
