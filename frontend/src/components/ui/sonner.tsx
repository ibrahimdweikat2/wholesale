import { CircleAlert, CircleCheck, Info, TriangleAlert } from 'lucide-react';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

/** Messages from the API ("toast" in its JSON), shown by src/lib/http.ts. Dark on light, with an icon, long enough to read. */
function Toaster(props: ToasterProps) {
    return (
        <Sonner
            theme="light"
            className="toaster group"
            position="bottom-right"
            closeButton
            duration={8000}
            toastOptions={{
                classNames: {
                    toast: 'items-start! gap-3! rounded-xl! border-2! border-link! bg-canvas! p-4! font-sans! text-ink! shadow-lg!',
                    title: 'text-[1.0625rem]! leading-[1.45]! font-medium!',
                    icon: 'mt-0.5! size-[22px]!',
                    success: 'border-ok! [&_[data-icon]]:text-ok!',
                    error: 'border-danger! [&_[data-icon]]:text-danger!',
                    warning: 'border-gold! [&_[data-icon]]:text-[var(--lw-wait)]!',
                    // 28 px to see, 44 px to press.
                    closeButton: 'size-7! border-control! bg-canvas! text-ink! after:absolute after:-inset-2',
                },
            }}
            icons={{
                success: <CircleCheck size={22} aria-hidden />,
                error: <CircleAlert size={22} aria-hidden />,
                warning: <TriangleAlert size={22} aria-hidden />,
                info: <Info size={22} aria-hidden />,
            }}
            // Above the phone BottomNav where it is shown (--lw-bottom-nav, index.css); the usual 32 px / 16 px elsewhere.
            offset={{ bottom: 'calc(32px + var(--lw-bottom-nav, 0px))' }}
            mobileOffset={{ bottom: 'calc(16px + var(--lw-bottom-nav, 0px))' }}
            {...props}
        />
    );
}

export { Toaster };
