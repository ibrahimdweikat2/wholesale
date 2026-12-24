import type { FormEvent } from 'react';
import { useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { Button, Note, ShowPassword, TextField } from '@/components/lw/kit';
import { resendVerification } from '@/features/auth/authThunks';
import { updatePassword, updateProfile } from '@/features/settings/settingsThunks';
import { useSession } from '@/hooks/use-session';
import { useThunkForm } from '@/hooks/use-thunk-form';

export default function Profile({ mustVerifyEmail }: { mustVerifyEmail: boolean }) {
    const { auth } = useSession();
    const user = auth.user!;

    return (
        <>
            <Head title="Name and password" />
            <h1>Name and password</h1>
            {mustVerifyEmail && !user.emailVerified && <ConfirmEmail email={user.email} />}
            <div className="flow-2 align-top">
                <AboutYou name={user.name} email={user.email} />
                {/* The API changes a password only after the email address was confirmed. */}
                {(user.emailVerified || !mustVerifyEmail) && <NewPassword email={user.email} />}
            </div>
        </>
    );
}

function ConfirmEmail({ email }: { email: string }) {
    const dispatch = useAppDispatch();
    const [sent, setSent] = useState(false);

    return (
        <Note tone="wait">
            <b>Please confirm your email address.</b>
            <p>
                Open the email we sent to {email} and press the button in it. After that you can order and change your
                password.
            </p>
            <Button
                kind="secondary"
                className="small mt-3"
                disabled={sent}
                onClick={() =>
                    void dispatch(resendVerification())
                        .unwrap()
                        .then(() => setSent(true))
                        .catch(() => undefined)
                }
            >
                <span role="status">{sent ? 'Sent. Look in your email.' : 'Send the email again'}</span>
            </Button>
        </Note>
    );
}

function AboutYou({ name, email }: { name: string; email: string }) {
    const form = useThunkForm({ name, email, current_password: '' });
    const newEmail = form.data.email.trim().toLowerCase() !== email;
    const forget = () => form.setData('current_password', '');

    return (
        <section className="card">
            <h2>About you</h2>
            <form
                className="stack mt-4 items-stretch gap-6"
                onSubmit={(e: FormEvent) => {
                    e.preventDefault();
                    void form.submit(updateProfile, { onSuccess: forget, onError: forget });
                }}
            >
                <TextField
                    label="First and last name"
                    name="name"
                    autoComplete="name"
                    required
                    value={form.data.name}
                    error={form.errors.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
                <TextField
                    label="Email"
                    hint="If you change it, we send a link to the new address"
                    type="email"
                    name="email"
                    autoComplete="username"
                    required
                    value={form.data.email}
                    error={form.errors.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                />
                {newEmail && (
                    <TextField
                        label="Your password"
                        hint="To change the email, we need to know it is you"
                        type="password"
                        name="current_password"
                        autoComplete="current-password"
                        required
                        value={form.data.current_password}
                        error={form.errors.current_password}
                        onChange={(e) => form.setData('current_password', e.target.value)}
                    />
                )}
                <div>
                    <Button type="submit" full="phone" disabled={form.processing}>
                        {form.processing ? 'Saving…' : 'Save'}
                    </Button>
                </div>
            </form>
        </section>
    );
}

function NewPassword({ email }: { email: string }) {
    const { passwordRules } = useSession();
    const form = useThunkForm({ current_password: '', password: '', password_confirmation: '' });
    const text = (key: 'current_password' | 'password' | 'password_confirmation') => ({
        name: key,
        required: true,
        value: form.data[key],
        error: form.errors[key],
        onChange: (e: { target: { value: string } }) => form.setData(key, e.target.value),
    });

    return (
        <section className="card">
            <h2>Password</h2>
            <form
                className="stack mt-4 items-stretch gap-6"
                onSubmit={(e: FormEvent) => {
                    e.preventDefault();
                    void form.submit(updatePassword, { onSuccess: () => form.reset(), onError: () => form.reset() });
                }}
            >
                {/* For password managers: which account this password belongs to. */}
                <input type="hidden" name="username" autoComplete="username" value={email} readOnly />
                <ShowPassword many>
                    {(type) => (
                        <>
                            <TextField
                                label="Password you use now"
                                type={type}
                                autoComplete="current-password"
                                {...text('current_password')}
                            />
                            <TextField
                                label="New password"
                                hint="8 letters or numbers, or more"
                                type={type}
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                                {...text('password')}
                            />
                            <TextField
                                label="New password again"
                                hint="To be sure there is no typing mistake"
                                type={type}
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                                {...text('password_confirmation')}
                            />
                        </>
                    )}
                </ShowPassword>
                <div>
                    <Button type="submit" full="phone" disabled={form.processing}>
                        Change my password
                    </Button>
                </div>
            </form>
        </section>
    );
}
