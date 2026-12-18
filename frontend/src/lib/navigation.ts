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
