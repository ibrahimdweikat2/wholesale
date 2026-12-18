import type { CSSProperties, HTMLAttributes } from 'react';
import { createElement } from 'react';
import { useLazyBackground } from '@/hooks/use-lazy-background';

type Props = HTMLAttributes<HTMLElement> & { url: string | null | undefined; as?: 'div' | 'span' };

/** A box with a background photo that is fetched only when the box comes near the screen. */
export function LazyBg({ url, as = 'div', style, ...rest }: Props) {
    const [ref, background] = useLazyBackground<HTMLElement>(url);

    return createElement(as, { ref, style: { ...style, ...background } as CSSProperties, ...rest });
}
