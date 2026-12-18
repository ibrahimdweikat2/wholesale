import { useSearchParams } from 'react-router';
import { Head } from '@/components/head';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { confirmPassword } from '@/features/auth/authThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { navigateTo, ownPath } from '@/lib/navigation';

/** Shown when the API answers 423 (password confirmation required); goes back to ?return= afterwards. */
export default function ConfirmPassword() {
    const [params] = useSearchParams();
    const back = ownPath(params.get('return'));
    const form = useThunkForm({ password: '' });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        void form.submit(confirmPassword, {
            onSuccess: () => navigateTo(back ?? '/settings/profile', { replace: true }),
            onError: () => form.reset('password'),
        });
    };

    return (
        <>
            <Head title="Confirm password" />

            <form onSubmit={submit}>
                <div className="space-y-6">
                    <div className="grid gap-2">
                        <Label htmlFor="password">Password</Label>
                        <PasswordInput
                            id="password"
                            name="password"
                            placeholder="Password"
                            autoComplete="current-password"
                            autoFocus
                            value={form.data.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                        />

                        <InputError message={form.errors.password} />
                    </div>

                    <div className="flex items-center">
                        <Button className="w-full" disabled={form.processing} data-test="confirm-password-button">
                            {form.processing && <Spinner />}
                            Confirm password
                        </Button>
                    </div>
                </div>
            </form>
        </>
    );
}

ConfirmPassword.layout = {
    title: 'Confirm password',
    description: 'This is a secure area of the application. Please confirm your password before continuing.',
};
