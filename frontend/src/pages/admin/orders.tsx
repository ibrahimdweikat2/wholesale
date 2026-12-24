import { Info, Package, Printer, Truck } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { LazyImage } from '@/components/lazy-image';
import { Link } from '@/components/link';
import { AdminTitle, BackLink, HowTo, Pager, SearchBox, Tabs, TwoLines, WithReason } from '@/components/lw/admin';
import { Confirm } from '@/components/lw/confirm';
import { Button, ButtonLink, DataTable, Note, SelectField, Status, TextField, Tracker } from '@/components/lw/kit';
import { OrderStatus } from '@/components/lw/order-status';
import { OrderTotals } from '@/components/lw/order-summary';
import { cancelOrder, extendHold, transitionOrder } from '@/features/admin/adminThunks';
import { PACKED_TICKS } from '@/features/session/forgetDevice';
import { useSession } from '@/hooks/use-session';
import { useVisit } from '@/hooks/use-visit';
import { apiUrl } from '@/lib/http';
import { telHref } from '@/lib/store-text';
import type { OrderDetail } from '@/types';

type Row = {
    number: string;
    date: string;
    who: string;
    where: string;
    pay: string;
    total: string;
    state: string;
    status: string;
    /** Not paid in time: the products are not held any more. */
    late: boolean;
};
type Selected = OrderDetail & {
    stateWords: string;
    recipient: string | null;
    customerId: number | null;
    phone: string | null;
    paidOn: string | null;
    sentOn: string | null;
    arrivedOn: string | null;
    storeSaidSent: string | null;
    next: string | null;
    needsTracking: boolean;
    canCancel: boolean;
    canExtendHold: boolean;
    paymentRef: string | null;
    checkPhoto: string | null;
    events: { to: string; at: string; note: string | null }[];
};
type Props = {
    filters: { id: string; name: string; count: number }[];
    status: string;
    q: string;
    rows: Row[];
    pagination: { prev: string | null; next: string | null; total: number };
    selected: Selected | null;
};

const CARRIERS = ['UPS', 'FedEx', 'USPS', 'DHL', 'Other'];

const State = ({ row }: { row: Row }) =>
    row.late ? <Status tone="bad">{row.status}</Status> : <OrderStatus status={row.state} label={row.status} />;

/** Every order, and one order when an address has ?selected=. */
export default function Orders(props: Props) {
    return props.selected ? <OneOrder key={props.selected.number} order={props.selected} /> : <OrderList {...props} />;
}

