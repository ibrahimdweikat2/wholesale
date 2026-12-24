import { ChevronDown, CircleUserRound, LogOut, Store, UserRound } from 'lucide-react';
import { useAppDispatch } from '@/app/hooks';
import { Link } from '@/components/link';
import { logout } from '@/features/auth/authThunks';
import { usePopup } from '@/hooks/use-popup';
import { useSession } from '@/hooks/use-session';

/** "My account" in the header of computers: the store and the way out. Phones have both on the account page. */
export function AccountMenu() {
    const { auth, can } = useSession();
    const dispatch = useAppDispatch();
    const menu = usePopup();
    const user = auth.user;
    // The people of the back office have no store of their own.
    const mine = can.staff
        ? { href: '/settings/profile', label: 'Name and password', Icon: UserRound }
        : { href: '/account', label: 'My Store', Icon: Store };

    return (
        <div className="account-menu" {...menu.box}>
            <button className="header-link" {...menu.button}>
                <CircleUserRound size={26} aria-hidden />
                <span>
                    My account<span>{user?.company?.name ?? user?.name}</span>
                </span>
                <ChevronDown size={20} className="chevron" aria-hidden />
            </button>
            {menu.open && (
                <>
                    <div {...menu.shade} />
                    <ul className="side-menu">
                        <li>
                            <Link href={mine.href} onClick={menu.close}>
                                <mine.Icon size={22} aria-hidden />
                                {mine.label}
                            </Link>
                        </li>
                        <li>
                            <button
                                type="button"
                                onClick={() => {
                                    menu.close();
                                    void dispatch(logout());
                                }}
                            >
                                <LogOut size={22} aria-hidden />
                                Sign out
                            </button>
                        </li>
                    </ul>
                </>
            )}
        </div>
    );
}
