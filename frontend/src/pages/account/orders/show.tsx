import { Check, CreditCard, Printer, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { LazyImage } from '@/components/lazy-image';
import { Link } from '@/components/link';
import { CheckPhotoField } from '@/components/lw/check-photo-field';
import { Confirm } from '@/components/lw/confirm';
import { useContact } from '@/components/lw/contact';
import { HoldEnded } from '@/components/lw/hold-ended';
import { Button, ButtonLink, DataTable, HowSteps, Note, Tracker } from '@/components/lw/kit';
import { OrderStatus } from '@/components/lw/order-status';
import { CopyButton, OrderTotals } from '@/components/lw/order-summary';
import { cancelOrder, sayMoneySent, uploadCheckPhoto } from '@/features/account/accountThunks';
import { reorder } from '@/features/cart/cartThunks';
import type { OrderDetail } from '@/types';

type Pay = {
    method: 'zelle' | 'check';
    total: string;
    /** Null while the owner has not filled it in. */
    zelleTo: string | null;
    zelleName: string | null;
    checkTo: string | null;
    checkPhoto: string | null;
    canUploadCheck: boolean;
    canSaySent: boolean;
    /** "Tuesday, December 22" */
    sentOn: string | null;
    holdUntil: string | null;
    /** Not paid in time: the products are back on sale. */
    holdExpired: boolean;
};
type Props = {
    order: OrderDetail;
    placedBy: string | null;
    canCancel: boolean;
    pay: Pay | null;
    canPayCard: boolean;
};

const TRACK: Record<string, (number: string) => string> = {
    UPS: (n) => `https://www.ups.com/track?tracknum=${n}`,
    FedEx: (n) => `https://www.fedex.com/fedextrack/?trknbr=${n}`,
    USPS: (n) => `https://tools.usps.com/go/TrackConfirmAction?tLabels=${n}`,
};
/** Where the order is: how many steps are behind it. */
const AT: Record<string, number> = { awaiting_payment: 1, paid: 2, packing: 2, shipped: 3, delivered: 5 };

export default function OrderShow({ order, placedBy, canCancel, pay, canPayCard }: Props) {
    const dispatch = useAppDispatch();
    const { words } = useContact();
    const [busy, setBusy] = useState(false);
    const pickup = order.shipMethod === 'pickup';
    const cancelled = order.status === 'cancelled';
    const link = order.carrier && order.tracking && TRACK[order.carrier]?.(encodeURIComponent(order.tracking));

    const run = (action: Promise<unknown>) => {
        setBusy(true);
        void action.finally(() => setBusy(false));
    };

    return (
        <>
            <Head title={`Order ${order.number}`} />
            <div>
                <Link href="/account/orders" className="font-bold text-link underline print:hidden">
                    Back to my orders
                </Link>
                <div className="row mt-2 gap-4">
                    <h1>Order {order.number}</h1>
                    <OrderStatus status={order.status} label={order.buyerStatus} />
                </div>
                <p className="mt-2 text-mute">
                    Placed on {order.date}
                    {placedBy && ` by ${placedBy}`}
                    {order.po && ` · Your PO number: ${order.po}`}
                </p>
            </div>

            {cancelled ? (
                <Note tone="info">
                    <b>This order was cancelled.</b>
                    {order.cancelReason && <p>{order.cancelReason}</p>}
                </Note>
            ) : (
                <div className="flow-2 align-top print:hidden">
                    {pay && <PayCard order={order} pay={pay} busy={busy} run={run} />}
                    {canPayCard && (
                        <section className="card important">
                            <h2>Your card payment is not finished</h2>
                            <p className="mt-2">
                                Pay {order.total} to finish this order. If it is not paid within an hour, the order is
                                cancelled and you can order again.
                            </p>
                            <ButtonLink
                                href={`/checkout/orders/${order.number}/pay`}
                                icon={CreditCard}
                                full="phone"
                                className="mt-6"
                            >
                                Pay by card
                            </ButtonLink>
                        </section>
                    )}
                    {order.tracking && (
                        <section className="card important">
                            <h2>
                                {order.status === 'delivered' ? 'Your box was delivered' : 'Your box is on the way'}
                            </h2>
                            <p className="mt-2">
                                {order.carrier} brings it. Tracking number:{' '}
                                <b className="break-all">{order.tracking}</b>
                            </p>
                            <div className="row mt-2 gap-3">
                                <CopyButton text={order.tracking}>Copy the number</CopyButton>
                                {link && (
                                    <a href={link} target="_blank" rel="noreferrer" className="btn small mt-2">
                                        See where it is
                                        <span className="sr-only"> (opens the page of {order.carrier})</span>
                                    </a>
                                )}
                            </div>
                        </section>
                    )}
                    <section className={pay || canPayCard || order.tracking ? 'card' : 'card all'}>
                        <h2>Where is my order?</h2>
                        <div className="mt-6">
                            <Tracker
                                upright={Boolean(pay || canPayCard || order.tracking)}
                                at={AT[order.status] ?? 1}
                                steps={[
                                    { label: 'Order placed', note: order.date },
                                    {
                                        label: 'Payment confirmed',
                                        note:
                                            order.status !== 'awaiting_payment'
                                                ? 'Done'
                                                : pay?.sentOn
                                                  ? 'We are looking for it'
                                                  : pay?.checkPhoto
                                                    ? 'Waiting for the bank'
                                                    : 'Waiting for you',
                                    },
                                    { label: 'Packing' },
                                    pickup ? { label: 'Ready to pick up' } : { label: 'On the way' },
                                    { label: pickup ? 'Picked up' : 'Delivered' },
                                ]}
                            />
                        </div>
                    </section>
                </div>
            )}

            <section className="card">
                <h2>What you ordered</h2>
                <div className="mt-4">
                    <DataTable
                        caption="Products in this order"
                        minWidth={560}
                        columns={[
                            { label: 'Product', width: 46 },
                            { label: 'How many', width: 22 },
                            { label: 'Price', width: 16, right: true },
                            { label: 'Total', width: 16, right: true },
                        ]}
                        rows={order.lines.map((l, i) => ({
                            key: i,
                            cells: [
                                <span key="p" className="row nowrap gap-3">
                                    {l.img ? (
                                        <LazyImage src={l.img} alt="" className="thumb" />
                                    ) : (
                                        <span className="thumb" />
                                    )}
                                    <span>
                                        {l.name}
                                        {l.item && (
                                            <span className="block text-sm font-normal text-mute">Item {l.item}</span>
                                        )}
                                    </span>
                                </span>,
                                <span key="q">
                                    {l.amount}
                                    {l.colors && <span className="block text-sm text-mute">{l.colors}</span>}
                                    {l.deal && <span className="block text-sm font-bold text-ok">{l.deal}</span>}
                                </span>,
                                l.eachText,
                                <span key="t">
                                    {l.t}
                                    {l.was && (
                                        <s className="block text-sm text-mute">
                                            <span className="sr-only">Before the offer: </span>
                                            {l.was}
                                        </s>
                                    )}
                                </span>,
                            ],
                        }))}
                    />
                </div>
                <div className="grid-2 one-on-phone mt-6">
                    <div>
                        <h3>{pickup ? 'You pick it up' : 'Send to'}</h3>
                        <p>{order.shipToLabel}</p>
                        {order.shipMethod !== 'pickup' && <p className="mt-2">{order.ship}</p>}
                        <h3 className="mt-4">Paid with</h3>
                        <p>{order.pay}</p>
                    </div>
                    <div>
                        <OrderTotals order={order} />
                    </div>
                </div>
            </section>

            <div className="row top gap-3 print:hidden">
                {order.status !== 'awaiting_payment' && (
                    <Button
                        kind="secondary"
                        icon={RotateCcw}
                        full="phone"
                        disabled={busy}
                        onClick={() => run(dispatch(reorder(order.number)))}
                    >
                        Add these to my cart
                    </Button>
                )}
                <Button kind="secondary" icon={Printer} full="phone" onClick={() => window.print()}>
                    Print this order
                </Button>
                {canCancel && (
                    <Confirm
                        kind="danger"
                        full="phone"
                        disabled={busy}
                        question={
                            pay?.method === 'zelle'
                                ? 'Cancel this order? Do this only if you did not send the money.'
                                : 'Cancel this order? We will not use the photo of your check.'
                        }
                        yes="Yes, cancel the order"
                        onYes={() => run(dispatch(cancelOrder(order.number)))}
                    >
                        Cancel this order
                    </Confirm>
                )}
            </div>
            {words && <p className="text-mute print:hidden">Is something wrong with this order? You can {words}.</p>}
        </>
    );
}

function PayCard({
    order,
    pay,
    busy,
    run,
}: {
    order: OrderDetail;
    pay: Pay;
    busy: boolean;
    run: (action: Promise<unknown>) => void;
}) {
    const dispatch = useAppDispatch();
    const hold = pay.holdUntil && (
        <p className="mt-2">
            We hold your products until <b>{pay.holdUntil}</b>.
        </p>
    );

    const sent = pay.canSaySent && (
        <Button
            icon={Check}
            full="phone"
            className="mt-6"
            disabled={busy}
            onClick={() => run(dispatch(sayMoneySent(order.number)))}
        >
            I sent the money
        </Button>
    );

    if (pay.holdExpired && !pay.sentOn && !pay.checkPhoto) {
        return (
            <section className="card important">
                <HoldEnded />
                {sent && (
                    <>
                        <p className="mt-6">Did you send {pay.total} already? Then tell us, and we look for it.</p>
                        {sent}
                    </>
                )}
            </section>
        );
    }

    if (pay.method === 'zelle') {
        return pay.sentOn ? (
            <section className="card important">
                <h2>We are looking for your payment</h2>
                <p className="mt-2">
                    You told us on {pay.sentOn} that you sent {pay.total} with Zelle. We email you when it arrives. You
                    have nothing more to do.
                </p>
            </section>
        ) : (
            <section className="card important">
                <h2>Send {pay.total} with Zelle</h2>
                {hold}
                <div className="mt-4">
                    <HowSteps
                        steps={[
                            pay.zelleTo ? (
                                <>
                                    In your bank app, send <b>{pay.total}</b> to{' '}
                                    <b className="break-words">{pay.zelleTo}</b>
                                    {pay.zelleName && ` (${pay.zelleName})`}.
                                    <br />
                                    <CopyButton text={pay.zelleTo}>Copy the address</CopyButton>
                                </>
                            ) : (
                                `Ask us where to send the ${pay.total}. We cannot show it here right now.`
                            ),
                            <>
                                Write <b>{order.number}</b> in the memo.
                                <br />
                                <CopyButton text={order.number}>Copy the order number</CopyButton>
                            </>,
                            'Press the button below, so we look for it right away.',
                        ]}
                    />
                </div>
                {sent}
            </section>
        );
    }

    return (
        <section className="card important">
            <h2>{pay.checkPhoto ? 'We have the photo of your check' : 'Add a photo of your check'}</h2>
            <p className="mt-2">
                {pay.checkPhoto
                    ? `You have nothing more to do, and nothing to mail. We ship when the check for ${pay.total} clears, usually after 3 to 5 business days.`
                    : `Write a check for ${pay.total}${pay.checkTo ? ` to ${pay.checkTo}` : ''} and take a photo of the front. You do not mail it.`}
            </p>
            {!pay.checkPhoto && hold}
            {pay.canUploadCheck && (
                <div className="mt-4">
                    <CheckPhotoField
                        current={pay.checkPhoto}
                        busy={busy}
                        onPick={(photo) => run(dispatch(uploadCheckPhoto({ number: order.number, photo })))}
                    />
                </div>
            )}
        </section>
    );
}
