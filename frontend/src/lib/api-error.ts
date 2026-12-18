import { isAxiosError } from 'axios';

/** A failed API call as the app uses it: Laravel's message and, for 422, the first error per field. */
export type ApiError = {
    status: number;
    message: string;
    errors: Record<string, string>;
    redirect?: string | null;
};

export function toApiError(error: unknown): ApiError {
    if (isAxiosError(error)) {
        const status = error.response?.status ?? 0;
        const data = (error.response?.data ?? {}) as {
            message?: string;
            errors?: Record<string, string[] | string>;
            redirect?: string | null;
        };
        const errors: Record<string, string> = {};
        for (const [field, messages] of Object.entries(data.errors ?? {})) {
            errors[field] = Array.isArray(messages) ? (messages[0] ?? '') : messages;
        }

        return {
            status,
            message:
                data.message ??
                (status === 0 ? 'We could not reach the server. Check your connection.' : error.message),
            errors,
            redirect: data.redirect,
        };
    }

    return { status: 0, message: error instanceof Error ? error.message : 'Something went wrong.', errors: {} };
}
