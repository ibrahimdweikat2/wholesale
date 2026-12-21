import type { CSSProperties, ReactNode } from 'react';
import { useEffect } from 'react';
import { Outlet, useLocation } from 'react-router';
import { BottomNav } from '@/components/lw/bottom-nav';
import { StoreFooter, StoreHeader, TopBar } from '@/components/lw/store-header';
import { useSession } from '@/hooks/use-session';

/** Buyer storefront shell. Applies the palette chosen in Admin → Appearance (docs/07 §2.2). */
export default function StoreLayout({ children }: { children?: ReactNode }) {
    const { theme } = useSession();
    const url = useLocation().pathname;
    const checkout = url.startsWith('/checkout');

    useEffect(() => {
        // Keep <html> in sync so areas outside this tree (toasts, scroll bounce) use the palette too.
        Object.entries(theme?.vars ?? {}).forEach(([k, v]) => document.documentElement.style.setProperty(k, v));
    }, [theme?.key, theme?.vars]);

    return (
        // On phones the page ends with room for the BottomNav, so it never covers the footer (0 elsewhere, index.css).
        <div
            className="flex min-h-screen flex-col bg-canvas pb-[var(--lw-bottom-nav,0px)] text-ink transition-colors duration-300"
            style={(theme?.vars ?? {}) as CSSProperties}
        >
            {!checkout && <TopBar />}
            <StoreHeader minimal={checkout} />
            <div className="flex-1">{children ?? <Outlet />}</div>
            {!checkout && <StoreFooter />}
            {!checkout && <BottomNav />}
        </div>
    );
}
