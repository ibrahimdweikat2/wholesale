import { Toaster as Sonner, type ToasterProps } from 'sonner';

/** Toasts from the API ("toast" in its JSON) are shown by src/lib/http.ts. */
function Toaster({ ...props }: ToasterProps) {
    return (
        <Sonner
            theme="light"
            className="toaster group"
            position="bottom-right"
            richColors
            closeButton
            // Above the phone BottomNav where it is shown (--lw-bottom-nav, index.css); the usual 32 px / 16 px elsewhere.
            offset={{ bottom: 'calc(32px + var(--lw-bottom-nav, 0px))' }}
            mobileOffset={{ bottom: 'calc(16px + var(--lw-bottom-nav, 0px))' }}
            style={
                {
                    '--normal-bg': '#ffffff',
                    '--normal-text': '#111111',
                    '--normal-border': '#e6e6e2',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