function OrderList({ filters, status, q, rows, pagination }: Props) {
    const dispatch = useAppDispatch();
    const go = useVisit();
    const [busy, setBusy] = useState<string | null>(null);
    const packing = status === 'pack';
    const open = (number: string) => `/admin/orders?selected=${number}`;

    const start = (number: string) => {
        setBusy(number);
        dispatch(transitionOrder({ number, expected_status: 'paid' }))
            .unwrap()
            .then(() => go(open(number)))
            .catch(() => undefined)
            .finally(() => setBusy(null));
    };

    return (
        <>
            <Head title="Orders" />
            <AdminTitle
                title="Orders"
                sub="Every order goes the same way: waiting for payment, to pack, packing, on the way, delivered."
            />
            <Tabs
                label="Which orders"
                tabs={filters}
                value={status}
                href={(id) => (id === 'pack' ? '/admin/orders' : `/admin/orders?status=${id}`)}
            />
            <div className="row spread">
                <SearchBox
                    key={q}
                    label="Search orders by number or store"
                    placeholder="Order number or store"
                    value={q}
                    onSearch={(text) => go('/admin/orders', { q: text })}
                />
                {packing && rows.length > 0 && (
                    <a
                        href={apiUrl('/admin/orders/packing-slips')}
                        target="_blank"
                        rel="noreferrer"
                        className="btn secondary full-phone"
                    >
                        <Printer size={22} aria-hidden />
                        <span>Print all packing lists</span>
                    </a>
                )}
            </div>
            {q && (
                <p role="status">
                    <b>{pagination.total}</b> found for “{q}”.{' '}
                    <Link href="/admin/orders" className="font-bold text-link underline">
                        Show orders to pack
                    </Link>
                </p>
            )}
            {rows.length === 0 ? (
                <Note tone={packing ? 'ok' : 'info'}>
                    <b>{packing ? 'Every order is packed' : 'No orders here'}</b>
                    <p>
                        {packing
                            ? 'Paid orders show up here by themselves.'
                            : 'Choose another group above, or search for a store.'}
                    </p>
                </Note>
            ) : (
                <DataTable
                    caption={filters.find((f) => f.id === status)?.name ?? 'Orders'}
                    minWidth={900}
                    columns={[
                        { label: 'Order', width: 14 },
                        { label: 'Store', width: 27 },
                        { label: 'Placed', width: 11 },
                        { label: 'State', width: 18 },
                        { label: 'Total', width: 12, right: true },
                        { label: '', width: 18, right: true },
                    ]}
                    rows={rows.map((o) => ({
                        key: o.number,
                        cells: [
                            <Link key="n" href={open(o.number)}>
                                {o.number}
                            </Link>,
                            <TwoLines key="w" second={o.where}>
                                {o.who}
                            </TwoLines>,
                            o.date,
                            <State key="s" row={o} />,
                            <TwoLines key="t" second={o.pay}>
                                <span className="tabular-nums">{o.total}</span>
                            </TwoLines>,
                            o.state === 'paid' ? (
                                <Button
                                    key="b"
                                    disabled={busy !== null}
                                    aria-label={`Start packing ${o.number}`}
                                    onClick={() => start(o.number)}
                                >
                                    Start packing
                                </Button>
                            ) : (
                                <ButtonLink
                                    key="b"
                                    kind="secondary"
                                    href={open(o.number)}
                                    aria-label={`${o.state === 'packing' ? 'Continue' : 'Open'} ${o.number}`}
                                >
                                    {o.state === 'packing' ? 'Continue' : 'Open'}
                                </ButtonLink>
                            ),
                        ],
                    }))}
                />
            )}
            <Pager prev={pagination.prev} next={pagination.next} what="orders" />
            <HowTo
                title="How do I send an order?"
                steps={[
                    <>
                        Press <b>Start packing</b> on the first order in the list. It waits the longest.
                    </>,
                    'Tick each product while you put it in the box.',
                    'Type the tracking number. We email it to the store.',
                ]}
            />
        </>
    );
}

const AT: Record<string, number> = { awaiting_payment: 1, paid: 2, packing: 2, shipped: 3, delivered: 5, cancelled: 0 };

