import type { ReactNode } from 'react';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';

/**
 * Loading placeholders in the shape of each kind of screen, shown while its data
 * (or its code) loads. They keep the page layout so nothing jumps when the real
 * content arrives.
 */

const Line = ({ className }: { className?: string }) => <Skeleton className={cn('h-4 rounded-md', className)} />;
const Box = ({ className }: { className?: string }) => <Skeleton className={cn('rounded-[14px]', className)} />;
const times = (n: number, make: (i: number) => ReactNode) => Array.from({ length: n }, (_, i) => make(i));

function Busy({ children, className }: { children: ReactNode; className?: string }) {
    return (
        <div className={className} aria-busy="true" aria-live="polite">
            <span className="sr-only">Loading</span>
            {children}
        </div>
    );
}

const Page = ({ children }: { children: ReactNode }) => <Busy className="page-wrap pt-6 pb-[52px]">{children}</Busy>;

const CardGrid = ({ oneRow }: { oneRow?: boolean }) => (
    <div className={cn('product-grid', oneRow && 'one-row')}>
        {times(oneRow ? 6 : 12, (i) => (
            <div key={i} className="card flex flex-col gap-3 p-4!">
                <Box className="aspect-square w-full" />
                <Line className="w-1/2" />
                <Line className="h-5 w-4/5" />
                <Line className="h-7 w-2/5" />
                <Box className="h-[50px] w-full rounded-[10px]" />
            </div>
        ))}
    </div>
);

export function HomeSkeleton() {
    return (
        <Busy>
            <div className="page-wrap posters-row">
                <Box className="h-[340px] w-full" />
            </div>
            <div className="page-wrap section">
                <Line className="h-8 w-72 max-w-full" />
                <div className="category-grid mt-6">
                    {times(4, (i) => (
                        <Box key={i} className="aspect-[4/5.1]" />
                    ))}
                </div>
                <Line className="mt-12 mb-6 h-8 w-64" />
                <CardGrid oneRow />
            </div>
        </Busy>
    );
}

export function CatalogSkeleton() {
    return (
        <Page>
            <Line className="w-40" />
            <Line className="mt-4 h-10 w-72 max-w-full" />
            <div className="mt-6 flex gap-3 overflow-hidden">
                {times(6, (i) => (
                    <Box key={i} className="h-[126px] w-[150px] flex-none" />
                ))}
            </div>
            <Box className="mt-6 hidden h-[124px] w-full desk:block" />
            <div className="mt-6">
                <CardGrid />
            </div>
        </Page>
    );
}

/** Brands and Sales: a title, three cards, then a list. */
export function SalesSkeleton() {
    return (
        <Page>
            <Line className="w-32" />
            <Line className="mt-4 h-10 w-56" />
            <div className="grid-3 mt-6">
                {times(3, (i) => (
                    <Box key={i} className="h-[124px]" />
                ))}
            </div>
            <div className="mt-8">
                <CardGrid />
            </div>
        </Page>
    );
}

export function ProductSkeleton() {
    return (
        <Page>
            <Line className="w-72 max-w-full" />
            <div className="product-page mt-6">
                <Box className="pdp-photos aspect-square w-full" />
                <div className="pdp-buy stack gap-4">
                    <Line className="w-40" />
                    <Line className="h-10 w-4/5" />
                    <Line className="h-8 w-44" />
                    <Box className="h-[360px] w-full" />
                    <Box className="h-[150px] w-full" />
                </div>
            </div>
        </Page>
    );
}

const LineRows = ({ count, thumb = true }: { count: number; thumb?: boolean }) => (
    <div>
        {times(count, (i) => (
            <div key={i} className="flex items-center gap-4 border-t border-line py-5">
                {thumb && <Box className="size-[72px] flex-none" />}
                <div className="stack min-w-0 flex-1 gap-2">
                    <Line className="h-5 w-3/5" />
                    <Line className="w-2/5" />
                </div>
                <Line className="h-5 w-20" />
            </div>
        ))}
    </div>
);

const SideCard = () => (
    <div className="card stack">
        <Line className="h-6 w-32" />
        {times(4, (i) => (
            <div key={i} className="flex justify-between">
                <Line className="w-28" />
                <Line className="w-16" />
            </div>
        ))}
        <Box className="h-[56px] w-full rounded-[10px]" />
    </div>
);

