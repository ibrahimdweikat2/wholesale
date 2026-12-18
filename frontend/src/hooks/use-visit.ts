import { useCallback } from 'react';
import { useNavigate } from 'react-router';
import { buildUrl } from '@/lib/navigation';

/**
 * Open a screen with query parameters (filters, tabs, selection). With
 * preserveState the page stays mounted while its new data loads.
 */
export function useVisit() {
    const navigate = useNavigate();

    return useCallback(
        (
            path: string,
            query?: Record<string, unknown>,
            options: { preserveState?: boolean; replace?: boolean } = {},
        ) => {
            void navigate(buildUrl(path, query), {
                replace: options.replace,
                state: { preserveState: !!options.preserveState },
            });
        },
        [navigate],
    );
}
