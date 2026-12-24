import type { FormEvent } from 'react';
import { useParams, useSearchParams } from 'react-router';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { Button, Note, ShowPassword, TextField } from '@/components/lw/kit';
import { resetPassword } from '@/features/auth/authThunks';
import { useSession } from '@/hooks/use-session';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { navigateTo } from '@/lib/navigation';

/** Opened from the reset email: /reset-password/{token}?email=… (backend FortifyServiceProvider). */
export default function ResetPassword() {
    const { token = '' } = useParams();
    const [params] = useSearchParams();
    const email = params.get('email') ?? '';
    const { passwordRules } = useSession();
    const form = useThunkForm({ password: '', password_confirmation: '' });
    const text = (key: 'password' | 'password_confirmation') => ({
        name: key,
        required: true,
        autoComplete: 'new-password',
        passwordrules: passwordRules,
        value: form.data[key],
        error: form.errors[key],
        onChange: (e: { target: { value: string } }) => form.setData(key, e.target.value),
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        void form.submit(resetPassword, {
            transform: (data) => ({ ...data, token, email }),
            onSuccess: (result) => navigateTo('/login', { replace: true, state: { status: result.message } }),
            onError: () => form.reset('password', 'password_confirmation'),
        });
    };

    return (
        <>
            <Head title="Make a new password" />
            {/* The link is too old, was used, or belongs to another address. */}
            {form.errors.email && (
                <Note tone="bad" className="mt-6" role="alert">
                    <b>{form.errors.email}</b>
                    <p>
                        <Link href="/forgot-password" className="font-bold text-link underline">
                            Send me a new link
                        </Link>
                    </p>
                </Note>
            )}
            <form onSubmit={submit} className="card stack mt-6 items-stretch gap-6">
                {email && (
                    <p>
                        For the account <b className="break-words">{email}</b>.
                    </p>
                )}
                <input type="hidden" name="username" autoComplete="username" value={email} readOnly />
                <ShowPassword many>
                    {(type) => (
                        <>
                            <TextField
                                label="New password"
                                hint="8 letters or numbers, or more"
                                type={type}
                                {...text('password')}
                            />
                            <TextField label="Type it again" type={type} {...text('password_confirmation')} />
                        </>
                    )}
                </ShowPassword>
                <Button type="submit" big full disabled={form.processing}>
                    Save my new password
                </Button>
            </form>
        </>
    );
}

ResetPassword.layout = { title: 'Make a new password', description: 'After this you sign in with it.' };
