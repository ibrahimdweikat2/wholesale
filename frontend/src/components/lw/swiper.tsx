import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { NearContext } from '@/components/lazy-image';
import { useSwiper } from '@/hooks/use-swiper';
import { cn } from '@/lib/utils';

function Slides({ s, children }: { s: ReturnType<typeof useSwiper>; children: ReactNode[] }) {
    return (
        <div className={cn('swiper-view', s.pages > 1 && 'moves')} {...s.view}>
            <ul className="swiper-track" ref={s.track}>
                <NearContext value={s.near}>
                    {children.map((child, i) => (
                        <li key={i}>{child}</li>
                    ))}
                </NearContext>
            </ul>
        </div>
    );
}

/** A row of slides with circles in the middle under it: click one, drag, swipe, or let it move by itself. */
export function Swiper({
    label,
    slide,
    className,
    auto,
    firstWait,
    children,
}: {
    /** What it shows: "Offers". */
    label: string;
    /** One slide in words, for the circles: "offer". */
    slide: string;
    className?: string;
    /** False: it moves only when someone moves it. */
    auto?: boolean;
    firstWait?: number;
    children: ReactNode[];
}) {
    const s = useSwiper(children.length, { auto, firstWait });

    return (
        <section className={className} aria-roledescription="carousel" aria-label={label} {...s.frame}>
            <Slides s={s}>{children}</Slides>
            {s.pages > 1 && (
                <div className="swiper-dots">
                    {Array.from({ length: s.pages }, (_, i) => (
                        <button
                            key={i}
                            type="button"
                            className={cn('swiper-dot', i === s.page && 'on')}
                            aria-label={`Show ${slide} ${i + 1} of ${s.pages}`}
                            aria-current={i === s.page}
                            onClick={() => s.go(i)}
                        >
                            <i />
                        </button>
                    ))}
                </div>
            )}
        </section>
    );
}

/**
 * A row that only people move: with the button on each side, by dragging it with the mouse, or with a finger. After the
 * last slide comes the first one again, in both directions. The buttons go away when everything fits. How many slides
 * are in view is up to the `className`.
 */
export function ArrowSwiper({
    label,
    things,
    className,
    children,
}: {
    label: string;
    /** What it holds, for the buttons: "categories". */
    things: string;
    className?: string;
    children: ReactNode[];
}) {
    const s = useSwiper(children.length, { auto: false, single: true });

    return (
        <div className={cn('arrow-swiper', className)} role="group" aria-label={label}>
            {s.pages > 1 && (
                <button
                    type="button"
                    className="swiper-arrow back"
                    aria-label={`Previous ${things}`}
                    onClick={() => s.turn(-1)}
                >
                    <ChevronLeft size={28} aria-hidden />
                </button>
            )}
            <Slides s={s}>{children}</Slides>
            {s.pages > 1 && (
                <button
                    type="button"
                    className="swiper-arrow next"
                    aria-label={`Next ${things}`}
                    onClick={() => s.turn(1)}
                >
                    <ChevronRight size={28} aria-hidden />
                </button>
            )}
        </div>
    );
}
