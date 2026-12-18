import type { ComponentType, ReactNode } from 'react';
import { Suspense, useEffect, useMemo } from 'react';
import { useLocation, useParams } from 'react-router';
import { useAppDispatch, useAppSelector } from '@/app/hooks';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { CatalogSkeleton } from '@/components/skeletons';
import type { LazyPage } from './lazyPage';
import type { ScreenThunk } from './screenThunks';

/** Screen requests on their way, per visit, so a second mount of the same visit does not send another. */
const inflight = new Map<
    string,
    { request: { abort: () => void; finally: Promise<unknown>['finally'] }; users: number }
>();

type Props<Data> = {
    thunk: ScreenThunk<Data>;
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    component: ComponentType<any>;
    /** Shown while the screen's data or code loads (components/skeletons.tsx). */
    skeleton?: ReactNode;
};

/**
 * A route of the app: dispatches the screen's fetch thunk for the current URL
 * and renders the page with the JSON as its props.
 *
 * - First visit of a screen, or a visit of another item (product A → product B):
 *   the screen's skeleton until the data is there.
 * - Same screen again (filters, tabs, reload after a change, coming back): the
 *   current content stays, with a thin progress bar on top.
 * The page mounts fresh when data of a new visit arrives, unless the visit asked
 * to preserve state.
 */
export function Screen<Data>({ thunk, component: Page, skeleton = <CatalogSkeleton /> }: Props<Data>) {
    const dispatch = useAppDispatch();
    const location = useLocation();
    const params = useParams();
    const entry = useAppSelector((s) => s.screens.byKey[thunk.key]);
    const preserveState = !!(location.state as { preserveState?: boolean } | null)?.preserveState;
    const paramsKey = JSON.stringify(params);

    useEffect(() => {
        // The page's code downloads together with its data.
        void (Page as Partial<LazyPage>).preload?.();
        const visit = `${thunk.key}|${location.key}|${location.pathname}${location.search}`;
        const running = inflight.get(visit);
        // React mounts twice in development: the second mount reuses the request of the first.
        const request =
            running?.request ??
            dispatch(
                thunk({ key: thunk.key, path: location.pathname, search: location.search, params, preserveState }),
            );
        const slot = running ?? { request, users: 0 };
        slot.users += 1;
        inflight.set(visit, slot);
        void request.finally(() => {
            if (inflight.get(visit) === slot) {
                inflight.delete(visit);
            }
        });

        // Leaving the screen cancels its request (unless the same visit mounts again right away).
        return () => {
            slot.users -= 1;
            setTimeout(() => {
                if (slot.users === 0 && inflight.get(visit) === slot) {
                    inflight.delete(visit);
                    request.abort();
                }
            }, 0);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [dispatch, thunk, location.pathname, location.search, paramsKey, location.key]);

    // A new screen starts at the top; anchors (/#best) scroll to their section once it is there.
    const ready = entry?.status === 'ready';
    useEffect(() => {
        if (ready && location.hash) {
            document.getElementById(location.hash.slice(1))?.scrollIntoView({ behavior: 'smooth' });
        }
    }, [ready, location.hash, location.pathname]);

    useEffect(() => {
        if (!location.hash && !preserveState) {
            window.scrollTo(0, 0);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [location.pathname]);

    // The data on hand belongs to this path (not to the previous product, order, …).
    const loadedPath = entry?.loadedFor?.split('?')[0] ?? null;
    const current = loadedPath === location.pathname && entry?.data != null;

    const page = useMemo(() => {
        if (!entry || entry.data == null || entry.loadedFor === null) {
            return null;
        }

        // Code already here (it loads together with the data): render it directly, no Suspense pause.
        const Loaded = (Page as Partial<LazyPage>).loaded;
        if (Loaded) {
            return <Loaded key={`${entry.loadedFor.split('?')[0]}#${entry.version}`} {...(entry.data as object)} />;
        }

        return (
            <Suspense fallback={skeleton}>
                <Page key={`${entry.loadedFor.split('?')[0]}#${entry.version}`} {...(entry.data as object)} />
            </Suspense>
        );
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [entry, Page]);

    const failed = entry?.status === 'failed' && entry.error?.status !== 401 && entry.error?.status !== 423;
    if (failed) {
        return <ScreenError status={entry.error?.status ?? 0} message={entry.error?.message} />;
    }

    if (!current || !page) {
        return (
            <>
                <ProgressBar />
                {skeleton}
            </>
        );
    }

    return (
        <>
            {entry?.status === 'loading' && <ProgressBar />}
            {page}
        </>
    );
}

function ProgressBar() {
    return (
        <div
            className="fixed inset-x-0 top-0 z-50 h-[3px] animate-pulse bg-ink"
            role="progressbar"
            aria-label="Loading"
        />
    );
}

function ScreenError({ status, message }: { status: number; message?: string }) {
    const title =
        status === 404 ? 'Page not found' : status === 403 ? 'Not available for your account' : 'Something went wrong';

    return (
        <div className="mx-auto flex min-h-[50vh] max-w-[560px] flex-col items-center justify-center gap-3 px-4 text-center">
            <Head title={title} />
            <h1 className="font-display text-[44px] leading-none tracking-tight">{title}</h1>
            {message && status !== 404 && <p className="text-[15px] text-mute">{message}</p>}
            <Link
                href="/"
                className="btn mt-3 inline-flex h-11 items-center rounded-full bg-ink px-5 text-sm font-semibold text-canvas"
            >
                Back to the store
            </Link>
        </div>
    );
}
