import { createAppAsyncThunk } from '@/app/createAppAsyncThunk';
import { resumePush } from '@/features/push/push';
import { createScreenThunk, reloadScreen } from '@/features/screens/screenThunks';
import { fetchSession } from '@/features/session/sessionThunks';
import { toApiError } from '@/lib/api-error';
import { settingsApi } from './settingsApi';

export const fetchProfile = createScreenThunk('profile', () => settingsApi.getProfile());
export const fetchSecurity = createScreenThunk('security', () => settingsApi.getSecurity());

/** Saves the profile, then refreshes the session (the header shows the name and the verified state). */
export const updateProfile = createAppAsyncThunk(
    'settings/updateProfile',
    async (body: { name: string; email: string; current_password: string }, { dispatch, rejectWithValue }) => {
        try {
            const result = await settingsApi.updateProfile(body);
            await Promise.all([dispatch(fetchSession()), dispatch(reloadScreen())]);

            return result;
        } catch (error) {
            return rejectWithValue(toApiError(error));
        }
    },
);

/** A new password ends the notifications on every device (backend User::booted()). This one is still signed in. */
export const updatePassword = createAppAsyncThunk(
    'settings/updatePassword',
    async (body: Parameters<typeof settingsApi.updatePassword>[0], { getState, rejectWithValue }) => {
        try {
            const result = await settingsApi.updatePassword(body);
            void resumePush(getState().session.data, true).catch(() => undefined);

            return result;
        } catch (error) {
            return rejectWithValue(toApiError(error));
        }
    },
);
