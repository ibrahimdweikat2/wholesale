import { useSearchParams } from 'react-router';

/**
 * What a list of the back office has open: ?edit=new or ?edit=3. It is a part of the
 * address, so the back button of the browser closes the form.
 */
export function useEditing<T extends { id: number }>(rows: T[]): T | 'new' | null {
    const [params] = useSearchParams();
    const id = params.get('edit');

    return id === 'new' ? 'new' : (rows.find((r) => String(r.id) === id) ?? null);
}
