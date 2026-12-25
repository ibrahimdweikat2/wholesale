import { get } from '@/lib/http';
import type { AdminCounts, SessionData } from '@/types';

export const sessionApi = {
    getSession: () => get<SessionData>('/api/session'),
    // Sidebar badges: never toast or redirect (they also load while signing out).
    getAdminCounts: () => get<AdminCounts>('/api/admin/counts', { silent: true, skipRedirect: true }),
};
