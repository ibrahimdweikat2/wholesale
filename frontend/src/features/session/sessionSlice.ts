import { createSlice } from '@reduxjs/toolkit';
import type { UnknownAction } from '@reduxjs/toolkit';
import type { RootState } from '@/app/store';
import type { AdminCounts, SessionData, SharedProps } from '@/types';
import { rememberedShell } from './rememberedShell';
import { fetchAdminCounts, fetchSession } from './sessionThunks';

type SessionState = {
    status: 'idle' | 'loading' | 'ready' | 'failed';
    data: SessionData;
    adminCounts: AdminCounts | null;
};

const guest: SessionData = {
    name: 'AMANA',
    auth: { user: null },
    can: { seePrices: false, order: false, staff: false, admin: false, superAdmin: false, packingOnly: false },
    cartCount: 0,
    cartQty: {},
    cartTotal: null,
    cartShipsFree: false,
    ...rememberedShell(),
    passwordRules: '',
};

const initialState: SessionState = { status: 'idle', data: guest, adminCounts: null };

type CartPayload = {
    cartCount: number;
    cartQty: Record<string, number> | object;
    cartTotal: number | null;
    cartShipsFree?: boolean;
};

/** Cart changes answer with the new badge and quantities (backend Controller::cartDone()). */
function carriesCart(action: UnknownAction): action is UnknownAction & { payload: CartPayload } {
    const payload = (action as { payload?: unknown }).payload;

    return (
        action.type.endsWith('/fulfilled') &&
        !!payload &&
        typeof payload === 'object' &&
        'cartCount' in payload &&
        'cartQty' in payload &&
        !action.type.startsWith('session/')
    );
}

const sessionSlice = createSlice({
    name: 'session',
    initialState,
    reducers: {
        /** The API answered 401: the session cookie is gone. */
        sessionEnded: (state) => {
            state.data = {
                ...state.data,
                auth: { user: null },
                can: guest.can,
                cartCount: 0,
                cartQty: {},
                cartTotal: null,
                cartShipsFree: false,
            };
            state.adminCounts = null;
        },
    },
    extraReducers: (builder) => {
        builder
            .addCase(fetchSession.pending, (state) => {
                if (state.status === 'idle') {
                    state.status = 'loading';
                }
            })
            .addCase(fetchSession.fulfilled, (state, action) => {
                state.status = 'ready';
                state.data = {
                    ...action.payload,
                    cartQty: Array.isArray(action.payload.cartQty) ? {} : action.payload.cartQty,
                };
                if (!action.payload.can.staff) {
                    state.adminCounts = null;
                }
            })
            .addCase(fetchSession.rejected, (state) => {
                state.status = state.status === 'ready' ? 'ready' : 'failed';
            })
            .addCase(fetchAdminCounts.fulfilled, (state, action) => {
                state.adminCounts = action.payload;
            })
            .addMatcher(carriesCart, (state, action) => {
                state.data.cartCount = action.payload.cartCount;
                state.data.cartTotal = action.payload.cartTotal ?? null;
                state.data.cartShipsFree = action.payload.cartShipsFree ?? false;
                state.data.cartQty = Array.isArray(action.payload.cartQty)
                    ? {}
                    : (action.payload.cartQty as Record<string, number>);
            });
    },
});

export const { sessionEnded } = sessionSlice.actions;
export const sessionReducer = sessionSlice.reducer;

export const selectSession = (state: RootState): SharedProps => ({
    ...state.session.data,
    adminCounts: state.session.adminCounts,
});
export const selectSessionStatus = (state: RootState) => state.session.status;
/** False until the first GET /api/session answered (or failed). */
export const selectSessionKnown = (state: RootState) =>
    state.session.status === 'ready' || state.session.status === 'failed';
