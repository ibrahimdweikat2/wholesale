import type { AppStore } from '@/app/store';
import { fetchSession } from './sessionThunks';

const MIN_GAP_MS = 15_000;

/**
 * Loads the session again when the visitor comes back to the tab (at most every
 * 15 s). An approval by an admin, an email verified in another tab or a theme
 * change then shows without reloading the page.
 */
export function keepSessionFresh(store: AppStore): void {
    let last = Date.now();
    const refresh = () => {
        if (document.visibilityState !== 'visible' || Date.now() - last < MIN_GAP_MS) {
            return;
        }
        last = Date.now();
        void store.dispatch(fetchSession());
    };

    window.addEventListener('focus', refresh);
    document.addEventListener('visibilitychange', refresh);
}
