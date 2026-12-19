import type { ReactNode } from 'react';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';

/**
 * Loading placeholders in the shape of each kind of screen, shown while its data
 * (or its code) loads. They keep the page layout so nothing jumps when the real
 * content arrives.
 */

const Line = ({ className }: { className?: string }) => <Skeleton className={cn('h-4 rounded-full', className)} />;

function Busy({ children, className }: { children: ReactNode; className?: string }) {
    return (
        <div className={className} aria-busy="true" aria-live="polite">
            <span className="sr-only">Loading</span>
            {children}
        </div>
    );
}

/** A product card: photo, brand line, name, pack, price, button. */
export function ProductCardSkeleton() {
    return (
        <div className="flex flex-col gap-2 rounded-[20px] border border-line p-3">
            <Skeleton className="aspect-square w-full rounded-[14px]" />
            <Line className="mt-1 h-3 w-1/2" />
            <Line className="w-4/5" />
            <Line className="h-3 w-2/5" />
            <Line className="mt-1 h-5 w-1/3" />
            <Skeleton className="mt-1 h-11 w-full rounded-full" />
        </div>
    );
}

function CardGrid({ count }: { count: number }) {
    return (
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-[repeat(auto-fill,minmax(220px,1fr))] sm:gap-[18px]">
            {Array.from({ length: count }, (_, i) => (
                <ProductCardSkeleton key={i} />
            ))}
        </div>
    );
}

const Page = ({ children }: { children: ReactNode }) => (
    <Busy className="mx-auto max-w-[1280px] px-4 pt-8 pb-20 md:px-8">{children}</Busy>
);

export function HomeSkeleton() {
    return (
        <Busy>
            <section className="mx-auto flex max-w-[1280px] flex-wrap items-center gap-14 px-4 pt-14 pb-20 md:px-8 md:pt-[72px]">
                <div className="flex min-w-0 flex-[1_1_480px] flex-col gap-4">
                    <Line className="h-3 w-48" />
                    <Skeleton className="h-14 w-full rounded-2xl md:h-[76px]" />
                    <Skeleton className="h-14 w-4/5 rounded-2xl md:h-[76px]" />
                    <Line className="mt-3 w-full max-w-[520px]" />
                    <Line className="w-3/4 max-w-[420px]" />
                    <div className="mt-4 flex gap-3">
                        <Skeleton className="h-[52px] w-44 rounded-full" />
                        <Skeleton className="h-[52px] w-36 rounded-full" />
                    </div>
                </div>
                <div className="flex min-w-0 flex-[1_1_460px] justify-center">
                    <Skeleton className="aspect-[1103/1426] w-full max-w-[540px] rounded-[28px]" />
                </div>
            </section>
            <section className="mx-auto max-w-[1280px] px-4 pb-20 md:px-8">
                <Line className="mb-6 h-8 w-64" />
                <div className="grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-6">
                    {Array.from({ length: 6 }, (_, i) => (
                        <Skeleton key={i} className="aspect-[4/5] rounded-[22px]" />
                    ))}
                </div>
                <Line className="mt-16 mb-6 h-8 w-56" />
                <CardGrid count={4} />
            </section>
        </Busy>
    );
}

export function CatalogSkeleton() {
    return (
        <Page>
            <Line className="h-3 w-40" />
            <Skeleton className="mt-3 h-12 w-72 rounded-2xl" />
            <div className="mt-5 flex flex-wrap gap-2">
                {Array.from({ length: 6 }, (_, i) => (
                    <Skeleton key={i} className="h-9 w-28 rounded-full" />
                ))}
            </div>
            <div className="mt-7 flex flex-col gap-8 md:flex-row md:items-start">
                <div className="hidden w-[260px] shrink-0 flex-col gap-3 md:flex">
                    <Line className="h-5 w-24" />
                    {Array.from({ length: 7 }, (_, i) => (
                        <Line key={i} className={i % 2 ? 'w-40' : 'w-48'} />
                    ))}
                    <Line className="mt-4 h-5 w-24" />
                    {Array.from({ length: 4 }, (_, i) => (
                        <Line key={i} className="w-36" />
                    ))}
                </div>
                <div className="min-w-0 flex-1">
                    <CardGrid count={8} />
                </div>
            </div>
        </Page>
    );
}

