import { useEffect } from 'react';

const appName = import.meta.env.VITE_APP_NAME || 'AMANA';

/** The id of the element in main.tsx whose text a screen reader says when it changes. */
export const PAGE_SAID = 'page-said';

let shown: string | null = null;

/**
 * The browser tab title of a screen. React 19 moves <title> into <head>. The app does not load a new
 * document when another page opens, so a screen reader is told its title.
 */
export function Head({ title }: { title?: string }) {
    const full = title ? `${title} · ${appName}` : appName;

    useEffect(() => {
        const box = document.getElementById(PAGE_SAID);
        // The first page is read by the screen reader itself.
        if (box && shown !== null && shown !== full) {
            box.textContent = title ?? appName;
        }
        shown = full;
    }, [full, title]);

    return <title>{full}</title>;
}
