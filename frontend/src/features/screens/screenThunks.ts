import type { AsyncThunk } from '@reduxjs/toolkit';
import { createAppAsyncThunk } from '@/app/createAppAsyncThunk';
import { toApiError } from '@/lib/api-error';
import type { ApiError } from '@/lib/api-error';
import { withSignal } from '@/lib/http';
import type { AppDispatch, RootState } from '@/app/store';
import { currentSearchChanged } from './screensSlice';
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
                return await withSignal(signal, () => load(arg), arg.background);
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

/**
 * The screens that follow changes by themselves (hooks/use-live-admin.ts), and the field that names the item they
 * have open. They open the newest item on their own, so a refresh asks for the open one: otherwise a new order
 * would take its place, under the hands of somebody who types a tracking number or is about to press a button.
 */
const LIVE: Record<string, { item?: string; stay?: boolean }> = {
    'admin/overview': {},
    'admin/payments': {},
    'admin/orders': { item: 'number', stay: true },
    'admin/customers': { item: 'id', stay: true },
    // After a decision the next application opens, as before.
    'admin/applications': { item: 'id' },
};

/** Load the open screen again because something changed elsewhere. The page and what was typed stay. */
export const refreshScreen = createAppAsyncThunk('screens/refresh', async (_: void, { dispatch, getState }) => {
    // Somebody is opening this screen or just changed something: let that finish first.
    for (let wait = 0; wait < 40; wait++) {
        const { current, byKey } = getState().screens;
        const live = current ? LIVE[current.key] : undefined;
        const entry = current ? byKey[current.key] : undefined;
        if (!current || !live || entry?.status === 'failed') {
            return;
        }
        if (entry?.status === 'ready') {
            const query = new URLSearchParams(current.search);
            const open = live.item
                ? (entry.data as { selected?: Record<string, unknown> | null }).selected?.[live.item]
                : undefined;
            if (open !== undefined) {
                query.set('selected', String(open));
            }
            const search = query.size > 0 ? `?${query}` : '';
            if (live.stay) {
                dispatch(currentSearchChanged(search));
            }
            await dispatch(registry.get(current.key)!({ ...current, search, preserveState: true, background: true }));

            return;
        }
        await new Promise((done) => setTimeout(done, 250));
    }
});

/** The API path of a screen: the same path under /api, with the browser's query string. */
export function apiPath(arg: ScreenArg, path?: string): string {
    return '/api' + (path ?? arg.path) + arg.search;
}
