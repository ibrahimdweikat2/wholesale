import { Head } from '@/components/head';
import { Btn, ErrorText } from '@/components/lw/ui';
import { updatePassword } from '@/features/settings/settingsThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';

export default function Security({ passwordRules }: { passwordRules: string }) {
    const form = useThunkForm({ current_password: '', password: '', password_confirmation: '' });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        void form.submit(updatePassword, {
            onSuccess: () => form.reset(),
            onError: () => form.reset('password', 'password_confirmation', 'current_password'),
        });
    };

    return (
        <>
            <Head title="Password" />
            <h1 className="font-display text-[44px] leading-tight tracking-tight md:text-[52px]">Password</h1>
            <p className="mt-2 text-[15px] text-mute">Use a long, random password to keep your account safe.</p>

            <form onSubmit={submit} className="mt-6 flex max-w-xl flex-col gap-5 rounded-[22px] border border-line p-6">
                <label className="label">
                    Current password
                    <input
                        className="field"
                        type="password"
                        name="current_password"
                        autoComplete="current-password"
                        value={form.data.current_password}
                        onChange={(e) => form.setData('current_password', e.target.value)}
                    />
                    <ErrorText message={form.errors.current_password} />
                </label>
                <label className="label">
                    New password
                    <input
                        className="field"
                        type="password"
                        name="password"
                        autoComplete="new-password"
                        passwordrules={passwordRules}
                        value={form.data.password}
                        onChange={(e) => form.setData('password', e.target.value)}
                    />
                    <ErrorText message={form.errors.password} />
                </label>
                <label className="label">
                    Confirm the new password
                    <input
                        className="field"
                        type="password"
                        name="password_confirmation"
                        autoComplete="new-password"
                        passwordrules={passwordRules}
                        value={form.data.password_confirmation}
                        onChange={(e) => form.setData('password_confirmation', e.target.value)}
                    />
                    <ErrorText message={form.errors.password_confirmation} />
                </label>
                <div>
                    <Btn type="submit" disabled={form.processing}>
                        Save password
                    </Btn>
                </div>
            </form>
        </>
    );
}
