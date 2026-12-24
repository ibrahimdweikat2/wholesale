import type { FormEvent } from 'react';
import { useSearchParams } from 'react-router';
import { Head } from '@/components/head';
import { Button, ShowPassword, TextField } from '@/components/lw/kit';
import { confirmPassword } from '@/features/auth/authThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { navigateTo, ownPath } from '@/lib/navigation';

/** Shown when the API answers 423 (password confirmation required); goes back to ?return= afterwards. */
export default function ConfirmPassword() {
    const [params] = useSearchParams();
    const back = ownPath(params.get('return'));
    const form = useThunkForm({ password: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        void form.submit(confirmPassword, {
            onSuccess: () => navigateTo(back ?? '/settings/profile', { replace: true }),
            onError: () => form.reset('password'),
        });
    };

    return (
        <>
            <Head title="Is it still you?" />
            <form onSubmit={submit} className="card stack mt-6 items-stretch gap-6">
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
                <Button type="submit" big full disabled={form.processing}>
                    Continue
                </Button>
            </form>
        </>
    );
}

ConfirmPassword.layout = {
    title: 'Is it still you?',
    description: 'You are about to change something important. Type your password once more.',
};
