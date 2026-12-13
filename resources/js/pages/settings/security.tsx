import { Form, Head } from '@inertiajs/react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import { Btn, ErrorText } from '@/components/lw/ui';

export default function Security({ passwordRules }: { passwordRules: string }) {
    return (
        <>
            <Head title="Password" />
            <h1 className="font-display text-[44px] leading-tight tracking-tight md:text-[52px]">Password</h1>
            <p className="mt-2 text-[15px] text-mute">Use a long, random password to keep your account safe.</p>

            <Form
                {...SecurityController.update.form()}
                options={{ preserveScroll: true }}
                resetOnError={['password', 'password_confirmation', 'current_password']}
                resetOnSuccess
                className="mt-6 flex max-w-xl flex-col gap-5 rounded-[22px] border border-line p-6"
            >
                {({ errors, processing }) => (
                    <>
                        <label className="label">
                            Current password
                            <input className="field" type="password" name="current_password" autoComplete="current-password" />
                            <ErrorText message={errors.current_password} />
                        </label>
                        <label className="label">
                            New password
                            <input className="field" type="password" name="password" autoComplete="new-password" passwordrules={passwordRules} />
                            <ErrorText message={errors.password} />
                        </label>
                        <label className="label">
                            Confirm the new password
                            <input className="field" type="password" name="password_confirmation" autoComplete="new-password" passwordrules={passwordRules} />
                            <ErrorText message={errors.password_confirmation} />
                        </label>
                        <div>
                            <Btn type="submit" disabled={processing}>
                                Save password
                            </Btn>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}
