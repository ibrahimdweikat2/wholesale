import { LogOut, Menu, Search, X } from 'lucide-react';
import { useState } from 'react';
import { useLocation } from 'react-router';
import { useAppDispatch } from '@/app/hooks';
import { Link } from '@/components/link';
import { HeaderActionsSkeleton } from '@/components/skeletons';
import { logout } from '@/features/auth/authThunks';
import { useSession, useSessionKnown } from '@/hooks/use-session';
import { useVisit } from '@/hooks/use-visit';
import { Logo } from '@/components/lw/logo';
import { cn } from '@/lib/utils';

const NAV = [
    { href: '/catalog', label: 'Catalog' },
    { href: '/sales', label: 'Sales', pill: true },
    { href: '/#best', label: 'Best sellers' },
];

export function TopBar() {
    const { topBar } = useSession();
    const home = useLocation().pathname === '/';
    if (!topBar || (!topBar.showEverywhere && !home)) {
        return null;
    }

    return (
        <div className="px-6 py-2.5 text-center text-[13px]" style={{ background: topBar.bg, color: topBar.fg }}>
            <span className="hidden md:inline">{topBar.text}</span>
            <span className="md:hidden">{topBar.mobile}</span>
            {topBar.link && topBar.linkText && (
                <Link href={topBar.link} className="ml-2 font-semibold underline">
                    {topBar.linkText}
                </Link>
            )}
        </div>
    );
}

export function StoreHeader({ minimal = false }: { minimal?: boolean }) {
    const { auth, can, cartCount } = useSession();
    const known = useSessionKnown();
    const url = useLocation().pathname;
    const visit = useVisit();
    const [open, setOpen] = useState(false);
    const [q, setQ] = useState('');
    const user = auth.user;
    const dispatch = useAppDispatch();
    const [leaving, setLeaving] = useState(false);

    const signOut = () => {
        setLeaving(true);
        void dispatch(logout()).finally(() => {
            setLeaving(false);
            setOpen(false);
        });
    };

    const search = (e: React.FormEvent) => {
        e.preventDefault();
        visit('/catalog', q ? { q } : {});
        setOpen(false);
    };

    if (minimal) {
        return (
            <header className="border-b border-line">
                <div className="mx-auto flex max-w-[1180px] items-center justify-between gap-5 px-4 py-3.5 md:px-8">
                    <Link href="/" aria-label="AMANA home">
                        <Logo className="h-11 md:h-[52px]" />
                    </Link>
                    <span className="inline-flex items-center gap-2 text-[13px] text-mute">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                            <rect x="4" y="10" width="16" height="11" rx="2" />
                            <path d="M8 10V7a4 4 0 0 1 8 0v3" />
                        </svg>
                        Secure checkout
                    </span>
                </div>
            </header>
        );
    }

    const right = !known ? (
        <HeaderActionsSkeleton />
    ) : (
        <div className="flex items-center gap-3">
            {!user && (
                <>
                    <Link href="/login" className="btn hidden h-11 items-center rounded-full border border-ink px-[18px] text-sm font-medium sm:inline-flex">
                        Sign in
                    </Link>
                    <Link href="/apply" className="btn inline-flex h-11 items-center rounded-full bg-acc px-[18px] text-sm font-semibold text-on-acc">
                        Apply<span className="hidden lg:inline">&nbsp;for an account</span>
                    </Link>
                </>
            )}
            {user && can.staff && (
                <Link href="/admin" className="btn inline-flex h-11 items-center rounded-full border border-ink px-[18px] text-sm font-semibold">
                    Admin
                </Link>
            )}
            {user && !can.staff && (
                <>
                    <Link href="/account" className="hidden text-sm font-medium hover:underline md:inline">
                        {user.company?.name ?? user.name}
                    </Link>
                    <Link
                        href={can.order ? '/cart' : '/account'}
                        className="btn inline-flex h-11 items-center gap-2 rounded-full bg-ink px-4 text-sm font-semibold text-canvas"
                        aria-label={`Your order, ${cartCount} lines`}
                    >
                        Order
                        <span className="inline-flex size-[22px] items-center justify-center rounded-full bg-canvas text-xs text-ink">{cartCount}</span>
                    </Link>
                </>
            )}
            {/* On phones it is in the menu. */}
            {user && (
                <button
                    type="button"
                    onClick={signOut}
                    disabled={leaving}
                    aria-label="Sign out"
                    title="Sign out"
                    className="btn hidden h-11 min-w-11 items-center justify-center gap-2 rounded-full border border-ink text-sm font-medium md:inline-flex xl:px-4"
                >
                    <LogOut className="size-4" aria-hidden />
                    <span className="hidden xl:inline">Sign out</span>
                </button>
            )}
        </div>
    );

    return (
        <header className="border-b border-line bg-canvas">
            <div className="mx-auto flex max-w-[1280px] flex-wrap items-center gap-4 px-4 py-3.5 md:gap-5 md:px-8">
                <button type="button" className="btn flex size-11 items-center justify-center rounded-full bg-surface md:hidden" aria-label={open ? 'Close menu' : 'Open menu'} aria-expanded={open} onClick={() => setOpen(!open)}>
                    {open ? <X className="size-5" aria-hidden /> : <Menu className="size-5" aria-hidden />}
                </button>
                <Link href="/" aria-label="AMANA home">
                    <Logo className="h-11 md:h-[52px]" />
                </Link>
                <nav aria-label="Main" className="hidden items-center gap-4 text-sm font-medium md:flex">
                    {NAV.map((n) => (
                        <Link
                            key={n.href}
                            href={n.href}
                            className={cn(n.pill ? '-my-1.5 rounded-full bg-blush px-3 py-1.5 text-[#111]' : 'hover:underline', url.startsWith(n.href) && n.href !== '/' && 'underline')}
                        >
                            {n.label}
                        </Link>
                    ))}
                    {user && !can.staff && (
                        <Link href="/account/orders" className="hover:underline">
                            Orders
                        </Link>
                    )}
                </nav>
                <form onSubmit={search} className="order-last flex h-11 min-w-0 flex-[1_1_200px] items-center md:flex-[1_1_140px] gap-2.5 rounded-full bg-surface px-4 text-sm text-mute md:order-none">
                    <Search className="size-[18px] shrink-0" aria-hidden />
                    <input
                        aria-label="Search the catalog"
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        placeholder="Search by product, brand or item no."
                        className="w-full bg-transparent text-ink outline-none placeholder:text-mute"
                    />
                </form>
                <div className="ml-auto md:ml-0">{right}</div>
            </div>
            {open && (
                <nav aria-label="Menu" className="flex animate-pop flex-col border-t border-line px-4 pt-2 pb-4 md:hidden">
                    {NAV.map((n) => (
                        <Link key={n.href} href={n.href} onClick={() => setOpen(false)} className="border-b border-line py-3.5 text-base font-medium">
                            {n.label}
                        </Link>
                    ))}
                    {user && !can.staff && (
                        <Link href="/account/orders" onClick={() => setOpen(false)} className="border-b border-line py-3.5 text-base font-medium">
                            My orders
                        </Link>
                    )}
                    {user ? (
                        <button type="button" onClick={signOut} disabled={leaving} className="flex items-center gap-2.5 py-3.5 text-left text-base font-medium">
                            <LogOut className="size-[18px]" aria-hidden />
                            Sign out
                        </button>
                    ) : (
                        <Link href="/login" onClick={() => setOpen(false)} className="py-3.5 text-base font-medium">
                            Sign in
                        </Link>
                    )}
                </nav>
            )}
        </header>
    );
}

