import { useSession } from '@/hooks/use-session';

/**
 * Why this visitor cannot order yet, and where to go about it, or null when they
 * can. Same rules as the API (User::canOrder): a buyer of an approved store with
 * a verified email address. `short` fits the narrow buttons on product cards.
 */
export function useOrderLock(): { href: string; label: string; short: string } | null {
    const { auth, can } = useSession();
    const user = auth.user;

    if (can.order) {
        return null;
    }
    if (!user) {
        return { href: '/login', label: 'Sign in to order', short: 'Sign in to order' };
    }
    if (can.staff) {
        return { href: '/admin', label: 'Ordering is for store accounts', short: 'Store accounts only' };
    }
    if (user.company?.status === 'approved' && !user.emailVerified) {
        return { href: '/verify-email', label: 'Verify your email to order', short: 'Verify your email' };
    }
    if (user.company?.status === 'on_hold') {
        return { href: '/account', label: 'Ordering paused · account on hold', short: 'Account on hold' };
    }

    return { href: '/account', label: 'Ordering opens after approval', short: 'Opens after approval' };
}
