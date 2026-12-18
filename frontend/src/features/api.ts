import { createAppAsyncThunk } from '@/app/createAppAsyncThunk';
import { toApiError } from '@/lib/api-error';
import { reloadScreen } from '@/features/screens/screenThunks';

type Options = {
    /**
     * After success, load the data of the current screen again (what Inertia's
     * back() did). Skipped when the API sends the app to another screen.
     */
    reload?: boolean;
};

/**
 * One API function → one thunk. The thunk resolves with the JSON of the API, or
 * rejects with an ApiError (message + field errors) through rejectWithValue.
 *
 *   export const removeAddress = createApiThunk('account/removeAddress', accountApi.removeAddress, { reload: true });
 */
export function createApiThunk<Returned, Arg = void>(
    type: string,
    call: (arg: Arg) => Promise<Returned>,
    options: Options = {},
) {
    return createAppAsyncThunk<Returned, Arg>(type, async (arg, { dispatch, rejectWithValue }) => {
        try {
            const result = await call(arg);
            const redirect = (result as { redirect?: string | null } | null)?.redirect;
            if (options.reload && !redirect) {
                await dispatch(reloadScreen());
            }

            return result;
        } catch (error) {
            return rejectWithValue(toApiError(error));
        }
    });
}

/** The answer of a change: { ok, redirect?, toast?, ...extra }. */
export type Done<Extra = object> = { ok: true; redirect?: string | null } & Extra;
