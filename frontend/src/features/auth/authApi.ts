import type { Done } from '@/features/api';
import type { ScreenArg } from '@/features/screens/screensSlice';
import { get, send } from '@/lib/http';

/** Fortify's endpoints (backend config/fortify.php: prefix api/auth). */
export const authApi = {
    login: (body: { email: string; password: string; remember?: boolean }) =>
        send<Done>('post', '/api/auth/login', body, { quiet: true, skipRedirect: true }),
    /** With the address of this device, when it gets notifications. */
    logout: (pushEndpoint?: string) =>
        send<void>('post', '/api/auth/logout', { push_endpoint: pushEndpoint }, { skipRedirect: true }),
    forgotPassword: (body: { email: string }) =>
        send<{ message: string }>('post', '/api/auth/forgot-password', body, { quiet: true }),
    resetPassword: (body: { token: string; email: string; password: string; password_confirmation: string }) =>
        send<{ message: string }>('post', '/api/auth/reset-password', body, { quiet: true }),
    resendVerification: () => send<void>('post', '/api/auth/email/verification-notification'),
    confirmPassword: (body: { password: string }) =>
        send<void>('post', '/api/auth/user/confirm-password', body, { quiet: true }),

    getApply: () => get<Record<string, unknown>>('/api/apply'),
    apply: (body: Record<string, unknown>) =>
        send<Done>('post', '/api/apply', body, { quiet: true, skipRedirect: true }),
    getInvitation: (arg: ScreenArg) => get<Record<string, unknown>>(`/api/invitations/${arg.params.token}`),
    acceptInvitation: ({
        token,
        ...body
    }: {
        token: string;
        name: string;
        password: string;
        password_confirmation: string;
    }) => send<Done>('post', `/api/invitations/${token}`, body, { quiet: true, skipRedirect: true }),
};
