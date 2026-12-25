import axios from 'axios';
import type { AxiosError, AxiosRequestConfig, InternalAxiosRequestConfig } from 'axios';
import { toast } from 'sonner';
import { navigateTo, signInPath } from '@/lib/navigation';
import type { FlashToast } from '@/types';

/**
 * The one HTTP client of the app. It talks to the Laravel API on another origin
 * (VITE_API_URL, http://localhost:8000 in development) with Sanctum's SPA
 * cookie authentication:
 *
 * - withCredentials: the browser sends and stores the session cookie cross-origin.
 *   The API answers with Access-Control-Allow-Credentials: true and the exact
 *   origin of this app (backend/config/cors.php).
 * - withXSRFToken: axios copies the XSRF-TOKEN cookie into the X-XSRF-TOKEN header
 *   on changes (POST, PUT, PATCH, DELETE), also cross-origin. Laravel sets that
 *   cookie on every answer of the API, so the first GET /api/session already
 *   provides it. GET /sanctum/csrf-cookie is only called when Laravel answers 419.
 *
 * Speed: a GET carries only safelisted headers (Accept, cookies), so the browser
 * sends it directly, without a CORS preflight (OPTIONS) request first. Changes
 * need one, which the browser caches for 2 hours (cors.php max_age).
 */
export const API_URL = (import.meta.env.VITE_API_URL ?? 'http://localhost:8000').replace(/\/$/, '');

const READS = ['get', 'head', 'options'];

export const http = axios.create({
    baseURL: API_URL,
    withCredentials: true,
    // Only changes carry the CSRF header; adding it to a GET would cost a preflight.
    withXSRFToken: (config) => !READS.includes((config.method ?? 'get').toLowerCase()),
    headers: {
        // Enough for Laravel to answer with JSON (Request::wantsJson()). No X-Requested-With:
        // it is not a safelisted header and would make every GET wait for a preflight.
        Accept: 'application/json',
    },
});

type AppRequestConfig = InternalAxiosRequestConfig & {
    /** Let the caller handle a "redirect" in the response (sign-in, apply). */
    skipRedirect?: boolean;
    /** A form that shows the errors of its fields (422). Every other problem has no field, so it is still a toast. */
    quiet?: boolean;
    /** No toast at all: the caller shows every problem itself, or nobody waits for the answer. */
    silent?: boolean;
    _retried?: boolean;
};

export function ensureCsrfCookie(): Promise<unknown> {
    return http.get('/sanctum/csrf-cookie');
}

type Handlers = { onUnauthenticated: () => void };
let handlers: Handlers = { onUnauthenticated: () => {} };

/** main.tsx tells the client what to do when the session has ended. */
export function configureHttp(next: Handlers): void {
    handlers = next;
}

function showToast(t: FlashToast | undefined | null): void {
    if (t?.message) {
        toast[t.type](t.message);
    }
}

/** What went wrong, for problems that no field of a form can explain. */
function problem(status: number, message?: string): string {
    if (status === 0) {
        return 'We could not reach the server. Check your internet connection and try again.';
    }
    if (status === 404) {
        return 'This is not here any more. Load the page again.';
    }
    if (status === 413) {
        return 'This is too big to send. Choose smaller photos or files.';
    }

    return (status < 500 && message) || 'Something went wrong. Please try again.';
}