function OneOrder({ order }: { order: Selected }) {
    const { can } = useSession();
    const dispatch = useAppDispatch();
    const [busy, setBusy] = useState(false);
    const pickup = order.shipMethod === 'pickup';
    const run = (change: Promise<unknown>) => {
        setBusy(true);
        void change.catch(() => undefined).finally(() => setBusy(false));
    };
    const next = (body: Record<string, unknown> = {}) =>
        run(dispatch(transitionOrder({ number: order.number, expected_status: order.status, ...body })).unwrap());

    return (
        <>
            <Head title={`Order ${order.number}`} />
            <div>
                <BackLink href="/admin/orders">Back to the orders</BackLink>
                <AdminTitle
                    title={`Order ${order.number}`}
                    sub={`${order.store}. Placed on ${order.date}. ${order.paidOn ? `Paid with ${order.method === 'zelle' ? 'Zelle' : `a ${order.method}`}.` : `Pays with ${order.method === 'zelle' ? 'Zelle' : `a ${order.method}`}.`}`}
                    action={
                        <a
                            href={apiUrl(`/admin/orders/${order.number}/packing-slip`)}
                            target="_blank"
                            rel="noreferrer"
                            className="btn secondary full-phone"
                        >
                            <Printer size={22} aria-hidden />
                            <span>Print the packing list</span>
                        </a>
                    }
                />
            </div>

            {order.status === 'cancelled' ? (
                <Note>
                    <b>This order was cancelled</b>
                    {order.cancelReason && <p>{order.cancelReason}</p>}
                </Note>
            ) : (
                <section className="card" aria-label="Where the order is">
                    <Tracker
                        at={AT[order.status] ?? 1}
                        steps={[
                            { label: 'Order placed', note: order.date.split(',')[0] },
                            { label: 'Paid', note: order.paidOn ?? 'Waiting' },
                            { label: 'Packing' },
                            { label: pickup ? 'Ready to pick up' : 'On the way', note: order.sentOn ?? undefined },
                            { label: pickup ? 'Picked up' : 'Delivered', note: order.arrivedOn ?? undefined },
                        ]}
                    />
                </section>
            )}

            <div className="master-detail">
                <div className="stack gap-6">
                    {order.status === 'awaiting_payment' && (
                        <WaitingForMoney order={order} busy={busy} run={run} next={next} />
                    )}
                    <Products order={order} busy={busy} next={next} />
                    {order.status === 'shipped' && (
                        <section className="card">
                            <h2>{pickup ? 'Did the store pick it up?' : 'Did it arrive?'}</h2>
                            {order.tracking && (
                                <p className="mt-2">
                                    {order.carrier}, tracking number <b className="break-all">{order.tracking}</b>
                                </p>
                            )}
                            <p className="mt-2 text-mute">
                                {pickup
                                    ? 'We emailed the store that the box is ready.'
                                    : 'Look at the page of the carrier, then finish the order here.'}
                            </p>
                            <Button full="phone" className="mt-4" disabled={busy} onClick={() => next()}>
                                {pickup ? 'Yes, it was picked up' : 'Yes, it was delivered'}
                            </Button>
                        </section>
                    )}
                    {order.status === 'delivered' && order.tracking && (
                        <section className="card">
                            <h2>How it was sent</h2>
                            <p className="mt-2">
                                {order.carrier}, tracking number <b className="break-all">{order.tracking}</b>
                            </p>
                        </section>
                    )}
                </div>

                <aside className="stack gap-6">
                    <section className="card">
                        <h2>{pickup ? 'The store picks it up' : 'Send to'}</h2>
                        <p className="mt-2">
                            <b>{order.store}</b>
                            {order.recipient && (
                                <>
                                    <br />
                                    {order.recipient}
                                </>
                            )}
                            {!pickup && (
                                <>
                                    <br />
                                    {order.shipToLabel}
                                </>
                            )}
                        </p>
                        {order.phone && (
                            <p className="mt-2">
                                <a href={telHref(order.phone)} className="font-bold text-link underline">
                                    {order.phone}
                                </a>
                            </p>
                        )}
                        {!pickup && <p className="mt-2">{order.ship}</p>}
                        {order.po && <p className="mt-2">The store’s own number (PO): {order.po}</p>}
                        {order.customerId && (
                            <p className="mt-2">
                                <Link
                                    href={`/admin/customers?selected=${order.customerId}`}
                                    className="inline-flex min-h-11 items-center font-bold text-link underline"
                                >
                                    Open this customer
                                </Link>
                            </p>
                        )}
                    </section>
                    {order.note && (
                        <section className="card">
                            <h2>Note from the store</h2>
                            <p className="mt-2">{order.note}</p>
                        </section>
                    )}
                    <section className="card">
                        <h2>Money</h2>
                        <div className="mt-4">
                            <OrderTotals order={order} />
                        </div>
                        {order.paymentRef && (
                            <p className="mt-4 text-mute">
                                {order.method === 'check' ? 'Check number' : 'Number of the payment'}:{' '}
                                {order.paymentRef}
                            </p>
                        )}
                        {order.checkPhoto && (
                            <p className="mt-2">
                                <a
                                    href={apiUrl(order.checkPhoto)}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex min-h-11 items-center font-bold text-link underline"
                                >
                                    See the photo of the check
                                </a>
                            </p>
                        )}
                    </section>
                    {can.admin && order.status !== 'cancelled' && (
                        <section className="card stack gap-3">
                            <h2>Something wrong?</h2>
                            {order.canCancel && (
                                <WithReason
                                    label="Why do you cancel it?"
                                    hint="The store reads this on its order page."
                                    placeholder="The store asked us to"
                                    send="Cancel the order"
                                    keep="No, keep it"
                                    danger
                                    kind="danger"
                                    full
                                    busy={busy}
                                    onSend={(reason) =>
                                        run(dispatch(cancelOrder({ number: order.number, reason })).unwrap())
                                    }
                                >
                                    Cancel this order
                                </WithReason>
                            )}
                            <p className="text-sm text-mute">
                                {order.paidOn
                                    ? order.method === 'card'
                                        ? 'To give money back, open this payment in Stripe. The card gets it in 5 to 10 days.'
                                        : 'To give money back, send it from your bank. The site can’t do that for Zelle and checks.'
                                    : 'The products go back on sale when you cancel.'}
                            </p>
                        </section>
                    )}
                </aside>
            </div>
            {order.events.length > 0 && (
                <section className="card">
                    <h2>What happened so far</h2>
                    <ol className="mt-2">
                        {order.events.map((e, i) => (
                            <li key={i} className="border-t border-line py-2.5 first:border-0">
                                <b>{e.to}</b> <span className="text-mute">{e.at}</span>
                                {e.note && <span className="block">{e.note}</span>}
                            </li>
                        ))}
                    </ol>
                </section>
            )}
        </>
    );
}

