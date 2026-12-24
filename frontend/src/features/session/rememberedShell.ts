import type { SessionData } from '@/types';

const KEY = 'amana.shell';

type Shell = Pick<SessionData, 'theme' | 'topBar' | 'categories' | 'productCount' | 'store'>;

const EMPTY: Shell = {
    theme: { key: 'purple_gold', vars: {} },
    topBar: null,
    categories: [],
    productCount: 0,
    store: {
        minimum: 0,
        freeShipping: 0,
        approvalSla: '',
        siteName: 'AMANA',
        phone: null,
        email: null,
        warehouse: null,
        groundCents: 0,
        expressCents: 0,
        pickup: false,
        handling: '',
        holdDays: 0,
        payBy: [],
    },
};

/** One palette for the whole site, on <html>: the shades that index.css derives from it follow (docs/07 §2). */
export function applyTheme(vars: Record<string, string>): void {
    Object.entries(vars).forEach(([name, value]) => document.documentElement.style.setProperty(name, value));
}

/**
 * The colors, top message, menu and store details of the last visit. The first screen uses them while
 * GET /api/session is on its way, so nothing changes color or jumps for a returning visitor. Everybody can see
 * these; nothing private is stored.
 */
export function rememberedShell(): Shell {
    try {
        const stored = JSON.parse(localStorage.getItem(KEY) ?? 'null') as Partial<Shell> | null;
        if (stored?.theme?.vars && Array.isArray(stored.categories) && Array.isArray(stored.store?.payBy)) {
            applyTheme(stored.theme.vars);

            return { ...EMPTY, ...stored };
        }
    } catch {
        // private mode or a broken value: use the defaults
    }

    return EMPTY;
}

export function rememberShell({ theme, topBar, categories, productCount, store }: SessionData): void {
    try {
        localStorage.setItem(KEY, JSON.stringify({ theme, topBar, categories, productCount, store } satisfies Shell));
    } catch {
        // storage unavailable: nothing to remember
    }
}
