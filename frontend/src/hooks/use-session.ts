import { useMemo } from 'react';
import { useAppSelector } from '@/app/hooks';
import type { SharedProps } from '@/types';

/** What every screen shares: signed-in user, permissions, cart badge, theme, store rules. */
export function useSession(): SharedProps {
    const data = useAppSelector((s) => s.session.data);
    const adminCounts = useAppSelector((s) => s.session.adminCounts);

    return useMemo(() => ({ ...data, adminCounts }), [data, adminCounts]);
}

/** False until GET /api/session answered: layouts show skeletons where they depend on it. */
export function useSessionKnown(): boolean {
    return useAppSelector((s) => s.session.status === 'ready' || s.session.status === 'failed');
}
