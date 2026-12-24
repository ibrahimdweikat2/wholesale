import { createApiThunk } from '@/features/api';
import { applyTheme, rememberShell } from './rememberedShell';
import { sessionApi } from './sessionApi';
import { triedColors } from './tryColors';

export const fetchSession = createApiThunk('session/fetch', async () => {
    const session = await sessionApi.getSession();
    rememberShell(session);
    applyTheme(triedColors()?.vars ?? session.theme.vars);

    return session;
});

export const fetchAdminCounts = createApiThunk('session/fetchAdminCounts', () => sessionApi.getAdminCounts());