export function SalesSkeleton() {
    return (
        <Page>
            <div className="flex flex-wrap items-center gap-10">
                <div className="flex flex-[1_1_420px] flex-col gap-4">
                    <Skeleton className="h-14 w-4/5 rounded-2xl" />
                    <Skeleton className="h-14 w-3/5 rounded-2xl" />
                    <div className="mt-2 flex gap-2">
                        {Array.from({ length: 4 }, (_, i) => (
                            <Skeleton key={i} className="h-9 w-24 rounded-full" />
                        ))}
                    </div>
                </div>
                <div className="grid flex-[1_1_360px] grid-cols-2 gap-3">
                    <Skeleton className="aspect-[3/4] rounded-[20px]" />
                    <Skeleton className="mt-8 aspect-[3/4] rounded-[20px]" />
                </div>
            </div>
            <div className="mt-12">
                <CardGrid count={8} />
            </div>
        </Page>
    );
}

export function ProductSkeleton() {
    return (
        <Page>
            <Line className="h-3 w-72" />
            <div className="mt-5 flex flex-wrap items-start gap-12">
                <div className="flex min-w-0 flex-[1_1_480px] flex-col-reverse gap-3.5 sm:flex-row">
                    <div className="flex gap-2.5 sm:flex-col">
                        {Array.from({ length: 4 }, (_, i) => (
                            <Skeleton key={i} className="size-[76px] rounded-[14px]" />
                        ))}
                    </div>
                    <Skeleton className="aspect-square w-full rounded-[24px]" />
                </div>
                <div className="flex min-w-0 flex-[1_1_420px] flex-col gap-4">
                    <Line className="h-3 w-40" />
                    <Skeleton className="h-11 w-4/5 rounded-2xl" />
                    <Line className="w-2/3" />
                    <Line className="mt-2 h-7 w-32" />
                    <div className="mt-2 flex gap-2">
                        {Array.from({ length: 3 }, (_, i) => (
                            <Skeleton key={i} className="h-16 flex-1 rounded-2xl" />
                        ))}
                    </div>
                    <div className="mt-2 grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                        {Array.from({ length: 9 }, (_, i) => (
                            <Skeleton key={i} className="h-14 rounded-2xl" />
                        ))}
                    </div>
                    <Skeleton className="mt-3 h-[52px] w-full rounded-full" />
                </div>
            </div>
        </Page>
    );
}

function LineRows({ count, thumb = true }: { count: number; thumb?: boolean }) {
    return (
        <div className="flex flex-col">
            {Array.from({ length: count }, (_, i) => (
                <div key={i} className="flex items-center gap-4 border-t border-line py-4">
                    {thumb && <Skeleton className="size-[84px] shrink-0 rounded-[14px]" />}
                    <div className="flex min-w-0 flex-1 flex-col gap-2">
                        <Line className="h-3 w-32" />
                        <Line className="w-3/5" />
                        <Line className="h-3 w-2/5" />
                    </div>
                    <Skeleton className="hidden h-11 w-32 rounded-full sm:block" />
                    <Line className="h-5 w-20" />
                </div>
            ))}
        </div>
    );
}

function SummaryCard() {
    return (
        <div className="flex w-full flex-col gap-3 rounded-[22px] border border-line p-5 lg:w-[380px]">
            <Line className="h-5 w-32" />
            {Array.from({ length: 4 }, (_, i) => (
                <div key={i} className="flex justify-between">
                    <Line className="w-28" />
                    <Line className="w-16" />
                </div>
            ))}
            <Skeleton className="mt-2 h-[52px] w-full rounded-full" />
        </div>
    );
}

export function CartSkeleton() {
    return (
        <Page>
            <Skeleton className="h-12 w-64 rounded-2xl md:h-14" />
            <Skeleton className="mt-5 h-16 w-full rounded-2xl" />
            <div className="mt-6 flex flex-col items-start gap-8 lg:flex-row">
                <div className="w-full min-w-0 flex-1">
                    <LineRows count={4} />
                </div>
                <SummaryCard />
            </div>
        </Page>
    );
}

