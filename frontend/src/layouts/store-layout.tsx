import type { ReactNode } from 'react';
import { Outlet, useLocation } from 'react-router';
import { BottomNav } from '@/components/lw/bottom-nav';
import { OrderBar } from '@/components/lw/order-bar';
import { TryColorsBar } from '@/components/lw/try-colors-bar';
import { PlainHeader, SkipLink, StoreFooter, StoreHeader, TopBar } from '@/components/lw/store-header';

/** Screens with a list of products: the order bar shows what the cart is worth. */
const LISTS = /^\/($|catalog|brands|sales)/;

/** Header, footer and phone menu of the store. Checkout has only the logo and the way to a person. */
export default function StoreLayout({ children }: { children?: ReactNode }) {
    const path = useLocation().pathname;
    const plain = path.startsWith('/checkout');

    return (
        <div className="flex min-h-screen flex-col">
            <SkipLink />
            <TryColorsBar />
            {!plain && <TopBar />}
            {plain ? <PlainHeader /> : <StoreHeader />}
            <main id="main" tabIndex={-1} className="flex-1 outline-none">
                {children ?? <Outlet />}
            </main>
            {!plain && LISTS.test(path) && <OrderBar />}
            {!plain && <StoreFooter />}
            {!plain && <BottomNav />}
        </div>
    );
}