function WaitingForMoney({
    order,
    busy,
    run,
    next,
}: {
    order: Selected;
    busy: boolean;
    run: (change: Promise<unknown>) => void;
    next: () => void;
}) {
    const { can } = useSession();
    const dispatch = useAppDispatch();

    return (
        <section className="card important">
            <h2>Do not pack it yet</h2>
            <p className="mt-2">
                {order.method === 'card'
                    ? 'The card payment is not finished. It confirms itself, or the order is cancelled after an hour.'
                    : order.method === 'check'
                      ? order.checkPhoto || !can.admin
                          ? `The check of ${order.total} has to clear first.`
                          : `The store has to add a photo of its check for ${order.total}.`
                      : `The store has to send ${order.total} with Zelle first.`}
            </p>
            {order.storeSaidSent && (
                <p className="mt-2">The store said on {order.storeSaidSent} that the money is sent.</p>
            )}
            {order.holdExpired ? (
                <p className="mt-2 font-bold text-danger">It was not paid in time. The products are back on sale.</p>
            ) : (
                order.holdUntil && (
                    <p className="mt-2">
                        We hold the products until <b>{order.holdUntil}</b>.
                    </p>
                )
            )}
            {can.admin && order.method !== 'card' && (
                <div className="row top mt-4 gap-3">
                    <ButtonLink href="/admin/payments" full="phone">
                        Check the payment
                    </ButtonLink>
                    {order.canExtendHold && (
                        <Button
                            kind="secondary"
                            full="phone"
                            disabled={busy}
                            onClick={() => run(dispatch(extendHold(order.number)).unwrap())}
                        >
                            {order.holdExpired ? 'Hold the products again' : 'Hold the products longer'}
                        </Button>
                    )}
                    {order.next && (
                        <Confirm
                            kind="quiet"
                            disabled={busy}
                            question={`Did you see ${order.total} in the bank? The order moves to packing.`}
                            yes="Yes, it is paid"
                            no="Not yet"
                            onYes={next}
                        >
                            I know it is paid
                        </Confirm>
                    )}
                </div>
            )}
        </section>
    );
}

const PACKED = (number: string) => PACKED_TICKS + number;

function readPacked(number: string): number[] {
    try {
        const saved: unknown = JSON.parse(localStorage.getItem(PACKED(number)) ?? '[]');

        return Array.isArray(saved) ? saved.filter((n) => typeof n === 'number') : [];
    } catch {
        return [];
    }
}