export function CheckoutSkeleton() {
    return (
        <Busy className="mx-auto max-w-[1180px] px-4 pt-8 pb-20 md:px-8">
            <Skeleton className="h-12 w-56 rounded-2xl" />
            <div className="mt-6 flex flex-col items-start gap-8 lg:flex-row">
                <div className="flex w-full min-w-0 flex-1 flex-col gap-4">
                    {Array.from({ length: 4 }, (_, i) => (
                        <div key={i} className="flex flex-col gap-3 rounded-[22px] border border-line p-5">
                            <Line className="h-5 w-40" />
                            <Skeleton className="h-14 w-full rounded-2xl" />
                            <Skeleton className="h-14 w-full rounded-2xl" />
                        </div>
                    ))}
                </div>
                <SummaryCard />
            </div>
        </Busy>
    );
}

/** Order detail, confirmation and card payment: a title and a few blocks. */
export function DetailSkeleton({ narrow = false }: { narrow?: boolean }) {
    return (
        <Busy className={cn('mx-auto px-4 pt-10 pb-20 md:px-8', narrow ? 'max-w-[640px]' : 'max-w-[1080px]')}>
            <Line className="h-3 w-28" />
            <Skeleton className="mt-3 h-12 w-72 rounded-2xl" />
            <Line className="mt-4 w-2/3" />
            <div className="mt-6 flex flex-col gap-4">
                <Skeleton className="h-28 w-full rounded-[22px]" />
                <div className="rounded-[22px] border border-line px-5">
                    <LineRows count={3} />
                </div>
                <Skeleton className="h-36 w-full rounded-[22px]" />
            </div>
        </Busy>
    );
}

/** Screens inside the account menu (orders, addresses, documents, team, profile). */
export function AccountSkeleton({ stats = false, rows = 4 }: { stats?: boolean; rows?: number }) {
    return (
        <Busy>
            <Skeleton className="h-12 w-60 rounded-2xl md:h-[52px]" />
            <Line className="mt-3 w-80 max-w-full" />
            {stats && (
                <div className="mt-5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
                    {Array.from({ length: 4 }, (_, i) => (
                        <Skeleton key={i} className="h-[104px] rounded-[20px]" />
                    ))}
                </div>
            )}
            <div className="mt-6 rounded-[22px] border border-line px-5">
                <LineRows count={rows} thumb={false} />
            </div>
        </Busy>
    );
}

export function FormSkeleton({ fields = 3 }: { fields?: number }) {
    return (
        <Busy>
            <Skeleton className="h-12 w-52 rounded-2xl md:h-[52px]" />
            <Line className="mt-3 w-72 max-w-full" />
            <div className="mt-6 flex max-w-xl flex-col gap-5 rounded-[22px] border border-line p-6">
                {Array.from({ length: fields }, (_, i) => (
                    <div key={i} className="flex flex-col gap-2">
                        <Line className="h-3 w-28" />
                        <Skeleton className="h-11 w-full rounded-xl" />
                    </div>
                ))}
                <Skeleton className="h-11 w-28 rounded-full" />
            </div>
        </Busy>
    );
}

/** Back office screens: title, stat cards, a list card and a detail card (white on the gray canvas). */
export function AdminSkeleton({
    detail = true,
    stats = true,
    sales = false,
}: {
    detail?: boolean;
    stats?: boolean;
    sales?: boolean;
}) {
    return (
        <Busy>
            <Skeleton className="h-12 w-64 rounded-2xl bg-white md:h-[52px]" />
            <Skeleton className="mt-3 h-4 w-96 max-w-full rounded-full bg-white" />
            {stats && (
                <div className="mt-5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
                    {Array.from({ length: sales ? 8 : 4 }, (_, i) => (
                        <Skeleton key={i} className="h-[104px] rounded-[20px] bg-white" />
                    ))}
                </div>
            )}
            <div className="mt-5 flex flex-col items-start gap-[18px] xl:flex-row">
                <div className="flex w-full min-w-0 flex-1 flex-col gap-3 rounded-[22px] bg-white p-5">
                    {Array.from({ length: 6 }, (_, i) => (
                        <div
                            key={i}
                            className="flex items-center gap-3 border-t border-line pt-3 first:border-0 first:pt-0"
                        >
                            <Skeleton className="size-10 shrink-0 rounded-full" />
                            <div className="flex flex-1 flex-col gap-2">
                                <Line className="w-2/5" />
                                <Line className="h-3 w-3/5" />
                            </div>
                            <Skeleton className="h-7 w-20 rounded-full" />
                        </div>
                    ))}
                </div>
                {detail && (
                    <div className="flex w-full flex-col gap-3 rounded-[22px] bg-white p-5 xl:w-[400px]">
                        <Line className="h-6 w-44" />
                        {Array.from({ length: 5 }, (_, i) => (
                            <Line key={i} className={i % 2 ? 'w-3/5' : 'w-4/5'} />
                        ))}
                        <Skeleton className="mt-3 h-[52px] w-full rounded-full" />
                    </div>
                )}
            </div>
        </Busy>
    );
}

