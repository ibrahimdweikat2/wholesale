import type { FocusEvent, KeyboardEvent } from 'react';
import { useRef, useState } from 'react';

/**
 * A part of the header that opens under its button, with a click or Enter, never by moving the mouse over it. Esc, the
 * same button and Tab past the last link close it; put `shade` behind it for a click outside.
 */
export function usePopup() {
    const [open, setOpen] = useState(false);
    const button = useRef<HTMLButtonElement>(null);
    const close = () => setOpen(false);

    return {
        open,
        close,
        button: { ref: button, type: 'button' as const, 'aria-expanded': open, onClick: () => setOpen(!open) },
        box: {
            onKeyDown: (e: KeyboardEvent) => {
                if (e.key === 'Escape' && open) {
                    close();
                    button.current?.focus();
                }
            },
            onBlur: (e: FocusEvent<HTMLElement>) => {
                if (e.relatedTarget && !e.currentTarget.contains(e.relatedTarget)) {
                    close();
                }
            },
        },
        shade: { className: 'popup-shade', 'aria-hidden': true, onClick: close },
    };
}
