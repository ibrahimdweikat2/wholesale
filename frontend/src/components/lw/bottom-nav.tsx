import type { LucideIcon } from 'lucide-react';
import {
    BadgePercent,
    CircleUserRound,
    House,
    LayoutGrid,
    LogIn,
    ShieldCheck,
    ShoppingBag,
    UserPlus,
} from 'lucide-react';
import { useLocation } from 'react-router';
import { Link } from '@/components/link';
import { Skeleton } from '@/components/ui/skeleton';
import { useSession, useSessionKnown } from '@/hooks/use-session';
import { cn } from '@/lib/utils';

type Tab = { href: string; label: string; icon: LucideIcon; on: boolean; badge?: number; aria?: string };

/**
 * The phone and tablet navigation, pinned to the bottom of the storefront (ADR-030). From `lg` (1024 px) up the header
 * holds these links. Its height is `--lw-bottom-nav` (index.css): the store layout keeps that much room under the footer, and toasts sit above it.
 */
export function BottomNav() {
    const { auth, can, cartCount } = useSession();
    const known = useSessionKnown();
    const path = useLocation().pathname;
    const user = auth.user;

    const tabs: Tab[] = [
        { href: '/', label: 'Home', icon: House, on: path === '/' },
        {
            href: '/catalog',
            label: 'Catalog',
            icon: LayoutGrid,
            on: path.startsWith('/catalog') || path.startsWith('/products'),
        },
        { href: '/sales', label: 'Sales', icon: BadgePercent, on: path.startsWith('/sales') },
    ];

    if (known && !user) {
        tabs.push(
            { href: '/apply', label: 'Apply', icon: UserPlus, on: false },
            { href: '/login', label: 'Sign in', icon: LogIn, on: false },
        );
    } else if (user && can.staff) {
        tabs.push(
            { href: can.admin ? '/admin' : '/admin/orders', label: 'Admin', icon: ShieldCheck, on: false },
            { href: '/settings/profile', label: 'Account', icon: CircleUserRound, on: path.startsWith('/settings') },
        );
    } else if (user) {
        tabs.push(
            {
                href: can.order ? '/cart' : '/account',
                label: 'Order',
                icon: ShoppingBag,
                on: can.order && path.startsWith('/cart'),
                badge: cartCount,
                aria: `Your order, ${cartCount} lines`,
            },
            {
                href: '/account',
                label: 'Account',
                icon: CircleUserRound,
                on: path.startsWith('/account') || path.startsWith('/settings'),
            },
        );
    }

    return (
        <nav
            data-bottom-nav
            aria-label="Main"
            className="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-canvas pb-[max(0.375rem,env(safe-area-inset-bottom))] shadow-[0_-8px_24px_rgb(0_0_0/0.06)] lg:hidden"
        >
            <div className="mx-auto grid max-w-[560px] grid-cols-5 px-1.5 pt-1.5">
                {tabs.map((t) => (
                    <Link
                        key={t.label}
                        href={t.href}
                        aria-current={t.on ? 'page' : undefined}
                        aria-label={t.aria}
                        className={cn(
                            'flex h-12 flex-col items-center justify-center gap-[3px] rounded-xl text-[11px] font-medium text-mute',
                            t.on && 'font-semibold text-ink',
                        )}
                    >
                        <span
                            className={cn(
                                'relative flex h-[30px] w-[54px] items-center justify-center rounded-full transition-colors',
                                t.on && 'bg-tile-1',
                            )}
                        >
                            <t.icon className="size-[22px]" strokeWidth={1.9} aria-hidden />
                            {!!t.badge && (
                                <span className="absolute -top-[3px] right-[5px] inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-full border-2 border-canvas bg-acc px-1 text-[10px] font-bold text-on-acc">
                                    {t.badge}
                                </span>
                            )}
                        </span>
                        {t.label}
                    </Link>
                ))}
                {/* Until the session is known, two placeholders keep the place of the last tabs. */}
                {tabs.length === 3 &&
                    [0, 1].map((i) => (
                        <span key={i} className="flex h-12 flex-col items-center justify-center gap-1.5" aria-hidden>
                            <Skeleton className="size-[22px] rounded-full" />
                            <Skeleton className="h-2.5 w-10 rounded-full" />
                        </span>
                    ))}
            </div>
        </nav>
    );
}
