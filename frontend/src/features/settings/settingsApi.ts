import type { Done } from '@/features/api';
import { get, send } from '@/lib/http';

export const settingsApi = {
    getProfile: () => get<Record<string, unknown>>('/api/settings/profile'),
    /** 423 until the password was confirmed: the HTTP client opens /confirm-password. */
    getSecurity: () => get<Record<string, unknown>>('/api/settings/security'),
    /** A new email address needs current_password. */
    updateProfile: (body: { name: string; email: string; current_password: string }) =>
        send<Done>('patch', '/api/settings/profile', body, { quiet: true }),
    updatePassword: (body: { current_password: string; password: string; password_confirmation: string }) =>
        send<Done>('put', '/api/settings/password', body, { quiet: true }),
};
