/**
 * Lets code outside React (the HTTP client, thunks) change the screen.
 * main.tsx connects it to the router once the router exists.
 */
type Navigate = (to: string, options?: { replace?: boolean; state?: unknown }) => void;

let navigateImpl: Navigate = (to) => window.location.assign(to);

export function setNavigator(navigate: Navigate): void {
    navigateImpl = navigate;
}

export function navigateTo(to: string, options?: { replace?: boolean; state?: unknown }): void {
    navigateImpl(to, options);
}

/** A path of this app from the address bar (?return=). "//other.site" and "/\other.site" would leave it. */
export function ownPath(path: string | null): string | null {
    return path && /^\/(?![/\\])/.test(path) ? path : null;
}

/** The sign-in page. It remembers the page they wanted: the link of an email, or where they were when the session ended. */
export function signInPath({ pathname, search }: { pathname: string; search: string }): string {
    const from = pathname + search;

    return from === '/' ? '/login' : `/login?return=${encodeURIComponent(from)}`;
}

/** What each person may open, by the page that signing in usually brings them to (LoginResponse of the API). */
const MAY_OPEN: Record<string, RegExp> = {
    '/': /^\/(?!(admin|login|apply|invitations|forgot-password|reset-password)\b)/,
    '/account': /^\/(account|settings|verify-email|catalog|products|sales|brands|help)\b/,
    '/admin': /^\/(admin|settings)\b/,
    '/admin/orders': /^\/(admin\/orders|settings)\b/,
};

/** Where to go after signing in: the page they wanted (?return=), or the usual one when that is not for them. */
export function afterSignIn(wanted: string | null, usual: string): string {
    const path = ownPath(wanted);

    return path && MAY_OPEN[usual]?.test(path) ? path : usual;
}

/** Query strings the way Laravel reads them: arrays as key[]=a&key[]=b, empty values left out. */
export function buildUrl(path: string, query?: Record<string, unknown>): string {
    if (!query) {
        return path;
    }

    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(query)) {
        if (value === undefined || value === null || value === '') {
            continue;
        }
        if (Array.isArray(value)) {
            value.forEach((v) => params.append(`${key}[]`, String(v)));
        } else if (typeof value === 'boolean') {
            params.append(key, value ? '1' : '0');
        } else {
            params.append(key, String(value));
        }
    }

    const qs = params.toString();

    return qs ? `${path}?${qs}` : path;
}
