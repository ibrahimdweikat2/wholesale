import type { FormEvent } from 'react';
import { useLocation } from 'react-router';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { Button, ButtonLink, CheckRow, Note, ShowPassword, TextField } from '@/components/lw/kit';
import { login } from '@/features/auth/authThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';

export default function Login() {
    // "Your password has been reset." after the reset screen.
    const status = (useLocation().state as { status?: string } | null)?.status;
    const form = useThunkForm({ email: '', password: '', remember: false });

    // Signs in with the session cookie, loads the session, then opens the screen the API names.
    const submit = (e: FormEvent) => {
        e.preventDefault();
        void form.submit(login, { onError: () => form.reset('password') });
    };

    return (
        <>
            <Head title="Sign in" />
            {status && (
                <Note tone="ok" className="mt-6" role="status">
                    {status}
                </Note>
            )}
            {/* After 5 wrong passwords (backend App\Services\SignInLock). */}
            {form.errors.locked && (
                <Note tone="bad" className="mt-6" role="alert">
                    <b>{form.errors.locked}</b>
                    <p>
                        You do not want to wait?{' '}
                        <Link href="/forgot-password" className="font-bold text-link underline">
                            Make a new password
                        </Link>
                        . That opens your account right away.
                    </p>
                </Note>
            )}
            <form onSubmit={submit} className="card stack mt-6 items-stretch gap-6">
                <TextField
                    label="Email"
                    type="email"
                    name="email"
                    autoComplete="email"
                    required
                    value={form.data.email}
                    error={form.errors.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                />
                <div className="stack gap-2">
                    <ShowPassword>
                        {(type) => (
                            <TextField
                                label="Password"
                                type={type}
                                name="password"
                                autoComplete="current-password"
                                required
                                value={form.data.password}
                                error={form.errors.password}
                                onChange={(e) => form.setData('password', e.target.value)}
                            />
                        )}
                    </ShowPassword>
                    <CheckRow
                        name="remember"
                        checked={form.data.remember}
                        onChange={(e) => form.setData('remember', e.target.checked)}
                        hint="Stores stay signed in for 30 days. Not for a computer that other people use."
                    >
                        Keep me signed in on this device
                    </CheckRow>
                </div>
                <Button type="submit" big full disabled={form.processing}>
                    {form.processing ? 'Signing in…' : 'Sign in'}
                </Button>
                <p>
                    <Link href="/forgot-password" className="font-bold text-link underline">
                        I forgot my password
                    </Link>
                </p>
            </form>
            <div className="card tinted mt-6">
                <h2 className="text-[1.3125rem]">New here?</h2>
                <p className="mt-2">AMANA sells to stores and salons only. Opening an account is free.</p>
                <ButtonLink href="/apply" kind="secondary" full className="mt-4">
                    Open an account
                </ButtonLink>
            </div>
        </>
    );
}

Login.layout = { title: 'Sign in', description: 'See your prices and orders.' };
