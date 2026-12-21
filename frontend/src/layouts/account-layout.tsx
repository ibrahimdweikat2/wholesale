import { ClipboardCheck, FileText, KeyRound, LogOut, MapPin, Package, UserRound, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import { Outlet, useLocation } from 'react-router';
import { useAppDispatch } from '@/app/hooks';
import { Link } from '@/components/link';
import { logout } from '@/features/auth/authThunks';
import { SideNavSkeleton } from '@/components/skeletons';
import { Skeleton } from '@/components/ui/skeleton';
import { useSession, useSessionKnown } from '@/hooks/use-session';
import { cn } from '@/lib/utils';

const LINKS = [
    { href: '/account/orders', label: 'Orders', icon: Package },
    { href: '/account/addresses', label: 'Addresses', icon: MapPin },
    { href: '/account/documents', label: 'Business documents', icon: FileText },
    { href: '/account/team', label: 'Team members', icon: Users },
    { href: '/settings/profile', label: 'Profile', icon: UserRound },
    { href: '/settings/security', label: 'Password', icon: KeyRound },
];

/** Buyer account side navigation (Account artboard). Staff see only profile/password. */
export default function AccountLayout({ children }: { children?: ReactNode }) {
    const { auth, can } = useSession();
    const known = useSessionKnown();
    const url = useLocation().pathname;
    const dispatch = useAppDispatch();
    const user = auth.user;
    const approved = user?.company && ['approved', 'on_hold'].includes(user.company.status);
    const links = can.staff
        ? LINKS.slice(4)
        : approved
          ? LINKS
          : [{ href: '/account', label: 'Application', icon: ClipboardCheck }, ...LINKS.slice(2)];

    return (
        <div className="mx-auto flex max-w-[1280px] flex-col gap-8 px-4 pt-8 pb-20 md:flex-row md:px-8">
            <aside className="shrink-0 md:w-[250px]">
                {!known ? (
                    <div className="px-3.5">
                        <Skeleton className="size-12 rounded-full" />
                        <Skeleton className="mt-2.5 h-4 w-36 rounded-full" />
                        <Skeleton className="mt-2 mb-5 h-3 w-28 rounded-full" />
                        <SideNavSkeleton />
                    </div>
                ) : (
                    <>
                        <div className="mb-2.5 border-b border-line px-3.5 pb-3.5">
                            <div className="font-display flex size-12 items-center justify-center rounded-full bg-blush text-2xl">
                                {user?.company?.initial ?? user?.name.charAt(0)}
                            </div>
                            <div className="mt-2.5 text-base font-semibold">{user?.company?.name ?? user?.name}</div>
                            <div className="text-[13px] text-mute">
                                {user?.name} · {can.staff ? user?.roleLabel : user?.isOwner ? 'Owner' : 'Member'}
                            </div>
                        </div>
                        <nav aria-label="Account" className="flex flex-row flex-wrap gap-1 md:flex-col">
                            {links.map((l) => (
                                <Link
                                    key={l.href}
                                    href={l.href}
                                    aria-current={url.startsWith(l.href) ? 'page' : undefined}
                                    className={cn(
                                        'flex min-h-[42px] items-center gap-2 rounded-xl px-3.5 text-sm font-medium hover:bg-surface',
                                        url.startsWith(l.href) && 'bg-surface',
                                    )}
                                >
                                    <l.icon className="size-4 shrink-0" aria-hidden />
                                    {l.label}
                                </Link>
                            ))}
                            <button
                                type="button"
                                onClick={() => void dispatch(logout())}
                                className="flex min-h-[42px] items-center gap-2 rounded-xl px-3.5 text-left text-sm font-medium text-mute hover:bg-surface"
                            >
                                <LogOut className="size-4 shrink-0" aria-hidden />
                                Sign out
                            </button>
                        </nav>
                    </>
                )}
            </aside>
            <main className="min-w-0 flex-1">{children ?? <Outlet />}</main>
        </div>
    );
}
