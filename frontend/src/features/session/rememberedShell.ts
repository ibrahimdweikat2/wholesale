import type { SessionData } from '@/types';

const KEY = 'lw.shell';

type Shell = Pick<SessionData, 'theme' | 'topBar'>;

/**
 * The storefront palette and top bar of the last visit. The first screen uses
 * them while GET /api/session is on its way, so a returning visitor sees no color
 * change and no top bar sliding in. Nothing private is stored.
 */
export function rememberedShell(): Shell {
    try {
        const stored = JSON.parse(localStorage.getItem(KEY) ?? 'null') as Shell | null;
        if (
            stored?.theme &&
            typeof stored.theme.key === 'string' &&
            stored.theme.vars &&
            typeof stored.theme.vars === 'object'
        ) {
            return { theme: stored.theme, topBar: stored.topBar ?? null };
        }
    } catch {
        // private mode or a broken value: use the defaults
    }

    return { theme: { key: 'pastel', vars: {} }, topBar: null };
}

export function rememberShell(session: SessionData): void {
    try {
        localStorage.setItem(KEY, JSON.stringify({ theme: session.theme, topBar: session.topBar } satisfies Shell));
    } catch {
        // storage unavailable: nothing to remember
    }
}
