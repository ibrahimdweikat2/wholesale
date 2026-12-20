import axios from 'axios';
import type { AxiosError, AxiosRequestConfig, InternalAxiosRequestConfig } from 'axios';
import { toast } from 'sonner';
import { navigateTo } from '@/lib/navigation';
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
    /** Do not toast errors: the caller shows them (form fields). */
    quiet?: boolean;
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
                navigateTo('/login');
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
        } else if (!config.quiet && !data?.redirect && status !== 422 && status !== 404) {
            toast.error(
                data?.message ||
                    (status === 0 ? 'We could not reach the server.' : 'Something went wrong. Please try again.'),
            );
        } else if (!config.quiet && status === 422) {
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
let scopedQuiet = false;

/**
 * Runs `load` so that the GETs it starts can be cancelled with `signal`. Screen
 * thunks use it: leaving a screen (or React's double mount in development)
 * cancels the request before it reaches the API. `quiet`: no toast when it fails.
 */
export function withSignal<T>(signal: AbortSignal, load: () => T, quiet = false): T {
    scopedSignal = signal;
    scopedQuiet = quiet;
    try {
        return load();
    } finally {
        scopedSignal = undefined;
        scopedQuiet = false;
    }
}

export async function get<T>(url: string, config: Partial<AppRequestConfig> = {}): Promise<T> {
    const scope: Partial<AppRequestConfig> = { signal: scopedSignal, quiet: scopedQuiet };
    const response = await http.get<T>(url, { ...(scope as AxiosRequestConfig), ...(config as AxiosRequestConfig) });

    return response.data;
}

/** Files the API serves to a browser tab (signed documents, packing slips). */
export function apiUrl(path: string): string {
    return path.startsWith('http') ? path : API_URL + path;
}
