import type { FormEvent } from 'react';
import { useState } from 'react';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { Button, Help, HowSteps, TextField } from '@/components/lw/kit';
import { useContact } from '@/components/lw/contact';
import { forgotPassword } from '@/features/auth/authThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import AuthLayout from '@/layouts/auth-layout';

export default function ForgotPassword() {
    const form = useThunkForm({ email: '' });
    const [sentTo, setSentTo] = useState<string | null>(null);
    const [again, setAgain] = useState(false);
    const { words } = useContact();

    const send = (e?: FormEvent) => {
        e?.preventDefault();
        void form.submit(forgotPassword, {
            onSuccess: () => {
                setAgain(sentTo !== null);
                setSentTo(form.data.email);
            },
            onError: () => setSentTo(null),
        });
    };

    if (sentTo) {
        return (
            <AuthLayout
                title="Check your email"
                description={
                    <>
                        If there is an account for <b className="break-words text-ink">{sentTo}</b>, we sent a link to
                        it.
                    </>
                }
            >
                <Head title="Check your email" />
                <div className="card mt-6">
                    <HowSteps
                        steps={[
                            'Open your email.',
                            'Look for a message from AMANA.',
                            'Press the button in it. The link works for 60 minutes.',
                        ]}
                    />
                </div>
                <Help title="The email did not come" open className="mt-6">
                    <p>
                        Wait 2 minutes, then look in your spam folder. Still nothing? Send it again
                        {words && <>, or {words}</>}.
                    </p>
                    <Button kind="secondary" disabled={form.processing} onClick={() => send()}>
                        <span role="status">{again ? 'Sent again' : 'Send it again'}</span>
                    </Button>
                </Help>
                <p className="mt-6">
                    Wrong address?{' '}
                    <button type="button" className="font-bold text-link underline" onClick={() => setSentTo(null)}>
                        Change the email
                    </button>
                </p>
            </AuthLayout>
        );
    }

    return (
        <AuthLayout title="Forgot your password?" description="Type your email. We send you a link to make a new one.">
            <Head title="Forgot your password?" />
            <form onSubmit={send} className="card stack mt-6 items-stretch gap-6">
                <TextField
                    label="Email"
                    hint="The one you sign in with"
                    type="email"
                    name="email"
                    autoComplete="email"
                    required
                    value={form.data.email}
                    error={form.errors.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                />
                <Button type="submit" big full disabled={form.processing}>
                    {form.processing ? 'Sending…' : 'Send me the link'}
                </Button>
            </form>
            <p className="mt-6">
                <Link href="/login" className="font-bold text-link underline">
                    Back to sign in
                </Link>
            </p>
        </AuthLayout>
    );
}
