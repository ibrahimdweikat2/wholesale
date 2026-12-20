import { createAppAsyncThunk } from '@/app/createAppAsyncThunk';
import { createApiThunk } from '@/features/api';
import { pushEndpoint, resumePush } from '@/features/push/push';
import { createScreenThunk } from '@/features/screens/screenThunks';
import { screensCleared } from '@/features/screens/screensSlice';
import { fetchSession } from '@/features/session/sessionThunks';
import { toApiError } from '@/lib/api-error';
import { navigateTo } from '@/lib/navigation';
import { authApi } from './authApi';

export const fetchApply = createScreenThunk('apply', () => authApi.getApply());
export const fetchInvitation = createScreenThunk('invitation', (arg) => authApi.getInvitation(arg));

/**
 * Signing in, applying and accepting an invitation start a new session. Its new
 * CSRF token arrives as the XSRF-TOKEN cookie of the same answer, so load the
 * session, then open the screen the API names.
 */
function startSession<Arg>(type: string, call: (arg: Arg) => Promise<{ redirect?: string | null }>) {
    return createAppAsyncThunk(type, async (arg: Arg, { dispatch, rejectWithValue }) => {
        try {
            const result = await call(arg);
            dispatch(screensCleared());
            const session = await dispatch(fetchSession());
            if (fetchSession.fulfilled.match(session)) {
                void resumePush(session.payload, true).catch(() => undefined);
            }
            navigateTo(result.redirect ?? '/');

            return result;
        } catch (error) {
            return rejectWithValue(toApiError(error));
        }
    });
}

export const login = startSession('auth/login', authApi.login);
export const apply = startSession('auth/apply', authApi.apply);
export const acceptInvitation = startSession('auth/acceptInvitation', authApi.acceptInvitation);

export const logout = createAppAsyncThunk('auth/logout', async (_: void, { dispatch }) => {
    try {
        await authApi.logout(await pushEndpoint().catch(() => undefined));
    } finally {
        dispatch(screensCleared());
        await dispatch(fetchSession());
        navigateTo('/');
    }
});

export const forgotPassword = createApiThunk('auth/forgotPassword', authApi.forgotPassword);
export const resetPassword = createApiThunk('auth/resetPassword', authApi.resetPassword);
export const resendVerification = createApiThunk('auth/resendVerification', authApi.resendVerification);
export const confirmPassword = createApiThunk('auth/confirmPassword', authApi.confirmPassword);
