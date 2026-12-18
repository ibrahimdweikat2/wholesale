import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { cancelOrder, extendHold, transitionOrder } from '@/features/admin/adminThunks';
import { useSession } from '@/hooks/use-session';
import { useVisit } from '@/hooks/use-visit';
import { apiUrl } from '@/lib/http';
import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { OrderDetailData } from '@/components/lw/order-detail';
import { OrderLines, OrderSteps, OrderTotals } from '@/components/lw/order-detail';
import { Btn, PillGroup } from '@/components/lw/ui';
import { AdminTitle, Card } from '@/layouts/admin-layout';
import { cn } from '@/lib/utils';

type Row = { number: string; date: string; who: string; pay: string; total: string; status: string; color: string };
type Selected = OrderDetailData & { next: string | null; needsTracking: boolean; canCancel: boolean; canExtendHold: boolean; paymentRef: string | null; checkPhoto: string | null; events: { to: string; at: string; note: string | null }[] };
type Props = {
    filters: { id: string; name: string; count: number }[];
    status: string;
    q: string;
    rows: Row[];
    pagination: { prev: string | null; next: string | null; total: number };
    selected: Selected | null;
};

/** AdminOrders artboard: list + detail panel (partial reloads). */
export default function Orders({ filters, status, q, rows, pagination, selected }: Props) {
    const { can } = useSession();
    const dispatch = useAppDispatch();
    const go = useVisit();
    const [search, setSearch] = useState(q);
    const [carrier, setCarrier] = useState('UPS');
    const [tracking, setTracking] = useState('');
    const [busy, setBusy] = useState(false);
    const [cancelling, setCancelling] = useState(false);
    const [reason, setReason] = useState("");

    // What was typed belongs to the order it was typed for.
    useEffect(() => {
        setCarrier('UPS');
        setTracking('');
        setCancelling(false);
        setReason('');
    }, [selected?.number]);

    const visit = (params: Record<string, string>) =>
        go('/admin/orders', { ...(status !== 'all' ? { status } : {}), ...(q ? { q } : {}), ...(selected ? { selected: selected.number } : {}), ...params }, { preserveState: true, replace: true });

    const select = (number: string) => go('/admin/orders', { ...(status !== 'all' ? { status } : {}), ...(q ? { q } : {}), selected: number }, { preserveState: true });

    // Runs a change (transition, hold, cancel); the screen reloads with the new state.
    const act = (change: Promise<unknown>) => {
        setBusy(true);
        change
            .then(() => setTracking(''))
            .catch(() => undefined)
            .finally(() => setBusy(false));
    };

    return (
        <>
            <Head title="Orders" />
            <AdminTitle
                title="Orders"
                action={
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            visit({ q: search, selected: '' });
                        }}
                        className="flex h-11 w-full max-w-[320px] items-center gap-2.5 rounded-full bg-white px-4 text-sm text-mute"
                    >
                        <Search className="size-[18px]" aria-hidden />
                        <input aria-label="Search orders" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Order number or store" className="w-full bg-transparent text-ink outline-none" />
                    </form>
                }
            />
            <div className="mt-[18px]">
                <PillGroup size="sm" options={filters} value={status} onChange={(s) => go('/admin/orders', s === 'all' ? {} : { status: s })} />
            </div>

            <div className="mt-4 flex flex-col items-start gap-[18px] xl:flex-row">
                <Card className="w-full min-w-0 flex-1 overflow-x-auto p-0 md:p-0">
                    <div className="min-w-[680px] py-2">
                        <div className="grid grid-cols-[1fr_.8fr_1.6fr_.8fr_.9fr_1.4fr] gap-3 px-5 py-3 text-xs font-semibold tracking-[1px] text-mute">
                            <span>ORDER</span>
                            <span>PLACED</span>
                            <span>CUSTOMER</span>
                            <span>PAYMENT</span>
                            <span className="text-right">TOTAL</span>
                            <span>STATUS</span>
                        </div>
                        {rows.length === 0 && <div className="border-t border-line px-5 py-7 text-[15px] text-mute">No orders match.</div>}
                        {rows.map((o) => (
                            <button
                                key={o.number}
                                type="button"
                                onClick={() => select(o.number)}
                                aria-pressed={selected?.number === o.number}
                                className={cn('grid w-full grid-cols-[1fr_.8fr_1.6fr_.8fr_.9fr_1.4fr] items-center gap-3 border-t border-line px-5 py-3 text-left text-sm hover:bg-[#FAF9F6]', selected?.number === o.number && 'bg-surface')}
                            >
                                <span className="font-semibold">{o.number}</span>
                                <span className="text-mute">{o.date}</span>
                                <span>{o.who}</span>
                                <span>{o.pay}</span>
                                <span className="text-right font-semibold">{o.total}</span>
                                <span>
                                    <span className="inline-block rounded-full px-3 py-1 text-xs font-semibold" style={{ background: o.color }}>
                                        {o.status}
                                    </span>
                                </span>
                            </button>
                        ))}
                        {(pagination.prev || pagination.next) && (
                            <div className="flex justify-between border-t border-line px-5 pt-3 text-sm font-semibold">
                                {pagination.prev ? <button type="button" onClick={() => go(pagination.prev!)} className="underline">Newer</button> : <span />}
                                {pagination.next && <button type="button" onClick={() => go(pagination.next!)} className="underline">Older</button>}
                            </div>
                        )}
                    </div>
                </Card>

                {selected && (
                    <Card className="flex w-full animate-pop flex-col gap-3.5 xl:w-[400px]">
                        <div className="flex items-start justify-between gap-2.5">
                            <div>
                                <div className="text-[13px] text-mute">
                                    {selected.date} · {selected.pay}
                                </div>
                                <h2 className="mt-1 text-2xl font-semibold">{selected.number}</h2>
                            </div>
                            <span className="rounded-full px-3 py-1.5 text-xs font-semibold" style={{ background: selected.holdExpired ? '#F9D3DF' : selected.color }}>
                                {selected.statusLabel}
                                {selected.holdExpired && ' · hold expired'}
                            </span>
                        </div>
                        <div className="rounded-2xl bg-surface px-4 py-3.5 text-sm leading-normal">
                            <b className="font-semibold">{selected.store}</b>
                            <br />
                            {selected.shipToLabel}
                            <br />
                            <span className="text-mute">{selected.ship}</span>
                            {selected.po && <span className="block text-mute">PO {selected.po}</span>}
                            {selected.note && <span className="block text-mute">Note: {selected.note}</span>}
                            {selected.holdUntil && <span className="block text-mute">Stock held until {selected.holdUntil}</span>}
                            {selected.paymentRef && <span className="block text-mute">Payment ref {selected.paymentRef}</span>}
                            {selected.checkPhoto && (
                                <a href={apiUrl(selected.checkPhoto)} target="_blank" rel="noreferrer" className="font-semibold underline">
                                    Open the check photo
                                </a>
                            )}
                        </div>
                        <OrderLines lines={selected.lines} compact />
                        <OrderTotals order={selected} />
                        <OrderSteps steps={selected.steps} />
                        {selected.tracking && (
                            <div className="text-sm">
                                Tracking: <b>{selected.carrier}</b> {selected.tracking}
                            </div>
                        )}
                        {selected.cancelReason && <div className="text-sm text-danger">Cancelled: {selected.cancelReason}</div>}

                        {selected.needsTracking && (
                            <div className="grid grid-cols-[110px_1fr] gap-2">
                                <label className="label">
                                    Carrier
                                    <select className="field" value={carrier} onChange={(e) => setCarrier(e.target.value)}>
                                        {['UPS', 'FedEx', 'USPS', 'DHL', 'Other'].map((c) => (
                                            <option key={c}>{c}</option>
                                        ))}
                                    </select>
                                </label>
                                <label className="label">
                                    Tracking number
                                    <input className="field" value={tracking} onChange={(e) => setTracking(e.target.value)} placeholder="1Z…" />
                                </label>
                            </div>
                        )}

                        <div className="flex flex-wrap gap-2">
                            {selected.next && (
                                <Btn className="flex-1" size="lg" disabled={busy || (selected.needsTracking && !tracking)} onClick={() => act(dispatch(transitionOrder({ number: selected.number, expected_status: selected.status, ...(selected.needsTracking ? { carrier, tracking } : {}) })).unwrap())}>
                                    {selected.next}
                                </Btn>
                            )}
                            <a href={apiUrl(`/admin/orders/${selected.number}/packing-slip`)} target="_blank" rel="noreferrer" className="btn inline-flex h-[52px] items-center rounded-full border-[1.5px] border-[#111] bg-white px-[18px] text-[15px] font-semibold">
                                Packing slip
                            </a>
                        </div>
                        {can.admin && (selected.canExtendHold || selected.canCancel) && (
                            <div className="flex flex-wrap gap-3 border-t border-line pt-3 text-sm">
                                {selected.canExtendHold && (
                                    <button type="button" className="font-semibold underline" onClick={() => act(dispatch(extendHold(selected.number)).unwrap())}>
                                        Extend the stock hold
                                    </button>
                                )}
                                {selected.canCancel && !cancelling && (
                                    <button type="button" className="font-semibold text-danger underline" onClick={() => setCancelling(true)}>
                                        Cancel order
                                    </button>
                                )}
                                {selected.canCancel && cancelling && (
                                    <form
                                        className="flex w-full flex-wrap items-end gap-2"
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            act(dispatch(cancelOrder({ number: selected.number, reason })).unwrap());
                                            setCancelling(false);
                                            setReason("");
                                        }}
                                    >
                                        <label className="label flex-1">
                                            Why is it cancelled?
                                            <input className="field" value={reason} onChange={(e) => setReason(e.target.value)} required autoFocus />
                                        </label>
                                        <Btn type="submit" size="sm" className="bg-danger" disabled={!reason || busy}>
                                            Cancel order
                                        </Btn>
                                        <Btn size="sm" variant="ghost" onClick={() => setCancelling(false)}>
                                            Keep
                                        </Btn>
                                    </form>
                                )}
                            </div>
                        )}
                        {selected.events.length > 0 && (
                            <details className="text-sm">
                                <summary className="cursor-pointer font-semibold">History</summary>
                                <ul className="mt-2 flex flex-col gap-1 text-mute">
                                    {selected.events.map((e, i) => (
                                        <li key={i}>
                                            {e.at} · {e.to}
                                            {e.note ? ` · ${e.note}` : ''}
                                        </li>
                                    ))}
                                </ul>
                            </details>
                        )}
                    </Card>
                )}
            </div>
        </>
    );
}
