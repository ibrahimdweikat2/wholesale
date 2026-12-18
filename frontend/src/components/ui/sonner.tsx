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
