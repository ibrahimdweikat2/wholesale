import type { CSSProperties } from 'react';
import { useInView } from '@/hooks/use-in-view';

/**
 * CSS background photos (hero previews) are fetched as soon as
 * they are styled, so set the url only once the element is near the screen.
 */
export function useLazyBackground<T extends HTMLElement>(url: string | null | undefined) {
    const [ref, inView] = useInView<T>();
    const style: CSSProperties = url && inView ? { backgroundImage: `url(${url})` } : {};

    return [ref, style] as const;
}
