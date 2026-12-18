import { configureStore } from '@reduxjs/toolkit';
import { screensReducer } from '@/features/screens/screensSlice';
import { sessionReducer } from '@/features/session/sessionSlice';

/**
 * - session: who is signed in, permissions, cart badge, theme (GET /api/session).
 * - screens: the data of each screen, loaded by its fetch thunk (features/<area>/<area>Thunks.ts).
 */
export const store = configureStore({
    reducer: {
        session: sessionReducer,
        screens: screensReducer,
    },
});

export type AppStore = typeof store;
export type RootState = ReturnType<typeof store.getState>;
export type AppDispatch = typeof store.dispatch;
