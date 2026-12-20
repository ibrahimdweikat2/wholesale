import { createSlice } from '@reduxjs/toolkit';
import type { PayloadAction, UnknownAction } from '@reduxjs/toolkit';
import type { ApiError } from '@/lib/api-error';

/** What a screen fetch thunk is called with: where the browser is. */
export type ScreenArg = {
    key: string;
    path: string;
    search: string;
    params: Record<string, string | undefined>;
    /** Keep the mounted page (its local state) when the new data arrives: filters, tabs, selection. */
    preserveState?: boolean;
    /** A live update (refreshScreen): nobody asked for it, so the page shows no progress and no error. */
    background?: boolean;
};

export type ScreenEntry = {
    status: 'loading' | 'ready' | 'failed';
    /** Path + search of the data in `data`. */
    loadedFor: string | null;
    data: unknown;
    error: ApiError | null;
    /** Goes up on each load without preserveState, so the page mounts fresh (like an Inertia visit). */
    version: number;
    requestId: string | null;
};

type ScreensState = {
    current: ScreenArg | null;
    byKey: Record<string, ScreenEntry>;
};

const initialState: ScreensState = { current: null, byKey: {} };

type ThunkMeta = { requestId: string; arg: ScreenArg };
type LoadAction = UnknownAction & { meta: ThunkMeta; payload?: unknown };

const isLoad =
    (suffix: 'pending' | 'fulfilled' | 'rejected') =>
    (action: UnknownAction): action is LoadAction =>
        action.type.startsWith('screens/load/') && action.type.endsWith('/' + suffix);

const where = (arg: ScreenArg) => arg.path + arg.search;

/** A screen answered with {"ok": true, "redirect": "/…"} instead of its data (e.g. /account for approved stores). */
const isRedirect = (payload: unknown): boolean =>
    !!payload &&
    typeof payload === 'object' &&
    'redirect' in payload &&
    'ok' in payload &&
    Object.keys(payload).length <= 3;

const screensSlice = createSlice({
    name: 'screens',
    initialState,
    reducers: {
        /** Signing out drops every screen that may hold private data. */
        screensCleared: () => initialState,
        /** reloadScreen() keeps showing this item, also when a newer one is on top of the list now. */
        currentSearchChanged: (state, action: PayloadAction<string>) => {
            if (state.current) {
                state.current.search = action.payload;
            }
        },
        screenDataPatched: (state, action: PayloadAction<{ key: string; data: Record<string, unknown> }>) => {
            const entry = state.byKey[action.payload.key];
            if (entry && entry.data && typeof entry.data === 'object') {
                entry.data = { ...(entry.data as object), ...action.payload.data };
            }
        },
    },
    extraReducers: (builder) => {
        builder
            .addMatcher(isLoad('pending'), (state, action) => {
                const { arg, requestId } = action.meta;
                const entry = state.byKey[arg.key];
                if (arg.background) {
                    if (entry) {
                        entry.requestId = requestId;
                    }

                    return;
                }
                state.current = { ...arg, preserveState: false };
                if (entry) {
                    entry.status = 'loading';
                    entry.requestId = requestId;
                    entry.error = null;
                } else {
                    state.byKey[arg.key] = {
                        status: 'loading',
                        loadedFor: null,
                        data: null,
                        error: null,
                        version: 0,
                        requestId,
                    };
                }
            })
            .addMatcher(isLoad('fulfilled'), (state, action) => {
                const entry = state.byKey[action.meta.arg.key];
                if (!entry || entry.requestId !== action.meta.requestId) {
                    return; // an older request finished after a newer one started
                }
                if (isRedirect(action.payload)) {
                    return; // the API sent the app to another screen; keep the skeleton until it opens
                }
                entry.status = 'ready';
                entry.data = action.payload;
                entry.loadedFor = where(action.meta.arg);
                if (!action.meta.arg.preserveState) {
                    entry.version += 1;
                }
            })
            .addMatcher(isLoad('rejected'), (state, action) => {
                const entry = state.byKey[action.meta.arg.key];
                if (!entry || entry.requestId !== action.meta.requestId || action.meta.arg.background) {
                    return;
                }
                entry.status = 'failed';
                entry.error = (action.payload as ApiError | undefined) ?? {
                    status: 0,
                    message: 'Something went wrong.',
                    errors: {},
                };
            });
    },
});

export const { screensCleared, currentSearchChanged, screenDataPatched } = screensSlice.actions;
export const screensReducer = screensSlice.reducer;
