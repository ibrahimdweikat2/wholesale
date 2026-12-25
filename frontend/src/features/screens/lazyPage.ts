import type { ComponentType, LazyExoticComponent } from 'react';
import { lazy } from 'react';

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type AnyComponent = ComponentType<any>;

export type LazyPage<T extends AnyComponent = AnyComponent> = LazyExoticComponent<T> & {
    preload: () => Promise<unknown>;
    /** The page itself once its code is loaded. Rendering it directly avoids a Suspense pause. */
    loaded?: T;
};

/** The file with the code of a page did not arrive: no connection, or a newer release is online. */
export class PageCodeError extends Error {
    constructor(cause: unknown) {
        super('The code of this page did not load', { cause });
        this.name = 'PageCodeError';
    }
}

/**
 * React.lazy with a preload(): <Screen> starts downloading the page's code at the
 * same time as its data, instead of after the data arrived. Once loaded, <Screen>
 * renders the page directly: React 19 holds back content that comes out of a
 * Suspense fallback for up to 300 ms, which would delay every screen.
 */
export function lazyPage<T extends AnyComponent>(load: () => Promise<{ default: T }>): LazyPage<T> {
    let loading: Promise<{ default: T }> | null = null;
    const preload = () =>
        (loading ??= load().then(
            (module) => {
                page.loaded = module.default;

                return module;
            },
            (cause: unknown) => {
                throw new PageCodeError(cause);
            },
        ));
    const page = lazy(preload) as LazyPage<T>;
    page.preload = preload;

    return page;
}
