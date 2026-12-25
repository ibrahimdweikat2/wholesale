import type { LucideIcon } from 'lucide-react';
import {
    BadgePercent,
    Box,
    CircleHelp,
    CreditCard,
    DatabaseBackup,
    Eye,
    Images,
    LayoutDashboard,
    LayoutGrid,
    LogOut,
    Megaphone,
    Package,
    Palette,
    Server,
    Settings,
    Shapes,
    Store,
    Tag,
    UserRound,
    Users,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useRef } from 'react';
import { Outlet, useLocation } from 'react-router';
import { useAppDispatch, useAppSelector } from '@/app/hooks';
import { Link } from '@/components/link';
import { Logo } from '@/components/lw/logo';
import { SkipLink } from '@/components/lw/store-header';
import { SideNavSkeleton } from '@/components/skeletons';
import { logout } from '@/features/auth/authThunks';
import { fetchAdminCounts } from '@/features/session/sessionThunks';
import { useSession, useSessionKnown } from '@/hooks/use-session';

type Item = { href: string; label: string; icon: LucideIcon; count?: number };
type Group = { title: string; items: Item[] };

/** The back office: its menu beside the page, on phones and tablets one line that opens (docs/07 §4). */
export default function AdminLayout({ children }: { children?: ReactNode }) {
    const { auth, can, adminCounts } = useSession();
    const known = useSessionKnown();
    const path = useLocation().pathname;
    const dispatch = useAppDispatch();
    const menu = useRef<HTMLDetailsElement>(null);
    const currentScreen = useAppSelector((s) => s.screens.current?.key);

    // The numbers in the menu: refreshed on every screen of the back office (staff only).
    useEffect(() => {
        if (can.staff) {
            void dispatch(fetchAdminCounts());
        }
    }, [dispatch, path, currentScreen, can.staff]);

    useEffect(() => {
        if (menu.current) {
            menu.current.open = false;
        }
    }, [path]);

    const orders = { href: '/admin/orders', label: 'Orders', icon: Package, count: adminCounts?.orders };
    const groups: Group[] = can.admin
        ? [
              {
                  title: 'Every day',
                  items: [
                      { href: '/admin', label: 'Today', icon: LayoutDashboard },
                      orders,
                      {
                          href: '/admin/payments',
                          label: 'Payments',
                          icon: CreditCard,
                          count: adminCounts?.payments,
                      },
                      {
                          href: '/admin/applications',
                          label: 'New stores',
                          icon: Store,
                          count: adminCounts?.applications,
                      },
                      { href: '/admin/customers', label: 'Customers', icon: Users, count: adminCounts?.customers },
                  ],
              },
              {
                  title: 'What you sell',
                  items: [
                      { href: '/admin/products', label: 'Products', icon: Box },
                      { href: '/admin/categories', label: 'Categories', icon: Shapes },
                      { href: '/admin/brands', label: 'Brands', icon: Tag },
                      { href: '/admin/offers', label: 'Offers', icon: BadgePercent },
                  ],
              },
              {
                  title: 'How the store looks',
                  items: [
                      { href: '/admin/home-page', label: 'Home page', icon: Images },
                      { href: '/admin/top-bar', label: 'Top message', icon: Megaphone },
                      ...(can.superAdmin ? [{ href: '/admin/appearance', label: 'Colors', icon: Palette }] : []),
                  ],
              },
              {
                  title: 'Settings and system',
                  items: [
                      { href: '/admin/settings', label: 'Settings', icon: Settings },
                      ...(can.superAdmin
                          ? [
                                { href: '/admin/visitors', label: 'Visitors', icon: Eye },
                                { href: '/admin/server', label: 'Server', icon: Server },
                                { href: '/admin/backups', label: 'Backups', icon: DatabaseBackup },
                            ]
                          : []),
                  ],
              },
          ]
        : [{ title: 'Every day', items: [orders] }];
    const more: Group = {
        title: can.superAdmin ? 'Help' : 'More',
        items: [
            ...(can.superAdmin ? [{ href: '/admin/help', label: 'How do I…?', icon: CircleHelp }] : []),
            { href: '/', label: 'See the store', icon: Store },
            { href: '/settings/profile', label: 'Name and password', icon: UserRound },
        ],
    };

    const isHere = ({ href }: Item) => (href === '/admin' ? path === href : href !== '/' && path.startsWith(href));
    const here = [...groups, more].flatMap((g) => g.items).find(isHere);

    const renderItem = (i: Item) => (
        <Link key={i.href} href={i.href} className="item" aria-current={isHere(i) ? 'page' : undefined}>
            <i.icon size={21} aria-hidden />
            {i.label}
            {!!i.count && (
                <span className="count">
                    {i.count}
                    <span className="sr-only"> waiting</span>
                </span>
            )}
        </Link>
    );
    const items = known ? (
        <>
            {[...groups, more].map((g) => (
                <div key={g.title}>
                    <h2>{g.title}</h2>
                    {g.items.map(renderItem)}
                </div>
            ))}
            <button type="button" className="item w-full" onClick={() => void dispatch(logout())}>
                <LogOut size={21} aria-hidden />
                Sign out
            </button>
            <p className="px-3 pt-4 text-sm text-mute">
                {auth.user?.name}
                <br />
                {auth.user?.roleLabel}
            </p>
        </>
    ) : (
        <div className="px-3 pt-4">
            <SideNavSkeleton items={8} />
        </div>
    );

    return (
        <>
            <SkipLink />
            <div className="admin-phone-menu">
                <details ref={menu}>
                    <summary>
                        <LayoutGrid size={22} aria-hidden />
                        Menu
                        <span className="flex-1 text-right text-ink">{here?.label}</span>
                    </summary>
                    <nav aria-label="Back office" className="admin-menu">
                        {items}
                    </nav>
                </details>
            </div>
            <div className="admin-shell">
                <nav aria-label="Back office" className="admin-menu">
                    <Link href={known && !can.admin ? '/admin/orders' : '/admin'} className="header-logo">
                        <Logo />
                    </Link>
                    {items}
                </nav>
                <main id="main" tabIndex={-1} className="admin-main outline-none">
                    {children ?? <Outlet />}
                </main>
            </div>
        </>
    );
}
