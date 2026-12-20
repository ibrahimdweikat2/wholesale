import { useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { Btn, ErrorText } from '@/components/lw/ui';
import { PushSettings } from '@/components/push-settings';
import { resendVerification } from '@/features/auth/authThunks';
import { updateProfile } from '@/features/settings/settingsThunks';
import { useSession } from '@/hooks/use-session';
import { useThunkForm } from '@/hooks/use-thunk-form';

export default function Profile({ mustVerifyEmail }: { mustVerifyEmail: boolean }) {
    const { auth } = useSession();
    const user = auth.user!;
    const dispatch = useAppDispatch();
    const form = useThunkForm({ name: user.name, email: user.email, current_password: '' });
    const newEmail = form.data.email.trim().toLowerCase() !== user.email;
    const [sent, setSent] = useState(false);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        void form.submit(updateProfile, {
            onSuccess: () => form.setData('current_password', ''),
            onError: () => form.setData('current_password', ''),
        });
    };

    const resend = () => {
        void dispatch(resendVerification())
            .unwrap()
            .then(() => setSent(true))
            .catch(() => undefined);
    };

    return (
        <>
            <Head title="Profile" />
            <h1 className="font-display text-[44px] leading-tight tracking-tight md:text-[52px]">Profile</h1>
            <p className="mt-2 text-[15px] text-mute">Your name and the email you sign in with.</p>

            <form onSubmit={submit} className="mt-6 flex max-w-xl flex-col gap-5 rounded-[22px] border border-line p-6">
                <label className="label">
                    Name
                    <input
                        className="field"
                        name="name"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        required
                        autoComplete="name"
                    />
                    <ErrorText message={form.errors.name} />
                </label>
                <label className="label">
                    Email address
                    <input
                        className="field"
                        type="email"
                        name="email"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                        required
                        autoComplete="username"
                    />
                    <ErrorText message={form.errors.email} />
                </label>
                {newEmail && (
                    <label className="label">
                        Your password, to change the email address
                        <input
                            className="field"
                            type="password"
                            name="current_password"
                            value={form.data.current_password}
                            onChange={(e) => form.setData('current_password', e.target.value)}
                            required
                            autoComplete="current-password"
                        />
                        <ErrorText message={form.errors.current_password} />
                    </label>
                )}

                {mustVerifyEmail && !user.emailVerified && (
                    <p className="text-sm text-mute">
                        Your email address is not verified.{' '}
                        <button type="button" onClick={resend} className="font-semibold text-ink underline">
                            Send the verification email again.
                        </button>
                        {sent && (
                            <span className="mt-2 block font-medium text-[#1E7A52]">
                                A new verification link was sent.
                            </span>
                        )}
                    </p>
                )}

                <div>
                    <Btn type="submit" disabled={form.processing}>
                        Save
                    </Btn>
                </div>
            </form>

            <PushSettings className="mt-6 max-w-xl rounded-[22px] border border-line p-6" />
        </>
    );
}
