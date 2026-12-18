import { useParams, useSearchParams } from 'react-router';
import { Head } from '@/components/head';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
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

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        void form.submit(resetPassword, {
            transform: (data) => ({ ...data, token, email }),
            onSuccess: (result) => navigateTo('/login', { replace: true, state: { status: result.message } }),
            onError: () => form.reset('password', 'password_confirmation'),
        });
    };

    return (
        <>
            <Head title="Reset password" />

            <form onSubmit={submit}>
                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="email">Email</Label>
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            autoComplete="email"
                            value={email}
                            className="mt-1 block w-full"
                            readOnly
                        />
                        <InputError message={form.errors.email} className="mt-2" />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password">Password</Label>
                        <PasswordInput
                            id="password"
                            name="password"
                            autoComplete="new-password"
                            className="mt-1 block w-full"
                            autoFocus
                            placeholder="Password"
                            passwordrules={passwordRules}
                            value={form.data.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                        />
                        <InputError message={form.errors.password} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password_confirmation">Confirm password</Label>
                        <PasswordInput
                            id="password_confirmation"
                            name="password_confirmation"
                            autoComplete="new-password"
                            className="mt-1 block w-full"
                            placeholder="Confirm password"
                            passwordrules={passwordRules}
                            value={form.data.password_confirmation}
                            onChange={(e) => form.setData('password_confirmation', e.target.value)}
                        />
                        <InputError message={form.errors.password_confirmation} className="mt-2" />
                    </div>

                    <Button
                        type="submit"
                        className="mt-4 w-full"
                        disabled={form.processing}
                        data-test="reset-password-button"
                    >
                        {form.processing && <Spinner />}
                        Reset password
                    </Button>
                </div>
            </form>
        </>
    );
}

ResetPassword.layout = {
    title: 'Reset password',
    description: 'Please enter your new password below',
};