/** What goes in the box. While the order is packed each line has a tick, kept on this device. */
function Products({
    order,
    busy,
    next,
}: {
    order: Selected;
    busy: boolean;
    next: (body?: Record<string, unknown>) => void;
}) {
    const packing = order.status === 'packing';
    const pickup = order.shipMethod === 'pickup';
    const [packed, setPacked] = useState<number[]>(() => readPacked(order.number));
    const [carrier, setCarrier] = useState('UPS');
    const [tracking, setTracking] = useState('');
    const [missing, setMissing] = useState(false);
    const left = order.lines.length - packed.length;

    useEffect(() => {
        try {
            if (packing && packed.length) {
                localStorage.setItem(PACKED(order.number), JSON.stringify(packed));
            } else {
                localStorage.removeItem(PACKED(order.number));
            }
        } catch {
            // Private windows may refuse. The ticks then last as long as the page is open.
        }
    }, [order.number, packing, packed]);

    const send = () => {
        if (order.needsTracking && !tracking.trim()) {
            setMissing(true);

            return;
        }
        next(order.needsTracking ? { carrier, tracking: tracking.trim() } : {});
    };
    const sendText = pickup ? 'It is ready, email the store' : 'Mark as sent and email the store';

    return (
        <>
            <section className="card">
                <h2>{packing ? '1. Put these in the box' : 'What is in this order'}</h2>
                {packing && (
                    <p className="text-mute" role="status">
                        Tick each line when it is in. {packed.length} of {order.lines.length} done.
                    </p>
                )}
                <ul className="mt-4">
                    {order.lines.map((l, i) => {
                        const line = (
                            <span className="row nowrap min-w-0 flex-1 gap-3">
                                {l.img ? (
                                    <LazyImage src={l.img} alt="" className="thumb" />
                                ) : (
                                    <span className="thumb" aria-hidden />
                                )}
                                <span className="min-w-0">
                                    <b>{l.name}</b>
                                    {l.item && <span className="block text-sm text-mute">Item {l.item}</span>}
                                </span>
                            </span>
                        );

                        return (
                            <li key={i} className="border-t border-line py-2.5">
                                <div className="row nowrap gap-3">
                                    {packing ? (
                                        <label className="check-row min-w-0 flex-1 items-center!">
                                            <input
                                                type="checkbox"
                                                checked={packed.includes(i)}
                                                onChange={(e) =>
                                                    setPacked(
                                                        e.target.checked
                                                            ? [...packed, i]
                                                            : packed.filter((n) => n !== i),
                                                    )
                                                }
                                            />
                                            {line}
                                        </label>
                                    ) : (
                                        line
                                    )}
                                    <b className="text-right text-xl">{l.amount}</b>
                                </div>
                                {l.colors && (
                                    <p className="mt-2 flex gap-2 rounded-[10px] bg-surface px-3.5 py-2.5">
                                        <Info size={22} className="shrink-0 text-link" aria-hidden />
                                        <span>
                                            <b>Colors:</b> {l.colors}
                                        </span>
                                    </p>
                                )}
                                {l.deal && <p className="mt-1 text-sm text-mute">{l.deal}</p>}
                            </li>
                        );
                    })}
                </ul>
                {order.status === 'paid' && (
                    <div className="mt-4">
                        <Button icon={Package} big full="phone" disabled={busy} onClick={() => next()}>
                            Start packing
                        </Button>
                        <p className="mt-2 text-sm text-mute">
                            The others see that you are on it, so nobody packs it twice.
                        </p>
                    </div>
                )}
            </section>
            {packing && (
                <section className="card">
                    <h2>{pickup ? '2. Tell the store' : '2. Send it'}</h2>
                    {order.needsTracking && (
                        <div className="form-grid mt-4">
                            <SelectField
                                label="Who takes the box?"
                                value={carrier}
                                onChange={(e) => setCarrier(e.target.value)}
                            >
                                {CARRIERS.map((c) => (
                                    <option key={c}>{c}</option>
                                ))}
                            </SelectField>
                            <TextField
                                label="Tracking number"
                                hint="On the shipping label, under the bars"
                                value={tracking}
                                maxLength={80}
                                autoComplete="off"
                                error={missing && !tracking.trim() ? 'Type the tracking number first.' : undefined}
                                onChange={(e) => setTracking(e.target.value)}
                            />
                        </div>
                    )}
                    <div className="mt-4">
                        {left > 0 && (tracking.trim() || !order.needsTracking) ? (
                            <Confirm
                                big
                                full="phone"
                                icon={Truck}
                                disabled={busy}
                                question={
                                    left === 1
                                        ? '1 line is not ticked yet. Is everything in the box?'
                                        : `${left} lines are not ticked yet. Is everything in the box?`
                                }
                                yes="Yes, everything is in"
                                no="Let me check"
                                onYes={send}
                            >
                                {sendText}
                            </Confirm>
                        ) : (
                            <Button big full="phone" icon={Truck} disabled={busy} onClick={send}>
                                {sendText}
                            </Button>
                        )}
                    </div>
                </section>
            )}
        </>
    );
}
