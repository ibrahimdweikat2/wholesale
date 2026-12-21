import type { LucideIcon } from 'lucide-react';
import {
    BadgeCheck,
    BadgePercent,
    ClipboardCheck,
    CreditCard,
    DatabaseBackup,
    Eye,
    LayoutDashboard,
    LogOut,
    Megaphone,
    Menu,
    Package,
    Palette,
    Settings,
    Shapes,
    ShoppingBag,
    Store,
    UserRound,
    Users,
    X,
} from 'lucide-react';
import type { CSSProperties, ReactNode } from 'react';
import { useEffect, useState } from 'react';
import { Outlet, useLocation } from 'react-router';
import { useAppDispatch, useAppSelector } from '@/app/hooks';
import { Link } from '@/components/link';
import { logout } from '@/features/auth/authThunks';
import { fetchAdminCounts } from '@/features/session/sessionThunks';
import { SideNavSkeleton } from '@/components/skeletons';
import { useSession, useSessionKnown } from '@/hooks/use-session';
import { Logo } from '@/components/lw/logo';
import { cn } from '@/lib/utils';

/** The back office keeps one neutral skin whatever storefront theme is active (docs/07 §2.4). */
const NEUTRAL: Record<string, string> = {
    '--lw-canvas': '#FFFFFF',
    '--lw-surface': '#F3F1EC',
    '--lw-ink': '#111111',
    '--lw-muted': '#5E5E5A',
    '--lw-accent': '#111111',
    '--lw-on-accent': '#FFFFFF',
    '--lw-line': '#E6E6E2',
    '--lw-dark': '#111111',
    '--lw-on-dark': '#FFFFFF',
};

type Item = { href: string; label: string; icon: LucideIcon; count?: number; tint?: string; exact?: boolean };

