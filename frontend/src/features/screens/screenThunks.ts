import type { AsyncThunk } from '@reduxjs/toolkit';
import { createAppAsyncThunk } from '@/app/createAppAsyncThunk';
import { toApiError } from '@/lib/api-error';
import type { ApiError } from '@/lib/api-error';
import { withSignal } from '@/lib/http';
import type { AppDispatch, RootState } from '@/app/store';
import type { ScreenArg } from './screensSlice';

type ThunkConfig = { state: RootState; dispatch: AppDispatch; rejectValue: ApiError };
export type ScreenThunk<Data = unknown> = AsyncThunk<Data, ScreenArg, ThunkConfig> & { key: string };

const registry = new Map<string, ScreenThunk>();

/**
 * The fetch thunk of one screen: GETs its data from the API and stores it in
 * state.screens.byKey[key]. Example:
 *
 *   export const fetchCart = createScreenThunk('cart', () => cartApi.getCart());
 */
export function createScreenThunk<Data>(key: string, load: (arg: ScreenArg) => Promise<Data>): ScreenThunk<Data> {
    const thunk = createAppAsyncThunk<Data, ScreenArg>(
        `screens/load/${key}`,
        async (arg, { rejectWithValue, signal }) => {
            try {
                // Leaving the screen aborts the thunk, which cancels its request (src/lib/http.ts withSignal).
                return await withSignal(signal, () => load(arg));
            } catch (error) {
                return rejectWithValue(toApiError(error));
            }
        },
    ) as ScreenThunk<Data>;
    thunk.key = key;
    registry.set(key, thunk as ScreenThunk);

    return thunk;
}

/**
 * Load the current screen again after a change (what Inertia did after back()).
 * The page stays mounted, so its local state (form fields, open panels) is kept,
 * as Inertia does for post, put, patch and delete visits. With fresh: true the page
 * starts over with the new data, for forms that edit what was just saved.
 */
export const reloadScreen = createAppAsyncThunk(
    'screens/reload',
    async (options: { fresh?: boolean } | void, { dispatch, getState }) => {
        const current = getState().screens.current;
        const thunk = current ? registry.get(current.key) : undefined;
        if (current && thunk) {
            await dispatch(thunk({ ...current, preserveState: !options?.fresh }));
        }
    },
);

/** The API path of a screen: the same path under /api, with the browser's query string. */
export function apiPath(arg: ScreenArg, path?: string): string {
    return '/api' + (path ?? arg.path) + arg.search;
}
