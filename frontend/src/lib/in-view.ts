/**
 * One shared IntersectionObserver for every lazy image of the app. An element is
 * reported once, when it comes within MARGIN of the viewport (scrolling down, a
 * tab or slider showing it), then it is no longer watched.
 */
const MARGIN = '200px 0px';

type Callback = () => void;

const waiting = new Map<Element, Callback>();
let observer: IntersectionObserver | null = null;

function shared(): IntersectionObserver | null {
    if (observer || typeof IntersectionObserver === 'undefined') {
        return observer;
    }
    observer = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    const callback = waiting.get(entry.target);
                    waiting.delete(entry.target);
                    observer?.unobserve(entry.target);
                    callback?.();
                }
            }
        },
        { rootMargin: MARGIN },
    );

    return observer;
}

/** Calls `onVisible` once when `element` is near the viewport. Returns a cleanup function. */
export function whenVisible(element: Element, onVisible: Callback): () => void {
    const io = shared();
    if (!io) {
        onVisible(); // very old browser: load right away
        return () => {};
    }
    waiting.set(element, onVisible);
    io.observe(element);

    return () => {
        waiting.delete(element);
        io.unobserve(element);
    };
}