export default function AdminLayout({ children }: { children?: ReactNode }) {
    const { auth, can, adminCounts } = useSession();
    const known = useSessionKnown();
    const location = useLocation();
    const url = location.pathname + location.search;
    const dispatch = useAppDispatch();
    const [open, setOpen] = useState(false);
    const currentScreen = useAppSelector((s) => s.screens.current?.key);

    // Sidebar badges: refreshed on every screen of the back office (staff only).
    useEffect(() => {
        if (can.staff) {
            void dispatch(fetchAdminCounts());
        }
    }, [dispatch, location.pathname, currentScreen, can.staff]);

    const operations: Item[] = can.admin
        ? [
              { href: '/admin', label: 'Overview', icon: LayoutDashboard, exact: true },
              { href: '/admin/orders', label: 'Orders', icon: ShoppingBag, count: adminCounts?.orders },
              { href: '/admin/applications', label: 'Applications', icon: ClipboardCheck, count: adminCounts?.applications, tint: '#F9D3DF' },
              { href: '/admin/payments', label: 'Payments', icon: CreditCard, count: adminCounts?.payments, tint: '#FCDCC5' },
              { href: '/admin/customers', label: 'Customers', icon: Users, count: adminCounts?.customers, tint: '#F6EBB5' },
              ...(can.superAdmin
                  ? [
                        { href: '/admin/visitors', label: 'Visitors', icon: Eye },
                        { href: '/admin/backups', label: 'Backups', icon: DatabaseBackup },
                    ]
                  : []),
              { href: '/admin/settings', label: 'Settings', icon: Settings },
          ]
        : [{ href: '/admin/orders', label: 'Orders', icon: ShoppingBag, count: adminCounts?.orders }];

    const content: Item[] = [
        { href: '/admin/products', label: 'Products', icon: Package },
        { href: '/admin/categories', label: 'Categories', icon: Shapes },
        { href: '/admin/brands', label: 'Brands', icon: BadgeCheck },
        { href: '/admin/offers', label: 'Offers', icon: BadgePercent },
        { href: '/admin/top-bar', label: 'Home top bar', icon: Megaphone },
        ...(can.superAdmin ? [{ href: '/admin/appearance', label: 'Appearance', icon: Palette }] : []),
    ];

    const isActive = (i: Item) => (i.exact ? url === i.href || url.startsWith(i.href + '?') : url.startsWith(i.href));

    const renderItem = (i: Item) => (
        <Link
            key={i.href}
            href={i.href}
            onClick={() => setOpen(false)}
            aria-current={isActive(i) ? 'page' : undefined}
            className={cn('flex min-h-[42px] items-center gap-2.5 rounded-xl px-3.5 text-sm font-medium text-white hover:bg-white/10', isActive(i) && 'bg-white/15')}
        >
            <i.icon className="size-[17px] shrink-0 opacity-85" aria-hidden />
            <span className="flex-1">{i.label}</span>
            {i.count !== undefined && i.count > 0 && (
                i.tint ? (
                    <span className="inline-flex h-[22px] min-w-[22px] items-center justify-center rounded-full px-1.5 text-xs font-semibold text-[#111]" style={{ background: i.tint }}>
                        {i.count}
                    </span>
                ) : (
                    <span className="text-xs opacity-70">{i.count}</span>
                )
            )}
        </Link>
    );

    return (
        <div className="flex min-h-screen flex-col bg-surface text-ink md:flex-row" style={NEUTRAL as CSSProperties}>
            <aside className={cn('flex shrink-0 flex-col gap-1 bg-[#111111] px-3.5 py-5 text-white md:w-[240px]', !open && 'max-md:pb-3')}>
                <div className="flex items-center justify-between px-3.5 pb-4">
                    <Link href={can.admin ? '/admin' : '/admin/orders'}>
                        <Logo onDark tag={can.superAdmin ? 'Super admin' : 'Admin'} tagClass={can.superAdmin ? 'text-blush' : undefined} />
                    </Link>
                    <button type="button" className="md:hidden" aria-label={open ? 'Close menu' : 'Open menu'} aria-expanded={open} onClick={() => setOpen(!open)}>
                        {open ? <X className="size-5" /> : <Menu className="size-5" />}
                    </button>
                </div>
                <nav aria-label="Admin" className={cn('flex-col gap-1', open ? 'flex' : 'hidden md:flex')}>
                    {!known ? <SideNavSkeleton dark items={8} /> : operations.map(renderItem)}
                    {can.admin && (
                        <>
                            <div className="mt-4 px-3.5 pb-1 text-[11px] font-semibold tracking-[1.2px] text-[#D9D8D3] uppercase">Store content</div>
                            {content.map(renderItem)}
                        </>
                    )}
                    <div className="mt-6 border-t border-white/15 px-3.5 pt-3.5 text-[13px] text-[#D9D8D3]">
                        {known ? `${auth.user?.name ?? ''} · ${auth.user?.roleLabel ?? ''}` : <span className="inline-block h-3 w-32 animate-pulse rounded-full bg-white/15" />}
                    </div>
                    <Link href="/" className="flex min-h-9 items-center gap-2.5 rounded-xl px-3.5 text-[13px] text-[#D9D8D3] hover:bg-white/10">
                        <Store className="size-[15px] shrink-0" aria-hidden />
                        View the store
                    </Link>
                    <Link href="/settings/profile" className="flex min-h-9 items-center gap-2.5 rounded-xl px-3.5 text-[13px] text-[#D9D8D3] hover:bg-white/10">
                        <UserRound className="size-[15px] shrink-0" aria-hidden />
                        My profile
                    </Link>
                    <button type="button" onClick={() => void dispatch(logout())} className="flex min-h-9 items-center gap-2.5 rounded-xl px-3.5 text-left text-[13px] text-[#D9D8D3] hover:bg-white/10">
                        <LogOut className="size-[15px] shrink-0" aria-hidden />
                        Sign out
                    </button>
                </nav>
            </aside>
            <main className="min-w-0 flex-1 px-4 pt-7 pb-16 md:px-9">{children ?? <Outlet />}</main>
        </div>
    );
}

export function AdminTitle({ title, sub, action }: { title: ReactNode; sub?: ReactNode; action?: ReactNode }) {
    return (
        <div className="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 className="font-display text-[40px] leading-tight tracking-tight md:text-[46px]">{title}</h1>
                {sub && <p className="mt-1.5 text-[15px] text-mute">{sub}</p>}
            </div>
            {action}
        </div>
    );
}

export function Card({ children, className }: { children: ReactNode; className?: string }) {
    return <section className={cn('rounded-[22px] bg-white p-5 md:p-[22px]', className)}>{children}</section>;
}
