import type { LucideIcon } from 'lucide-react';
import {
    BadgePercent,
    CircleHelp,
    ClipboardList,
    ListPlus,
    LogIn,
    Search,
    ShieldCheck,
    ShoppingCart,
} from 'lucide-react';
import type { FormEvent, MouseEvent } from 'react';
import { useLocation, useSearchParams } from 'react-router';
import { Link } from '@/components/link';
import { AccountMenu } from '@/components/lw/account-menu';
import { CategoryMenu } from '@/components/lw/category-menu';
import { useContact } from '@/components/lw/contact';
import { ButtonLink } from '@/components/lw/kit';
import { Logo } from '@/components/lw/logo';
import { HeaderActionsSkeleton } from '@/components/skeletons';
import { useSession, useSessionKnown } from '@/hooks/use-session';
import { useVisit } from '@/hooks/use-visit';
import { money } from '@/lib/money';
import { payWords, telHref, upper } from '@/lib/store-text';

/** First Tab on every page: jumps over the menu. It moves the focus without changing the address. */
export function SkipLink() {
    const skip = (e: MouseEvent) => {
        e.preventDefault();
        const main = document.getElementById('main');
        main?.focus();
        main?.scrollIntoView();
    };

    return (
        <a className="skip-link" href="#main" onClick={skip}>
            Skip to the main content
        </a>
    );
}

/** The one line above the header (Admin → Top message). */
export function TopBar() {
    const { topBar } = useSession();
    const home = useLocation().pathname === '/';
    if (!topBar || (!topBar.showEverywhere && !home)) {
        return null;
    }

    return (
        <div
            className="announcement"
            role="region"
            aria-label="Announcement"
            style={{ background: topBar.bg, color: topBar.fg }}
        >
            <span className="hidden desk:inline">{topBar.text}</span>
            <span className="desk:hidden">{topBar.mobile}</span>{' '}
            {topBar.link && topBar.linkText && <Link href={topBar.link}>{topBar.linkText}</Link>}
        </div>
    );
}

const HeaderLogo = () => (
    <Link href="/" className="header-logo" aria-label="AMANA, home page">
        <Logo />
    </Link>
);

function SearchForm() {
    const visit = useVisit();
    const [params] = useSearchParams();
    const words = useLocation().pathname.startsWith('/catalog') ? (params.get('q') ?? '') : '';
    const search = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const q = String(new FormData(e.currentTarget).get('q') ?? '').trim();
        visit('/catalog', { q });
    };

    return (
        <form className="search-form" role="search" onSubmit={search}>
            <input
                key={words}
                type="search"
                name="q"
                defaultValue={words}
                aria-label="Search by product name, brand or item number"
                placeholder="Name or item number"
            />
            <button type="submit">
                <Search size={22} aria-hidden />
                <span>Search</span>
            </button>
        </form>
    );
}

/** Who is signed in, and the cart. Phones have these in the bottom menu. */
function HeaderActions() {
    const { auth, can, cartTotal } = useSession();
    const known = useSessionKnown();

    if (!known) {
        return <HeaderActionsSkeleton />;
    }
    if (!auth.user) {
        return (
            <>
                <Link className="header-link" href="/login">
                    <LogIn size={26} aria-hidden />
                    <span>
                        Sign in<span>See prices</span>
                    </span>
                </Link>
                <ButtonLink href="/apply">Open an account</ButtonLink>
            </>
        );
    }

    return (
        <>
            <AccountMenu />
            {can.staff && (
                <ButtonLink href={can.packingOnly ? '/admin/orders' : '/admin'} icon={ShieldCheck}>
                    Back office
                </ButtonLink>
            )}
            {can.order && (
                <ButtonLink href="/cart" icon={ShoppingCart} className="tabular-nums">
                    {cartTotal ? `Cart · ${money(cartTotal)}` : 'Cart'}
                </ButtonLink>
            )}
        </>
    );
}

type NavItem = { href: string; label: string; icon?: LucideIcon };

