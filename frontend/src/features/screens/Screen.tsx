import type { ComponentType, ReactNode } from 'react';
import { Suspense, useEffect, useMemo } from 'react';
import { useLocation, useParams } from 'react-router';
import { useAppDispatch, useAppSelector } from '@/app/hooks';
import { Head } from '@/components/head';
import { Button, ButtonLink } from '@/components/lw/kit';
import { CatalogSkeleton } from '@/components/skeletons';
import { loadAgain } from '@/lib/reload';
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
        (Page as Partial<LazyPage>).preload?.().catch(() => undefined); // <PageError> shows it once the page is needed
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
    // Loading again did not work (no internet, a server error) while the page is open: it stays, with everything that
    // was typed in it, and the toast says what happened (src/lib/http.ts). Without access, or when it is gone, it goes.
    const passing = [0, 429].includes(entry?.error?.status ?? 0) || (entry?.error?.status ?? 0) >= 500;
    if (failed && !(passing && current && page)) {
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

export function ProgressBar() {
    return (
        <div
            className="fixed inset-x-0 top-0 z-50 h-1 animate-pulse bg-accent"
            role="progressbar"
            aria-label="Loading"
        />
    );
}

export function ScreenError({ status, message }: { status: number; message?: string }) {
    const [title, text] =
        status === 404
            ? ['We can’t find that page', 'The link may be old, or the product is no longer sold.']
            : status === 403
              ? ['This page is not for your account', message ?? 'Sign in with another account to see it.']
              : status === 0
                ? ['We can’t reach AMANA', 'Check your internet connection and try again. Your cart is saved.']
                : ['Something went wrong on our side', 'Try again in a minute. Your cart is saved.'];

    return (
        <div className="page-wrap section">
            <Head title={title} />
            <div className="card stack mx-auto max-w-[620px] items-start">
                <h1>{title}</h1>
                <p>{text}</p>
                <div className="row gap-3">
                    {status !== 404 && status !== 403 && <Button onClick={() => void loadAgain()}>Try again</Button>}
                    <ButtonLink href="/" kind={status === 404 || status === 403 ? 'main' : 'secondary'}>
                        Go to the home page
                    </ButtonLink>
                </div>
            </div>
        </div>
    );
}
