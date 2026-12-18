import { useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout, resendVerification } from '@/features/auth/authThunks';
import { useSession } from '@/hooks/use-session';

/**
 * Ordering needs a verified email address, also after the store is approved.
 * The page notices a verification made in another tab (the session reloads
 * when the tab gets the focus back).
 */
export default function VerifyEmail() {
    const dispatch = useAppDispatch();
    const { auth } = useSession();
    const [processing, setProcessing] = useState(false);
    const [sent, setSent] = useState(false);
    const user = auth.user;

    const resend = (e: React.FormEvent) => {
        e.preventDefault();
        setProcessing(true);
        void dispatch(resendVerification())
            .unwrap()
            .then(() => setSent(true))
            .catch(() => undefined)
            .finally(() => setProcessing(false));
    };

    if (user?.emailVerified) {
        return (
            <>
                <Head title="Email verified" />
                <p className="mb-6 text-center text-sm font-medium text-green-600">{user.email} is verified.</p>
                <Link
                    href={user.company?.status === 'approved' ? '/catalog' : '/account'}
                    className="btn flex h-11 items-center justify-center rounded-full bg-ink text-sm font-semibold text-canvas"
                >
                    {user.company?.status === 'approved' ? 'Start ordering' : 'See my account'}
                </Link>
            </>
        );
    }

    return (
        <>
            <Head title="Email verification" />

            {user && (
                <p className="mb-6 text-center text-sm text-mute">
                    We sent the link to <b className="text-ink">{user.email}</b>. Open it in this browser, while you are
                    signed in.
                </p>
            )}

            {sent && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    A new verification link has been sent to {user?.email}.
                </div>
            )}

            <form onSubmit={resend} className="space-y-6 text-center">
                <Button disabled={processing} variant="secondary">
                    {processing && <Spinner />}
                    Resend verification email
                </Button>

                <button
                    type="button"
                    onClick={() => void dispatch(logout())}
                    className="mx-auto block text-sm text-foreground underline decoration-neutral-300 underline-offset-4"
                >
                    Log out
                </button>
            </form>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Email verification',
    description: 'Verify your email address to order. Click the link we emailed to you.',
};
