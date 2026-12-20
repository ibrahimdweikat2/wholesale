import { useAppDispatch } from '@/app/hooks';
import { LazyImage } from '@/components/lazy-image';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { PushInvite } from '@/components/push-settings';
import { reorder } from '@/features/cart/cartThunks';
import { useVisit } from '@/hooks/use-visit';
import { useState } from 'react';
import { PillGroup, StatCard } from '@/components/lw/ui';

type Order = { number: string; date: string; thumbs: string[]; items: string; pay: string; total: string; status: string; color: string; payNow: boolean; payLabel: string };
type Props = {
    cards: Record<'account' | 'awaiting' | 'onTheWay' | 'certificate', { value: string; sub: string }>;
    filters: { id: string; name: string; count: number }[];
    status: string;
    orders: { data: Order[]; prev: string | null; next: string | null };
};

/** Account artboard: My orders. */
export default function MyOrders({ cards, filters, status, orders }: Props) {
    const [busy, setBusy] = useState<string | null>(null);
    const dispatch = useAppDispatch();
    const visit = useVisit();

    return (
        <>
            <Head title="My orders" />
            <h1 className="font-display text-[44px] leading-none tracking-tight md:text-[52px]">My orders</h1>
            <div className="mt-5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard label="Account" value={cards.account.value} sub={cards.account.sub} tint="#CDEFE3" />
                <StatCard label="Awaiting your payment" value={cards.awaiting.value} sub={cards.awaiting.sub} tint="#FCDCC5" />
                <StatCard label="On the way" value={cards.onTheWay.value} sub={cards.onTheWay.sub} tint="#D3E6F7" />
                <StatCard label="Resale certificate" value={cards.certificate.value} sub={cards.certificate.sub} tint="var(--lw-surface)" />
            </div>

            <PushInvite className="mt-5" />

            <div className="mt-7">
                <PillGroup size="sm" options={filters} value={status} onChange={(s) => visit('/account/orders', s === 'all' ? {} : { status: s })} />
            </div>

            <div className="mt-4 overflow-hidden rounded-[20px] border border-line">
                <div className="hidden grid-cols-[1.1fr_1fr_1.6fr_0.8fr_0.9fr_1.1fr_1.2fr] gap-3 bg-surface px-5 py-3.5 text-xs font-semibold tracking-[1px] text-mute lg:grid">
                    <span>ORDER</span>
                    <span>PLACED</span>
                    <span>ITEMS</span>
                    <span>PAYMENT</span>
                    <span className="text-right">TOTAL</span>
                    <span>STATUS</span>
                    <span />
                </div>
                {orders.data.length === 0 && <div className="border-t border-line px-5 py-8 text-center text-[15px] text-mute">No orders with this status yet.</div>}
                {orders.data.map((o) => (
                    <div key={o.number} className="grid animate-pop grid-cols-2 items-center gap-3 border-t border-line px-5 py-3.5 text-sm hover:bg-[#FAF9F6] lg:grid-cols-[1.1fr_1fr_1.6fr_0.8fr_0.9fr_1.1fr_1.2fr]">
                        <Link href={`/account/orders/${o.number}`} className="font-semibold underline-offset-2 hover:underline">
                            {o.number}
                        </Link>
                        <span className="text-mute">{o.date}</span>
                        <span className="col-span-2 flex min-w-0 items-center gap-2 lg:col-span-1">
                            <span className="flex">
                                {o.thumbs.map((t) => (
                                    <LazyImage key={t} src={t} alt="" className="-mr-2 size-8 rounded-lg border-2 border-canvas bg-surface object-cover" />
                                ))}
                            </span>
                            <span className="ml-3 text-mute">{o.items}</span>
                        </span>
                        <span>{o.pay}</span>
                        <span className="font-semibold lg:text-right">{o.total}</span>
                        <span>
                            <span className="inline-block rounded-full px-3 py-1 text-xs font-semibold text-[#111]" style={{ background: o.color }}>
                                {o.status}
                            </span>
                        </span>
                        <span className="flex justify-end">
                            {o.payNow ? (
                                <Link href={`/account/orders/${o.number}`} className="btn inline-flex h-9 items-center rounded-full bg-ink px-3.5 text-[13px] font-semibold text-canvas">
                                    {o.payLabel}
                                </Link>
                            ) : (
                                <button
                                    type="button"
                                    disabled={busy === o.number}
                                    onClick={() => {
                                        setBusy(o.number);
                                        void dispatch(reorder(o.number)).finally(() => setBusy(null));
                                    }}
                                    className="btn h-9 rounded-full border-[1.5px] border-ink px-3.5 text-[13px] font-semibold"
                                >
                                    Reorder
                                </button>
                            )}
                        </span>
                    </div>
                ))}
            </div>
            {(orders.prev || orders.next) && (
                <div className="mt-5 flex justify-center gap-3 text-sm font-semibold">
                    {orders.prev && <Link href={orders.prev} className="underline">Newer</Link>}
                    {orders.next && <Link href={orders.next} className="underline">Older</Link>}
                </div>
            )}
        </>
    );
}
