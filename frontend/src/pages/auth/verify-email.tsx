import { useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { useContact } from '@/components/lw/contact';
import { Button, ButtonLink, Help, HowSteps } from '@/components/lw/kit';
import { logout, resendVerification } from '@/features/auth/authThunks';
import { useSession } from '@/hooks/use-session';
import AuthLayout from '@/layouts/auth-layout';

/**
 * Ordering needs a verified email address, also after the store is approved.
 * The page notices a verification made in another tab (the session reloads
 * when the tab gets the focus back).
 */
export default function VerifyEmail() {
    const dispatch = useAppDispatch();
    const { auth } = useSession();
    const { words } = useContact();
    const [processing, setProcessing] = useState(false);
    const [sent, setSent] = useState(false);
    const user = auth.user;

    if (user?.emailVerified) {
        const approved = user.company?.status === 'approved';

        return (
            <AuthLayout title="Your email is confirmed" description={`Thank you. ${user.email} works.`}>
                <Head title="Email confirmed" />
                <ButtonLink href={approved ? '/catalog' : '/account'} big full="phone" className="mt-6">
                    {approved ? 'Look at the products' : 'See my account'}
                </ButtonLink>
            </AuthLayout>
        );
    }

    return (
        <AuthLayout
            title="Check your email"
            description={
                user && (
                    <>
                        We sent a link to <b className="break-words text-ink">{user.email}</b>. You can order after you
                        confirmed this address.
                    </>
                )
            }
        >
            <Head title="Check your email" />
            <div className="card mt-6">
                <HowSteps
                    steps={[
                        'Open your email on this device.',
                        'Look for a message from AMANA.',
                        'Press the button in it. Then you are done.',
                    ]}
                />
            </div>
            <Help title="The email did not come" open className="mt-6">
                <p>
                    Wait 2 minutes, then look in your spam folder. Still nothing? Send it again
                    {words && <>, or {words}</>}.
                </p>
                <Button
                    kind="secondary"
                    disabled={processing}
                    onClick={() => {
                        setProcessing(true);
                        void dispatch(resendVerification())
                            .unwrap()
                            .then(() => setSent(true))
                            .catch(() => undefined)
                            .finally(() => setProcessing(false));
                    }}
                >
                    <span role="status">{sent ? 'Sent again' : 'Send it again'}</span>
                </Button>
            </Help>
            <p className="mt-6">
                Is this address wrong?{' '}
                <ButtonLink href="/settings/profile" kind="quiet">
                    Change the email
                </ButtonLink>
                <Button kind="quiet" onClick={() => void dispatch(logout())}>
                    Sign out
                </Button>
            </p>
        </AuthLayout>
    );
}
