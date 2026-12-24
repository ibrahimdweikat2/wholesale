import {
    ChevronDown,
    ClipboardCheck,
    FileText,
    LayoutGrid,
    LogOut,
    MapPin,
    Package,
    UserRound,
    Users,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useRef } from 'react';
import { Outlet, useLocation } from 'react-router';
import { useAppDispatch } from '@/app/hooks';
import { Link } from '@/components/link';
import { SideNavSkeleton } from '@/components/skeletons';
import { logout } from '@/features/auth/authThunks';
import { useSession, useSessionKnown } from '@/hooks/use-session';

const PROFILE = { href: '/settings/profile', label: 'Name and password', icon: UserRound };
const SHARED = [
    { href: '/account/documents', label: 'Business documents', icon: FileText },
    { href: '/account/team', label: 'People in my store', icon: Users },
    PROFILE,
];
const STORE = [
    { href: '/account/orders', label: 'My orders', icon: Package },
    { href: '/account/addresses', label: 'Addresses', icon: MapPin },
    ...SHARED,
];
const APPLICANT = [{ href: '/account', label: 'My application', icon: ClipboardCheck }, ...SHARED];

/** The account pages with their menu: beside the page on wide screens, one line that opens on small ones. */
export default function AccountLayout({ children }: { children?: ReactNode }) {
    const { auth, can } = useSession();
    const known = useSessionKnown();
    const url = useLocation().pathname;
    const dispatch = useAppDispatch();
    const menu = useRef<HTMLDetailsElement>(null);
    const user = auth.user;
    const approved = user?.company && ['approved', 'on_hold'].includes(user.company.status);
    const links = can.staff ? [PROFILE] : approved ? STORE : APPLICANT;

    useEffect(() => {
        if (menu.current) {
            menu.current.open = false;
        }
    }, [url]);

    const items = (
        <>
            {links.map((l) => (
                <Link
                    key={l.href}
                    href={l.href}
                    aria-current={
                        (l.href === '/account' ? url === l.href : url.startsWith(l.href)) ? 'page' : undefined
                    }
                >
                    <l.icon size={22} aria-hidden />
                    {l.label}
                </Link>
            ))}
            <button type="button" onClick={() => void dispatch(logout())}>
                <LogOut size={22} aria-hidden />
                Sign out
            </button>
        </>
    );

    return (
        <div className="page-wrap pt-7 pb-[60px]">
            <div className="split menu-left">
                <div>
                    {known ? (
                        <>
                            <p className="text-[1.1875rem] font-bold">{user?.company?.name ?? user?.name}</p>
                            <p className="text-sm text-mute">
                                {user?.company && `${user.name} · `}
                                {can.staff ? user?.roleLabel : user?.isOwner ? 'Owner' : 'Can order'}
                            </p>
                            <nav aria-label="My account" className="side-menu mt-4 hidden desk:block">
                                {items}
                            </nav>
                            <details ref={menu} className="help white mt-2 desk:hidden">
                                <summary>
                                    <LayoutGrid size={22} aria-hidden />
                                    <span>My account menu</span>
                                    <ChevronDown size={22} className="chevron" aria-hidden />
                                </summary>
                                <nav aria-label="My account" className="side-menu px-2 pb-2.5">
                                    {items}
                                </nav>
                            </details>
                        </>
                    ) : (
                        <SideNavSkeleton />
                    )}
                </div>
                <div className="stack min-w-0 gap-6">{children ?? <Outlet />}</div>
            </div>
        </div>
    );
}