export function StoreFooter() {
    return (
        <footer className="bg-dark text-on-dark">
            <div className="mx-auto flex max-w-[1280px] flex-wrap justify-between gap-12 px-4 pt-16 pb-8 md:px-8">
                <div className="flex-[1_1_300px]">
                    <Logo onDark sizes="240px" className="h-[77px]" />
                    <p className="mt-6 max-w-[320px] text-[15px] opacity-75">Cosmetics wholesale for independent stores and salons across the US.</p>
                </div>
                <div className="flex flex-wrap gap-14 text-[15px]">
                    <div className="flex flex-col gap-2.5">
                        <b className="font-semibold">Shop</b>
                        <Link href="/catalog" className="opacity-80 hover:underline">Catalog</Link>
                        <Link href="/sales" className="opacity-80 hover:underline">Sales</Link>
                        <Link href="/#reorder" className="opacity-80 hover:underline">Quick order</Link>
                    </div>
                    <div className="flex flex-col gap-2.5">
                        <b className="font-semibold">Account</b>
                        <Link href="/apply" className="opacity-80 hover:underline">Apply</Link>
                        <Link href="/login" className="opacity-80 hover:underline">Sign in</Link>
                        <Link href="/account/orders" className="opacity-80 hover:underline">My orders</Link>
                    </div>
                    <div className="flex flex-col gap-2.5">
                        <b className="font-semibold">Help</b>
                        <Link href="/#apply" className="opacity-80 hover:underline">Shipping and returns</Link>
                        <Link href="/#apply" className="opacity-80 hover:underline">Payment terms</Link>
                        <Link href="/#apply" className="opacity-80 hover:underline">Contact sales</Link>
                    </div>
                </div>
            </div>
            <div className="mx-auto flex max-w-[1280px] flex-wrap justify-between gap-3 px-4 pb-8 text-[13px] opacity-70 md:px-8">
                <span>© {new Date().getFullYear()} AMANA. For business buyers only.</span>
                <span>We accept card, Zelle and check</span>
            </div>
        </footer>
    );
}