http.interceptors.response.use(
    (response) => {
        const config = response.config as AppRequestConfig;
        const data = response.data as { toast?: FlashToast; redirect?: string | null } | undefined;

        if (data && typeof data === 'object') {
            showToast(data.toast);
            if (data.redirect && !config.skipRedirect) {
                navigateTo(data.redirect);
            }
        }

        return response;
    },
    async (error: AxiosError<{ message?: string; toast?: FlashToast; redirect?: string | null; errors?: unknown }>) => {
        // Cancelled on purpose (the screen was left): nothing to tell the user.
        if (axios.isCancel(error)) {
            return Promise.reject(error);
        }

        const config = (error.config ?? {}) as AppRequestConfig;
        const status = error.response?.status ?? 0;
        const data = error.response?.data;

        // CSRF token expired (the session was idle): get a new one and try once more.
        if (status === 419 && !config._retried) {
            config._retried = true;
            await ensureCsrfCookie();

            return http.request(config);
        }

        if (status === 401) {
            handlers.onUnauthenticated();
            if (!config.skipRedirect && !window.location.pathname.startsWith('/login')) {
                navigateTo(signInPath(window.location));
            }

            return Promise.reject(error);
        }

        // The password must be confirmed again before this screen (settings → password).
        if (status === 423) {
            navigateTo('/confirm-password?return=' + encodeURIComponent(window.location.pathname));

            return Promise.reject(error);
        }

        if (data?.toast) {
            showToast(data.toast);
        } else if (status === 429) {
            // Also for quiet calls: no field of a form explains that the limit is reached.
            toast.error('Too many attempts. Wait a little and try again.');
        } else if (status !== 422) {
            // A screen that is not found says so itself.
            const unseen = status === 404 && READS.includes((config.method ?? 'get').toLowerCase());
            if (!config.silent && !data?.redirect && !unseen) {
                toast.error(problem(status, data?.message));
            }
        } else if (!config.quiet && !config.silent) {
            // Screens that do not show field errors get the first one as a toast.
            const first = Object.values((data?.errors ?? {}) as Record<string, string[] | string>)[0];
            toast.error((Array.isArray(first) ? first[0] : first) || data?.message || 'Please check the form.');
        }

        if (data?.redirect && !config.skipRedirect) {
            navigateTo(data.redirect);
        }

        return Promise.reject(error);
    },
);

type Body = Record<string, unknown> | FormData | undefined;

function hasFile(value: unknown): boolean {
    if (value instanceof Blob) {
        return true;
    }
    if (Array.isArray(value)) {
        return value.some(hasFile);
    }
    if (value && typeof value === 'object') {
        return Object.values(value).some(hasFile);
    }

    return false;
}

function append(form: FormData, key: string, value: unknown): void {
    if (value === undefined) {
        return;
    }
    if (value === null) {
        form.append(key, '');
    } else if (value instanceof Blob) {
        form.append(key, value);
    } else if (Array.isArray(value)) {
        value.forEach((v, i) => append(form, `${key}[${i}]`, v));
    } else if (typeof value === 'object') {
        Object.entries(value).forEach(([k, v]) => append(form, `${key}[${k}]`, v));
    } else if (typeof value === 'boolean') {
        form.append(key, value ? '1' : '0');
    } else {
        form.append(key, String(value));
    }
}

/** Objects that hold a File become multipart form data (Laravel reads nested keys like units[0][price]). */
export function toFormData(body: Record<string, unknown>): FormData {
    const form = new FormData();
    Object.entries(body).forEach(([k, v]) => append(form, k, v));

    return form;
}

/**
 * Send a change to the API. PUT/PATCH with a file are sent as POST with
 * _method, because PHP only parses multipart bodies of POST requests.
 */
export async function send<T>(
    method: 'post' | 'put' | 'patch' | 'delete',
    url: string,
    body?: Body,
    config: Partial<AppRequestConfig> = {},
): Promise<T> {
    let data: Body = body;
    let verb = method;

    if (body && !(body instanceof FormData) && hasFile(body)) {
        data = toFormData(body);
    }
    if (data instanceof FormData && (method === 'put' || method === 'patch')) {
        data.append('_method', method.toUpperCase());
        verb = 'post';
    }

    const response = await http.request<T>({ method: verb, url, data, ...(config as AxiosRequestConfig) });

    return response.data;
}

let scopedSignal: AbortSignal | undefined;

/**
 * Runs `load` so that the GETs it starts can be cancelled with `signal`. Screen
 * thunks use it: leaving a screen (or React's double mount in development)
 * cancels the request before it reaches the API.
 */
export function withSignal<T>(signal: AbortSignal, load: () => T): T {
    scopedSignal = signal;
    try {
        return load();
    } finally {
        scopedSignal = undefined;
    }
}

export async function get<T>(url: string, config: Partial<AppRequestConfig> = {}): Promise<T> {
    const response = await http.get<T>(url, { signal: scopedSignal, ...(config as AxiosRequestConfig) });

    return response.data;
}

/** Files the API serves to a browser tab (signed documents, packing slips). */
export function apiUrl(path: string): string {
    return path.startsWith('http') ? path : API_URL + path;
}
