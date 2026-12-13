import { usePage } from '@inertiajs/react';
import type { CSSProperties, ReactNode } from 'react';
import { useEffect } from 'react';
import { StoreFooter, StoreHeader, TopBar } from '@/components/lw/store-header';

/** Buyer storefront shell. Applies the palette chosen in Admin → Appearance (docs/07 §2.2). */
export default function StoreLayout({ children }: { children: ReactNode }) {
    const { theme } = usePage().props;
    const url = usePage().url;
    const checkout = url.startsWith('/checkout');

    useEffect(() => {
        // Keep <html> in sync so areas outside this tree (toasts, scroll bounce) use the palette too.
        Object.entries(theme?.vars ?? {}).forEach(([k, v]) => document.documentElement.style.setProperty(k, v));
    }, [theme?.key, theme?.vars]);

    return (
        <div className="flex min-h-screen flex-col bg-canvas text-ink transition-colors duration-300" style={(theme?.vars ?? {}) as CSSProperties}>
            {!checkout && <TopBar />}
            <StoreHeader minimal={checkout} />
            <div className="flex-1">{children}</div>
            {!checkout && <StoreFooter />}
        </div>
    );
}
