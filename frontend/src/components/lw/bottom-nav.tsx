import type { LucideIcon } from 'lucide-react';
import {
    BadgePercent,
    CircleHelp,
    CircleUserRound,
    House,
    LayoutGrid,
    LogIn,
    ShieldCheck,
    ShoppingCart,
    UserPlus,
} from 'lucide-react';
import { useLocation } from 'react-router';
import { Link } from '@/components/link';
import { Skeleton } from '@/components/ui/skeleton';
import { useSession, useSessionKnown } from '@/hooks/use-session';

type Tab = { href: string; label: string; icon: LucideIcon; on: boolean; badge?: number };

/**
 * The menu of phones and tablets, at the bottom of the screen (ADR-030). From 901 px up the header has the full menu.
 * Its height is `--lw-bottom-nav` (index.css): toasts and the order bar stay above it.
 */
export function BottomNav() {
    const { auth, can, cartCount } = useSession();
    const known = useSessionKnown();
    const path = useLocation().pathname;
    const at = (...starts: string[]) => starts.some((s) => path.startsWith(s));

    const tabs: Tab[] = [
        { href: '/', label: 'Home', icon: House, on: path === '/' },
        {
            href: '/catalog',
            label: 'Products',
            icon: LayoutGrid,
            on: at('/catalog', '/products', '/brands', '/quick-order'),
        },
        { href: '/sales', label: 'Sales', icon: BadgePercent, on: at('/sales') },
    ];
    const account = { href: '/account', label: 'Account', icon: CircleUserRound, on: at('/account', '/settings') };

    if (known && !auth.user) {
        tabs.push(
            { href: '/apply', label: 'Join', icon: UserPlus, on: false },
            { href: '/login', label: 'Sign in', icon: LogIn, on: false },
        );
    } else if (can.staff) {
        tabs.push(
            { href: can.packingOnly ? '/admin/orders' : '/admin', label: 'Office', icon: ShieldCheck, on: false },
            { ...account, href: '/settings/profile' },
        );
    } else if (auth.user) {
        tabs.push(
            can.order
                ? { href: '/cart', label: 'Cart', icon: ShoppingCart, on: at('/cart', '/orders'), badge: cartCount }
                : { href: '/help', label: 'Help', icon: CircleHelp, on: at('/help') },
            account,
        );
    }

    return (
        <nav className="bottom-nav" aria-label="Main menu" data-bottom-nav>
            {tabs.map((t) => (
                <Link key={t.label} href={t.href} aria-current={t.on ? 'page' : undefined}>
                    <t.icon size={25} aria-hidden />
                    {t.label}
                    {!!t.badge && (
                        <span className="badge">
                            {t.badge}
                            <span className="sr-only"> products</span>
                        </span>
                    )}
                </Link>
            ))}
            {/* Until we know who is here, two placeholders keep the place of the last buttons. */}
            {tabs.length === 3 &&
                [0, 1].map((i) => (
                    <span key={i} className="flex flex-col items-center justify-center gap-1.5" aria-hidden>
                        <Skeleton className="size-6 rounded-full" />
                        <Skeleton className="h-3 w-12 rounded-full" />
                    </span>
                ))}
        </nav>
    );
}
