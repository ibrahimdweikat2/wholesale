import { useState } from 'react';
import { useSearchParams } from 'react-router';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { useContact } from '@/components/lw/contact';
import { Button, ButtonLink, Help, HowSteps } from '@/components/lw/kit';
import { AuthCardSkeleton } from '@/components/skeletons';
import { logout, resendVerification } from '@/features/auth/authThunks';
import { useSession } from '@/hooks/use-session';
import AuthLayout from '@/layouts/auth-layout';

/**
 * Ordering needs a verified email address, also after the store is approved.
 * The page notices a verification made in another tab (the session reloads
 * when the tab gets the focus back).
 *
 * A link that does not work ends here too (backend bootstrap/app.php): ?link=old, other (of another account) or wait
 * (too many tries).
 */
export default function VerifyEmail() {
    const dispatch = useAppDispatch();
    const { auth } = useSession();
    const { words } = useContact();
    const [processing, setProcessing] = useState(false);
    const [sent, setSent] = useState(false);
    const [params, setParams] = useSearchParams();
    const link = params.get('link');
    const user = auth.user;

    const send = () => {
        setProcessing(true);
        void dispatch(resendVerification())
            .unwrap()
            .then(() => {
                setSent(true);
                setParams({}, { replace: true });
            })
            .catch(() => undefined)
            .finally(() => setProcessing(false));
    };

    // Which of the pages below is right depends on the account, so wait for it.
    if (link && !user) {
        return (
            <AuthLayout>
                <Head title="Check your email" />
                <AuthCardSkeleton fields={1} />
            </AuthLayout>
        );
    }

    if (link === 'other' && user) {
        return (
            <AuthLayout
                title="This link is for another account"
                description={
                    <>
                        You are signed in as <b className="break-words text-ink">{user.email}</b>. Sign out, press the
                        button in the email again, and sign in with the address that got the email.
                    </>
                }
            >
                <Head title="This link is for another account" />
                <div className="row mt-6 gap-3">
                    <Button big full="phone" onClick={() => void dispatch(logout())}>
                        Sign out
                    </Button>
                    <ButtonLink href="/" kind="secondary" big full="phone">
                        Stay signed in
                    </ButtonLink>
                </div>
            </AuthLayout>
        );
    }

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

    if ((link === 'old' || link === 'wait') && user) {
        const old = link === 'old';
        const title = old ? 'This link does not work any more' : 'Please wait a little';

        return (
            <AuthLayout
                title={title}
                description={
                    <>
                        {old
                            ? 'The link in our email works for one hour. We can send a new one to '
                            : 'There were too many tries in a short time. Wait one hour, then we can send a new link to '}
                        <b className="break-words text-ink">{user.email}</b>.
                    </>
                }
            >
                <Head title={title} />
                <Button big full="phone" className="mt-6" disabled={processing} onClick={send}>
                    {processing ? 'Sending…' : 'Send me a new link'}
                </Button>
                {words && <p className="mt-6">Does it still not work? You can {words}.</p>}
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
                <Button kind="secondary" disabled={processing} onClick={send}>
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