export function CartSkeleton() {
    return (
        <Page>
            <Line className="mt-2 h-10 w-52" />
            <div className="split mt-6">
                <LineRows count={4} />
                <SideCard />
            </div>
        </Page>
    );
}

export function CheckoutSkeleton() {
    return (
        <Page>
            <Line className="w-32" />
            <Line className="mt-3 h-10 w-56" />
            <div className="split mt-6">
                <div className="stack gap-6">
                    {times(3, (i) => (
                        <div key={i} className="card stack">
                            <Line className="h-6 w-64 max-w-full" />
                            <Box className="h-[74px] w-full" />
                            <Box className="h-[74px] w-full" />
                        </div>
                    ))}
                </div>
                <SideCard />
            </div>
        </Page>
    );
}

/** Order placed and card payment: a title and two cards. */
export function DetailSkeleton() {
    return (
        <Page>
            <Line className="mt-4 h-10 w-80 max-w-full" />
            <Line className="mt-4 w-2/3" />
            <div className="split mt-6">
                <Box className="h-[380px]" />
                <SideCard />
            </div>
        </Page>
    );
}

/** Screens inside the account menu (orders, addresses, documents, team, profile). */
export function AccountSkeleton({ stats = false, rows = 4 }: { stats?: boolean; rows?: number }) {
    return (
        <Busy>
            <Line className="h-10 w-60 max-w-full" />
            {stats && <Box className="mt-6 h-[52px] w-full" />}
            <div className="card mt-6 pt-0!">
                <LineRows count={rows} thumb={false} />
            </div>
        </Busy>
    );
}

const Fields = ({ count }: { count: number }) => (
    <div className="stack gap-5">
        {times(count, (i) => (
            <div key={i} className="stack gap-2">
                <Line className="w-32" />
                <Box className="h-[50px] w-full rounded-[10px]" />
            </div>
        ))}
        <Box className="h-[50px] w-36 rounded-[10px]" />
    </div>
);

export function FormSkeleton({ fields = 3 }: { fields?: number }) {
    return (
        <Busy>
            <Line className="h-10 w-52" />
            <div className="card mt-6 max-w-[720px]">
                <Fields count={fields} />
            </div>
        </Busy>
    );
}

/** Back office screens: title, number cards, a list card and a detail card. */
export function AdminSkeleton({ detail = true, stats = true }: { detail?: boolean; stats?: boolean }) {
    return (
        <Busy>
            <Line className="h-9 w-64 max-w-full" />
            {stats && (
                <div className="grid-4 mt-6">
                    {times(4, (i) => (
                        <Box key={i} className="h-[112px]" />
                    ))}
                </div>
            )}
            <div className={cn('mt-6', detail && 'master-detail')}>
                <div className="card pt-0!">
                    <LineRows count={6} thumb={false} />
                </div>
                {detail && <SideCard />}
            </div>
        </Busy>
    );
}

/** Admin forms (product, settings, offers): cards of fields. */
export function AdminFormSkeleton() {
    return (
        <Busy>
            <Line className="h-9 w-72 max-w-full" />
            <div className="stack mt-6 gap-6">
                {times(2, (i) => (
                    <div key={i} className="card">
                        <Fields count={3} />
                    </div>
                ))}
            </div>
        </Busy>
    );
}

/** Invitation and other small forms beside the photos. */
export function AuthCardSkeleton({ fields = 3 }: { fields?: number }) {
    return (
        <Busy>
            <Fields count={fields} />
        </Busy>
    );
}

export function ApplySkeleton() {
    return (
        <Page>
            <Line className="mt-4 h-10 w-96 max-w-full" />
            <Line className="mt-4 w-2/3" />
            <div className="split mt-6">
                <div className="card">
                    <Fields count={5} />
                </div>
                <SideCard />
            </div>
        </Page>
    );
}

/** Header buttons while the session (who is signed in) loads. */
export function HeaderActionsSkeleton() {
    return (
        <div className="flex items-center gap-3" aria-hidden>
            <Box className="hidden h-[50px] w-28 rounded-[10px] sm:block" />
            <Box className="h-[50px] w-32 rounded-[10px]" />
        </div>
    );
}

export function SideNavSkeleton({ items = 5 }: { items?: number }) {
    return (
        <div className="flex flex-col gap-3" aria-hidden>
            {times(items, (i) => (
                <Line key={i} className="my-2 h-5 w-40" />
            ))}
        </div>
    );
}