const LEFT: NavItem[] = [
    { href: '/', label: 'Home' },
    { href: '/catalog', label: 'All products' },
];
const RIGHT: NavItem[] = [
    { href: '/sales', label: 'Sales', icon: BadgePercent },
    { href: '/quick-order', label: 'Quick order', icon: ListPlus },
    { href: '/help', label: 'Help', icon: CircleHelp },
];
const JOIN: NavItem = { href: '/apply', label: 'Wholesale registration', icon: ClipboardList };

export function StoreHeader() {
    const { auth } = useSession();
    const known = useSessionKnown();
    const path = useLocation().pathname;
    const link = (n: NavItem) => (
        <Link key={n.href} href={n.href} aria-current={path === n.href ? 'page' : undefined}>
            {n.icon && <n.icon size={20} aria-hidden />}
            {n.label}
        </Link>
    );

    return (
        <header className="site-header">
            <div className="page-wrap header-row">
                <HeaderLogo />
                <Link className="header-link desk:hidden" href="/help">
                    <CircleHelp size={26} aria-hidden />
                    Help
                </Link>
                <SearchForm />
                <div className="hidden items-center gap-[26px] desk:flex">
                    <HeaderActions />
                </div>
            </div>
            <nav className="page-wrap hidden desk:block" aria-label="Main menu">
                <div className="main-nav">
                    {LEFT.map(link)}
                    <CategoryMenu />
                    {link({ href: '/brands', label: 'Brands' })}
                    <span className="nav-space" />
                    {/* A store that has an account does not need to register again. */}
                    {known && !auth.user && link(JOIN)}
                    {RIGHT.map(link)}
                </div>
            </nav>
        </header>
    );
}

/** Checkout, sign-in and registration: nothing that leads away, only the way to a person. */
export function PlainHeader() {
    const { phone } = useContact();

    return (
        <header className="site-header">
            <div className="page-wrap header-row">
                <HeaderLogo />
                <span className="hidden flex-1 desk:block" />
                <Link className="header-link" href="/help">
                    <CircleHelp size={26} aria-hidden />
                    <span>Need help?{phone && <span className="max-desk:hidden!">Call {phone}</span>}</span>
                </Link>
            </div>
        </header>
    );
}

export function StoreFooter() {
    const { auth, can, store } = useSession();
    const { phone, email } = useContact();
    const pay = payWords(store);
    const account = auth.user
        ? can.staff
            ? [
                  ['/admin/orders', 'Back office'],
                  ['/settings/profile', 'My account'],
              ]
            : [
                  ['/account/orders', 'My orders'],
                  ['/account/addresses', 'Addresses'],
              ]
        : [
              ['/apply', 'Open an account'],
              ['/login', 'Sign in'],
          ];
    const shop = [
        ['/catalog', 'All products'],
        ['/brands', 'Brands'],
        ['/sales', 'Sales'],
        ['/quick-order', 'Quick order'],
    ];
    const list = (links: string[][]) => (
        <ul>
            {links.map(([href, label]) => (
                <li key={href}>
                    <Link href={href} className="text-link underline">
                        {label}
                    </Link>
                </li>
            ))}
        </ul>
    );

    return (
        <footer className="site-footer">
            <div className="page-wrap">
                <div className="footer-columns">
                    <div className="stack">
                        <Logo className="h-[66px] self-start" sizes="210px" />
                        <p>Wholesale beauty for stores and salons in the United States. For business buyers only.</p>
                    </div>
                    <nav aria-label="Shop">
                        <h2>Shop</h2>
                        {list(shop)}
                    </nav>
                    <nav aria-label="Account">
                        <h2>Your account</h2>
                        {list([...account, ['/help', 'Help']])}
                    </nav>
                    <div>
                        <h2>{phone || email ? 'Talk to us' : 'Paying'}</h2>
                        <ul>
                            {phone && (
                                <li>
                                    <a href={telHref(phone)} className="text-link underline">
                                        {phone}
                                    </a>
                                </li>
                            )}
                            {email && (
                                <li>
                                    <a href={`mailto:${email}`} className="break-all text-link underline">
                                        {email}
                                    </a>
                                </li>
                            )}
                        </ul>
                        {pay && <p className="text-sm">{upper(`pay by ${pay}.`)}</p>}
                        <p className="mt-2 text-sm text-mute">© {new Date().getFullYear()} AMANA</p>
                    </div>
                </div>
            </div>
        </footer>
    );
}
