import { createAppAsyncThunk } from '@/app/createAppAsyncThunk';
import { createApiThunk } from '@/features/api';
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

export const updatePassword = createApiThunk('settings/updatePassword', settingsApi.updatePassword);
