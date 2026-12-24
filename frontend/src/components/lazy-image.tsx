import type { ImgHTMLAttributes } from 'react';
import { createContext, useContext, useState } from 'react';
import { useInView } from '@/hooks/use-in-view';
import { cn } from '@/lib/utils';

/** 1×1 transparent GIF: keeps the <img> box (and its skeleton) until the real file is requested. */
const BLANK = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

/** True inside a swiper that is near the screen: its photos load before their slide comes in. */
export const NearContext = createContext(false);

type Props = Omit<ImgHTMLAttributes<HTMLImageElement>, 'loading'> & {
    /** Above the fold (hero, main product photo): request now, with high priority. */
    priority?: boolean;
};

/**
 * An image that is only downloaded when it comes near the screen (scrolling,
 * tabs, sliders). Until it has loaded, its box pulses like a skeleton.
 */
export function LazyImage({ src, priority = false, className, onLoad, onError, ...rest }: Props) {
    const [ref, inView] = useInView<HTMLImageElement>(priority);
    const [loadedSrc, setLoadedSrc] = useState<string | null>(null);
    const near = useContext(NearContext);
    const requested = (inView || near) && !!src;
    const loaded = !!src && loadedSrc === src;

    return (
        <img
            ref={ref}
            src={requested ? src : BLANK}
            loading={priority || near ? 'eager' : 'lazy'}
            decoding="async"
            fetchPriority={priority ? 'high' : 'auto'}
            className={cn(className, !loaded && 'animate-pulse bg-surface')}
            onLoad={(e) => {
                if (requested && e.currentTarget.src !== BLANK) {
                    setLoadedSrc(src);
                    onLoad?.(e);
                }
            }}
            onError={(e) => {
                if (requested && e.currentTarget.src !== BLANK) {
                    setLoadedSrc(src); // stop pulsing; the alt text shows
                    onError?.(e);
                }
            }}
            {...rest}
        />
    );
}
