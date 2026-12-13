import { Form, Head, Link, usePage } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import { Btn, ErrorText } from '@/components/lw/ui';
import { send } from '@/routes/verification';

export default function Profile({ mustVerifyEmail, status }: { mustVerifyEmail: boolean; status?: string }) {
    const { auth } = usePage().props;
    const user = auth.user!;

    return (
        <>
            <Head title="Profile" />
            <h1 className="font-display text-[44px] leading-tight tracking-tight md:text-[52px]">Profile</h1>
            <p className="mt-2 text-[15px] text-mute">Your name and the email you sign in with.</p>

            <Form {...ProfileController.update.form()} options={{ preserveScroll: true }} className="mt-6 flex max-w-xl flex-col gap-5 rounded-[22px] border border-line p-6">
                {({ processing, errors }) => (
                    <>
                        <label className="label">
                            Name
                            <input className="field" name="name" defaultValue={user.name} required autoComplete="name" />
                            <ErrorText message={errors.name} />
                        </label>
                        <label className="label">
                            Email address
                            <input className="field" type="email" name="email" defaultValue={user.email} required autoComplete="username" />
                            <ErrorText message={errors.email} />
                        </label>

                        {mustVerifyEmail && !user.emailVerified && (
                            <p className="text-sm text-mute">
                                Your email address is not verified.{' '}
                                <Link href={send()} as="button" className="font-semibold text-ink underline">
                                    Send the verification email again.
                                </Link>
                                {status === 'verification-link-sent' && <span className="mt-2 block font-medium text-[#1E7A52]">A new verification link was sent.</span>}
                            </p>
                        )}

                        <div>
                            <Btn type="submit" disabled={processing}>
                                Save
                            </Btn>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}
