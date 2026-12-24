import type { DragEvent, FocusEvent, MouseEvent, PointerEvent as ReactPointerEvent } from 'react';
import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { whenVisible } from '@/lib/in-view';

/** Milliseconds between two moves by itself. */
const EVERY = 6000;
/** How firmly a slide is pulled to its place: it starts softly, half way after 0.3 s, and glides out for about a second. */
const PULL = 5.5;

/** People who asked their device for less motion: nothing moves by itself, and a move is a cut. */
const calm = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const mod = (a: number, n: number) => ((a % n) + n) % n;

/**
 * Posters, photos and categories on the home page. One number says where the row is, counted in slides, and one spring
 * moves it, so the circles, the arrows, a drag, a finger and the clock all move it in the same way. The row has no
 * beginning and no end: a slide that left on one side comes back on the other, so it goes both ways from the start.
 *
 * It goes on by itself every 6 seconds, and waits while someone uses it, while the tab is hidden and while the category
 * menu is open. It has no pause button: the owner does not want one.
 *
 * `auto` false: it never moves by itself. `firstWait`: milliseconds before the first move, so two swipers on a page do
 * not move together. `single`: it stops at every slide, for rows with arrows; else it moves view by view.
 */
export function useSwiper(count: number, { auto = true, firstWait = EVERY, single = false } = {}) {
    const track = useRef<HTMLUListElement>(null);
    const [pages, setPages] = useState(1);
    const [page, setPage] = useState(0);
    /** The row is near the screen: load the photos of every slide, so none comes in empty. */
    const [near, setNear] = useState(false);
    const at = useRef({ pos: 0, speed: 0, target: 0, frame: 0 });
    const size = useRef({ step: 1, perView: 1, pages: 1, loops: false, last: 0 });
    const due = useRef(0);
    const busy = useRef(false);
    const moved = useRef(0);
    const wheel = useRef(0);

    const paint = useCallback(() => {
        const row = track.current;
        const { step, loops } = size.current;
        const { pos, frame } = at.current;
        if (!row) {
            return;
        }
        const x = -pos * step;
        // At rest on whole pixels: sharp letters.
        row.style.transform = x ? `translate3d(${frame ? x : Math.round(x)}px, 0, 0)` : '';
        const n = row.children.length;
        for (let i = 0; i < n; i++) {
            const turns = loops ? Math.floor((pos - 1 - i) / n) + 1 : 0;
            const shift = turns ? `translateX(${turns * n * step}px)` : '';
            const slide = row.children[i] as HTMLElement;
            if (slide.style.transform !== shift) {
                slide.style.transform = shift;
            }
        }
    }, []);

    /** The view of the circles that a place belongs to. */
    const viewOf = useCallback((place: number) => {
        const { perView, pages: views, loops, last } = size.current;

        return !loops && views > 1 && place >= last - 0.01
            ? views - 1
            : Math.floor(mod(place, track.current?.children.length ?? 1) / perView);
    }, []);

    /** Where view `to` starts, seen from `place`. -1 is the last view of the lap before, `pages` the first of the next. */
    const startOf = useCallback((to: number, place: number) => {
        const n = track.current?.children.length ?? 1;
        const { perView, pages: views, loops, last } = size.current;
        const lap = Math.floor(place / n) * n;
        if (!loops) {
            return Math.min(mod(to, views) * perView, last);
        }

        return to < 0 ? lap - n + (views - 1) * perView : to >= views ? lap + n : lap + to * perView;
    }, []);

    const halt = useCallback(() => {
        cancelAnimationFrame(at.current.frame);
        at.current.frame = 0;
    }, []);

    const glide = useCallback(
        (target: number, speed = at.current.frame ? at.current.speed : 0) => {
            const { step, loops } = size.current;
            const n = track.current?.children.length ?? 1;
            const a = at.current;
            halt();
            a.target = target;
            setPage(viewOf(target));

            const rest = () => {
                halt();
                const lap = loops ? Math.floor(a.target / n) * n : 0;
                a.target -= lap;
                a.pos = a.target;
                a.speed = 0;
                paint();
            };
            const away = a.pos - target;
            if (calm() || Math.abs(away) * step < 0.5) {
                rest();

                return;
            }
            // A critically damped spring: it never swings past its place.
            const v = Math.max(-PULL * Math.abs(away), Math.min(PULL * Math.abs(away), speed));
            const push = v + PULL * away;
            let time = 0;
            let before = performance.now();
            const next = (now: number) => {
                // After a hiccup of the page it goes on from where it was, without a jump.
                time += Math.min(0.05, Math.max(0, now - before) / 1000);
                before = now;
                const fade = Math.exp(-PULL * time);
                a.pos = target + (away + push * time) * fade;
                a.speed = (push - PULL * (away + push * time)) * fade;
                if (Math.abs(a.pos - target) * step < 0.4 && Math.abs(a.speed) * step < 6) {
                    rest();

                    return;
                }
                a.frame = requestAnimationFrame(next);
                paint();
            };
            a.frame = requestAnimationFrame(next);
        },
        [halt, paint, viewOf],
    );

    const measure = useCallback(() => {
        const row = track.current;
        const slides = row?.children as HTMLCollectionOf<HTMLElement> | undefined;
        if (!row?.clientWidth || !slides?.length) {
            return;
        }
        const n = slides.length;
        const step = n > 1 ? slides[1].offsetLeft - slides[0].offsetLeft : row.clientWidth;
        const perView = Math.max(1, Math.round(row.clientWidth / step));
        const views = n > perView ? Math.ceil(n / perView) : 1;
        const inView = row.clientWidth / step;
        const old = size.current;
        size.current = {
            step,
            perView,
            pages: views,
            // One slide more than fits: the one that leaves can come back outside the view.
            loops: views > 1 && n - 1 >= inView - 0.1,
            last: Math.max(0, n - inView),
        };
        setPages(views);
        if (old.step !== step || old.perView !== perView || old.pages !== views) {
            const slide = mod(Math.round(at.current.target), n);
            halt();
            at.current.target = views < 2 ? 0 : single ? slide : Math.floor(slide / perView) * perView;
            at.current.pos = at.current.target;
            setPage(Math.floor(at.current.target / perView));
        }
        paint();
    }, [halt, paint, single]);

    /** To a view of the circles. */
    const go = useCallback(
        (to: number) => {
            due.current = Date.now() + EVERY;
            glide(startOf(to, at.current.target));
        },
        [glide, startOf],
    );

    /** One view back (-1) or on (1). A row with arrows moves only as far as there is something new. */
    const turn = useCallback(
        (way: 1 | -1, speed?: number) => {
            const n = track.current?.children.length ?? 1;
            const { perView, loops } = size.current;
            const { target } = at.current;
            due.current = Date.now() + EVERY;
            glide(
                single && loops
                    ? Math.round(target) + way * Math.max(1, Math.min(perView, n - perView))
                    : startOf(viewOf(target) + way, target),
                speed,
            );
        },
        [glide, startOf, viewOf, single],
    );

    useLayoutEffect(() => {
        measure();
        const watch = new ResizeObserver(measure);
        if (track.current) {
            watch.observe(track.current);
        }

        return () => {
            watch.disconnect();
            halt();
        };
    }, [measure, halt, count]);

    useEffect(() => {
        let wait = 0;
        // The photos in view go first.
        const stop =
            track.current && whenVisible(track.current, () => (wait = window.setTimeout(() => setNear(true), 700)));

        return () => {
            stop?.();
            window.clearTimeout(wait);
        };
    }, []);

    useEffect(() => {
        due.current = Date.now() + firstWait;
    }, [firstWait]);

    useEffect(() => {
        if (!auto || pages < 2) {
            return;
        }
        const clock = window.setInterval(() => {
            const menuOpen = document.querySelector('.category-button[aria-expanded="true"]');
            if (!busy.current && !menuOpen && !document.hidden && !calm() && Date.now() >= due.current) {
                turn(1);
            }
        }, 250);

        return () => window.clearInterval(clock);
    }, [auto, pages, turn]);

    // Two fingers sideways on a touchpad. React listens passively, so this listener is our own.
    useEffect(() => {
        const box = track.current?.parentElement;
        const roll = (e: WheelEvent) => {
            if (Math.abs(e.deltaX) <= Math.abs(e.deltaY) || size.current.pages < 2) {
                return;
            }
            e.preventDefault();
            const { step, loops, last } = size.current;
            halt();
            const pos = at.current.pos + e.deltaX / step;
            at.current.pos = loops ? pos : Math.max(0, Math.min(last, pos));
            paint();
            due.current = Date.now() + EVERY;
            window.clearTimeout(wheel.current);
            wheel.current = window.setTimeout(() => {
                const { pos } = at.current;
                const view = viewOf(pos);
                const stops = [view, view + 1].map((v) => startOf(v, pos));
                glide(
                    single
                        ? Math.round(pos)
                        : Math.abs(stops[0] - pos) <= Math.abs(stops[1] - pos)
                          ? stops[0]
                          : stops[1],
                );
            }, 140);
        };
        box?.addEventListener('wheel', roll, { passive: false });

        return () => {
            box?.removeEventListener('wheel', roll);
            window.clearTimeout(wheel.current);
        };
    }, [glide, halt, paint, startOf, viewOf, single]);

    const onPointerDown = (e: ReactPointerEvent<HTMLDivElement>) => {
        if (e.button || !e.isPrimary || size.current.pages < 2) {
            return;
        }
        const box = e.currentTarget;
        const { clientX: startX, pointerId } = e;
        const { step, loops, last } = size.current;
        const home = at.current.target;
        const from = at.current.pos;
        const trail: [number, number][] = [[performance.now(), startX]];
        moved.current = 0;
        busy.current = true;
        halt();

        const drag = (m: PointerEvent) => {
            if (m.pointerId !== pointerId) {
                return;
            }
            moved.current = m.clientX - startX;
            if (Math.abs(moved.current) > 6) {
                if (!box.hasPointerCapture(pointerId)) {
                    box.setPointerCapture(pointerId);
                }
                box.classList.add('held');
                let pos = from - moved.current / step;
                if (!loops) {
                    // Past an end it gives way only a little.
                    pos = pos < 0 ? pos / 3 : pos > last ? last + (pos - last) / 3 : pos;
                }
                at.current.pos = pos;
                paint();
            }
            trail.push([performance.now(), m.clientX]);
            while (trail.length > 2 && performance.now() - trail[0][0] > 90) {
                trail.shift();
            }
        };
        const up = (u: PointerEvent) => {
            if (u.pointerId !== pointerId) {
                return;
            }
            window.removeEventListener('pointermove', drag);
            window.removeEventListener('pointerup', up);
            window.removeEventListener('pointercancel', up);
            box.classList.remove('held');
            busy.current = false;
            due.current = Date.now() + EVERY;
            const [t, x] = trail[0];
            const speed =
                u.type === 'pointerup' ? -(u.clientX - x) / step / Math.max(0.016, (performance.now() - t) / 1000) : 0;
            const fast = Math.abs(speed) * step > 400;
            const way = moved.current < 0 ? 1 : -1;
            // Thrown back to where it came from, or hardly moved: it goes home.
            const back = fast ? speed * way < 0 : Math.abs(moved.current) <= 40;
            if (Math.abs(moved.current) <= 6 || back) {
                glide(home, speed);
            } else if (single && loops) {
                const to = Math.round(at.current.pos + speed * 0.16);
                glide(way > 0 ? Math.max(to, Math.floor(from) + 1) : Math.min(to, Math.ceil(from) - 1), speed);
            } else if (!loops && (way > 0 ? home >= last - 0.1 : home <= 0)) {
                glide(home);
            } else {
                turn(way, speed);
            }
            // The click that ends a drag comes right after this.
            window.setTimeout(() => (moved.current = 0), 60);
        };
        window.addEventListener('pointermove', drag);
        window.addEventListener('pointerup', up);
        window.addEventListener('pointercancel', up);
    };

    return {
        page,
        pages,
        near,
        go,
        turn: (way: 1 | -1) => turn(way),
        /** For the box around the row and its circles. */
        frame: {
            onPointerMove: () => {
                due.current = Math.max(due.current, Date.now() + 2000);
            },
            onFocus: (e: FocusEvent) => {
                busy.current = busy.current || e.target.matches(':focus-visible');
            },
            onBlur: () => {
                busy.current = false;
            },
        },
        /** For the window the row moves in. */
        view: {
            onPointerDown,
            onDragStart: (e: DragEvent) => e.preventDefault(),
            // The end of a drag is not a click on the link under the mouse.
            onClickCapture: (e: MouseEvent) => {
                if (Math.abs(moved.current) > 6) {
                    e.preventDefault();
                    e.stopPropagation();
                }
            },
            // The keyboard reached a slide outside the view: bring it in.
            onFocus: (e: FocusEvent) => {
                const slides = [...(track.current?.children ?? [])];
                const i = slides.findIndex((slide) => slide.contains(e.target));
                const { perView, loops, last } = size.current;
                const place = mod(i - at.current.target, slides.length);
                if (i < 0 || !e.target.matches(':focus-visible') || (loops && place < perView)) {
                    return;
                }
                const to = single ? i : Math.floor(i / perView) * perView;
                const lap = loops ? Math.round((at.current.target - to) / slides.length) * slides.length : 0;
                glide(loops ? to + lap : Math.min(to, last));
            },
        },
        track,
    };
}
