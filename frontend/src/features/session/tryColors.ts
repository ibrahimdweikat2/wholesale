import { applyTheme } from './rememberedShell';

export type Trial = { key: string; name: string; vars: Record<string, string> };

const KEY = 'amana-try-colors';

/**
 * "Try it on the store" (Admin → Colors): another color set in this browser tab only. It ends with "Stop trying",
 * after "Use these colors", or when the tab closes.
 */
export function triedColors(): Trial | null {
    try {
        const trial = JSON.parse(sessionStorage.getItem(KEY) ?? 'null') as Trial | null;

        return trial?.vars ? trial : null;
    } catch {
        return null;
    }
}

export function tryColors(trial: Trial): void {
    sessionStorage.setItem(KEY, JSON.stringify(trial));
    applyTheme(trial.vars);
}

export function stopTrying(vars: Record<string, string>): void {
    sessionStorage.removeItem(KEY);
    applyTheme(vars);
}
