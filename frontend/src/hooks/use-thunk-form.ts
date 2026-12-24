import type { AsyncThunkAction } from '@reduxjs/toolkit';
import { useCallback, useRef, useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import type { ApiError } from '@/lib/api-error';

type Errors<T> = Partial<Record<keyof T | (string & {}), string>>;

type SubmitOptions<R> = {
    onSuccess?: (result: R) => void;
    onError?: (error: ApiError) => void;
    onFinish?: () => void;
    /** The saved values become the new starting point, so the form no longer counts as changed. */
    keep?: boolean;
};

/**
 * Form state for a screen. Submitting dispatches a thunk with the form data; a
 * 422 from Laravel fills `errors` (first message per field) from rejectWithValue.
 *
 *   const form = useThunkForm({ name: '', email: '' });
 *   form.submit(inviteMember, { onSuccess: () => form.reset() });
 *
 * `unsaved`: values to continue with, when they are not the saved ones.
 */
export function useThunkForm<T extends Record<string, unknown>>(initial: T, unsaved?: () => T | undefined) {
    const dispatch = useAppDispatch();
    const initialRef = useRef(initial);
    const [data, setDataState] = useState<T>(() => unsaved?.() ?? initial);
    const [errors, setErrors] = useState<Errors<T>>({});
    const [processing, setProcessing] = useState(false);
    const [recentlySuccessful, setRecentlySuccessful] = useState(false);

    function setData(values: Partial<T> | ((prev: T) => T)): void;
    function setData<K extends keyof T>(key: K, value: T[K]): void;
    function setData<K extends keyof T>(keyOrValues: K | Partial<T> | ((prev: T) => T), value?: T[K]): void {
        if (typeof keyOrValues === 'function') {
            setDataState(keyOrValues as (prev: T) => T);
        } else if (typeof keyOrValues === 'object') {
            setDataState((prev) => ({ ...prev, ...keyOrValues }));
        } else {
            setDataState((prev) => ({ ...prev, [keyOrValues]: value }));
        }
    }

    const reset = useCallback((...fields: (keyof T)[]) => {
        if (fields.length === 0) {
            setDataState(initialRef.current);
        } else {
            setDataState((prev) => {
                const next = { ...prev };
                fields.forEach((f) => (next[f] = initialRef.current[f]));

                return next;
            });
        }
    }, []);

    const clearErrors = useCallback((...fields: string[]) => {
        setErrors((prev) => {
            if (fields.length === 0) {
                return {};
            }
            const next = { ...prev };
            fields.forEach((f) => delete next[f]);

            return next;
        });
    }, []);

    const setError = useCallback(
        (field: string, message: string) => setErrors((prev) => ({ ...prev, [field]: message })),
        [],
    );

    async function submit<R, A = T>(
        makeAction: (arg: A) => AsyncThunkAction<R, A, { rejectValue: ApiError }>,
        options: SubmitOptions<R> & { transform?: (data: T) => A } = {},
    ): Promise<R | undefined> {
        setProcessing(true);
        setRecentlySuccessful(false);
        try {
            const arg = options.transform ? options.transform(data) : (data as unknown as A);
            const result = await dispatch(makeAction(arg));
            const action = result as { payload?: unknown; error?: unknown; meta?: { requestStatus?: string } };
            if (action.meta?.requestStatus === 'fulfilled') {
                setErrors({});
                if (options.keep) {
                    initialRef.current = data;
                }
                setRecentlySuccessful(true);
                window.setTimeout(() => setRecentlySuccessful(false), 2000);
                options.onSuccess?.(action.payload as R);

                return action.payload as R;
            }
            const error = (action.payload as ApiError | undefined) ?? {
                status: 0,
                message: 'Something went wrong.',
                errors: {},
            };
            setErrors(error.errors as Errors<T>);
            options.onError?.(error);

            return undefined;
        } finally {
            setProcessing(false);
            options.onFinish?.();
        }
    }

    // Unsaved changes compared with the values the form started with.
    const isDirty = JSON.stringify(data) !== JSON.stringify(initialRef.current);

    return { data, setData, errors, setError, clearErrors, processing, recentlySuccessful, isDirty, reset, submit };
}
