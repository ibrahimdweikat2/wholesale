import { createAppAsyncThunk } from '@/app/createAppAsyncThunk';
import { createApiThunk } from '@/features/api';
import { createScreenThunk } from '@/features/screens/screenThunks';
import { screensCleared } from '@/features/screens/screensSlice';
import { forgetDevice } from '@/features/session/forgetDevice';
import { fetchSession } from '@/features/session/sessionThunks';
import { toApiError } from '@/lib/api-error';
import { API_URL } from '@/lib/http';
import { afterSignIn, navigateTo } from '@/lib/navigation';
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
        // Read now: once the session is known, the router leaves this page.
        const wanted = new URLSearchParams(window.location.search).get('return');
        try {
            const result = await call(arg);
            // They came from the link in "Verify your email". It is an address of the API, which brings them back here.
            if (result.redirect?.startsWith(API_URL + '/')) {
                window.location.replace(result.redirect);

                return result;
            }
            dispatch(screensCleared());
            await dispatch(fetchSession());
            // In place of the form: Back leads to the page before it.
            navigateTo(afterSignIn(wanted, result.redirect ?? '/'), { replace: true });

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
        await authApi.logout();
    } finally {
        forgetDevice();
        dispatch(screensCleared());
        await dispatch(fetchSession());
        navigateTo('/');
    }
});

export const forgotPassword = createApiThunk('auth/forgotPassword', authApi.forgotPassword);
export const resetPassword = createApiThunk('auth/resetPassword', authApi.resetPassword);
export const resendVerification = createApiThunk('auth/resendVerification', authApi.resendVerification);
export const confirmPassword = createApiThunk('auth/confirmPassword', authApi.confirmPassword);
