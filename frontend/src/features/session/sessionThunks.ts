import { createApiThunk } from '@/features/api';
import { rememberShell } from './rememberedShell';
import { sessionApi } from './sessionApi';

export const fetchSession = createApiThunk('session/fetch', async () => {
    const session = await sessionApi.getSession();
    rememberShell(session);

    return session;
});

export const fetchAdminCounts = createApiThunk('session/fetchAdminCounts', () => sessionApi.getAdminCounts());
