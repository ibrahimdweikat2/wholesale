/** Work that this device keeps for the person who is signed in. */
export const QUICK_ORDER_LIST = 'amana.quickOrder';
export const PACKED_TICKS = 'packed:';

/** After "Sign out" the next person at this computer must not find any of it. */
export function forgetDevice(): void {
    try {
        sessionStorage.removeItem(QUICK_ORDER_LIST);
        Object.keys(localStorage)
            .filter((key) => key.startsWith(PACKED_TICKS))
            .forEach((key) => localStorage.removeItem(key));
    } catch {
        // storage unavailable: nothing was kept
    }
}
