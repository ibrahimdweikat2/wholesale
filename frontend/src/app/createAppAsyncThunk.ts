import { createAsyncThunk } from '@reduxjs/toolkit';
import type { ApiError } from '@/lib/api-error';
import type { AppDispatch, RootState } from './store';

/** createAsyncThunk with the app's state, dispatch and rejection types built in. */
export const createAppAsyncThunk = createAsyncThunk.withTypes<{
    state: RootState;
    dispatch: AppDispatch;
    rejectValue: ApiError;
}>();