/** Admin forms (product, settings, offers, rules): two columns of white cards. */
export function AdminFormSkeleton() {
    return (
        <Busy>
            <Skeleton className="h-12 w-72 rounded-2xl bg-white md:h-[52px]" />
            <div className="mt-5 flex flex-col items-start gap-[18px] xl:flex-row">
                <div className="flex w-full min-w-0 flex-1 flex-col gap-4">
                    {Array.from({ length: 3 }, (_, i) => (
                        <div key={i} className="grid gap-4 rounded-[22px] bg-white p-5 sm:grid-cols-2">
                            {Array.from({ length: 4 }, (_, j) => (
                                <div key={j} className="flex flex-col gap-2">
                                    <Line className="h-3 w-24" />
                                    <Skeleton className="h-11 w-full rounded-xl" />
                                </div>
                            ))}
                        </div>
                    ))}
                </div>
                <div className="flex w-full flex-col gap-3 rounded-[22px] bg-white p-5 xl:w-[320px]">
                    <Skeleton className="aspect-square w-full rounded-[18px]" />
                    <Line className="w-3/5" />
                    <Line className="w-2/5" />
                </div>
            </div>
        </Busy>
    );
}

/** Invitation and other small cards in the centered auth layout. */
export function AuthCardSkeleton({ fields = 3 }: { fields?: number }) {
    return (
        <Busy className="flex flex-col gap-4">
            <Line className="w-3/4" />
            {Array.from({ length: fields }, (_, i) => (
                <div key={i} className="flex flex-col gap-2">
                    <Line className="h-3 w-28" />
                    <Skeleton className="h-12 w-full rounded-xl" />
                </div>
            ))}
            <Skeleton className="h-[52px] w-full rounded-full" />
        </Busy>
    );
}

/** The apply screen: full page, three fieldsets. */
export function ApplySkeleton() {
    return (
        <Busy className="mx-auto max-w-[1180px] px-4 py-10 md:px-8">
            <Skeleton className="h-8 w-40 rounded-xl" />
            <Skeleton className="mt-10 h-14 w-96 max-w-full rounded-2xl" />
            <Line className="mt-4 w-2/3" />
            <div className="mt-8 flex flex-col gap-6">
                {Array.from({ length: 3 }, (_, i) => (
                    <div key={i} className="grid gap-4 rounded-[22px] border border-line p-6 sm:grid-cols-2">
                        <Line className="h-5 w-40 sm:col-span-2" />
                        {Array.from({ length: 4 }, (_, j) => (
                            <Skeleton key={j} className="h-12 w-full rounded-xl" />
                        ))}
                    </div>
                ))}
            </div>
        </Busy>
    );
}

/** Header buttons while the session (who is signed in) loads. */
export function HeaderActionsSkeleton() {
    return (
        <div className="flex items-center gap-3" aria-hidden>
            <Skeleton className="hidden h-11 w-24 rounded-full sm:block" />
            <Skeleton className="h-11 w-28 rounded-full" />
        </div>
    );
}

/** Side menu while the session loads (account menu, or the dark admin menu). */
export function SideNavSkeleton({ dark = false, items = 6 }: { dark?: boolean; items?: number }) {
    const tone = dark ? 'bg-white/15' : undefined;

    return (
        <div className="flex flex-col gap-2" aria-hidden>
            {Array.from({ length: items }, (_, i) => (
                <Skeleton key={i} className={cn('h-[42px] w-full rounded-xl', tone)} />
            ))}
        </div>
    );
}
