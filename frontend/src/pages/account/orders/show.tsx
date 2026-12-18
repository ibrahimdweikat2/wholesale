import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { uploadCheckPhoto } from '@/features/account/accountThunks';
import { reorder } from '@/features/cart/cartThunks';
import type { OrderDetailData } from '@/components/lw/order-detail';
import { OrderLines, OrderSteps, OrderTotals } from '@/components/lw/order-detail';
import { CheckPhotoField } from '@/components/lw/check-photo-field';
import { Btn, Pill } from '@/components/lw/ui';
import { useState } from 'react';

type Props = {
    order: OrderDetailData;
    pay: { method: string; text: string; checkPhoto: string | null; canUploadCheck: boolean; holdUntil: string | null } | null;
    canPayCard: boolean;
};

export default function OrderShow({ order, pay, canPayCard }: Props) {
    const dispatch = useAppDispatch();
    const [uploading, setUploading] = useState(false);

    return (
        <>
            <Head title={`Order ${order.number}`} />
            <Link href="/account/orders" className="text-sm font-semibold underline">
                All orders
            </Link>
            <div className="mt-2.5 flex flex-wrap items-center justify-between gap-3">
                <h1 className="font-display text-[44px] leading-none tracking-tight">Order {order.number}</h1>
                <Pill color={order.color}>{order.buyerStatus}</Pill>
            </div>
            <p className="mt-2 text-[15px] text-mute">
                Placed {order.date} · {order.pay} · {order.ship}
            </p>

            {pay && (
                <div className="mt-6 rounded-[22px] bg-peach px-6 py-5 text-[15px] leading-relaxed text-[#111]">
                    <div className="text-[13px] font-semibold tracking-[1px]">{pay.checkPhoto ? 'PAYMENT' : 'HOW TO PAY'} · {pay.method.toUpperCase()}</div>
                    <div className="mt-1.5">{pay.text}</div>
                    {pay.canUploadCheck && (
                        <div className="mt-3 max-w-[560px]">
                            <CheckPhotoField
                                current={pay.checkPhoto}
                                busy={uploading}
                                onPick={(photo) => {
                                    setUploading(true);
                                    void dispatch(uploadCheckPhoto({ number: order.number, photo })).finally(() => setUploading(false));
                                }}
                            />
                        </div>
                    )}
                    {pay.holdUntil && <div className="mt-2 text-sm font-semibold">Your stock is held until {pay.holdUntil}.</div>}
                </div>
            )}
            {canPayCard && (
                <div className="mt-6 flex flex-wrap items-center gap-3 rounded-[22px] bg-peach px-6 py-5 text-[#111]">
                    <span className="flex-1 text-[15px]">The card payment for this order is not finished.</span>
                    <Link href={`/checkout/orders/${order.number}/pay`} className="btn inline-flex h-11 items-center rounded-full bg-[#111] px-5 text-sm font-semibold text-white">
                        Pay by card
                    </Link>
                </div>
            )}

            <div className="mt-6 grid gap-5 lg:grid-cols-[1.4fr_1fr]">
                <section className="rounded-[22px] border border-line p-5">
                    <h2 className="mb-3.5 text-lg font-semibold">Items</h2>
                    <OrderLines lines={order.lines} />
                    <div className="mt-4">
                        <OrderTotals order={order} />
                    </div>
                </section>
                <section className="flex flex-col gap-4 rounded-[22px] bg-surface p-5">
                    <OrderSteps steps={order.steps} />
                    <div className="text-sm leading-relaxed">
                        <b className="font-semibold">{order.shipMethod === 'pickup' ? 'Pickup' : 'Ship to'}</b>
                        <br />
                        {order.shipToLabel}
                    </div>
                    {order.tracking && (
                        <div className="text-sm">
                            <b className="font-semibold">Tracking</b>
                            <br />
                            {order.carrier} · {order.tracking}
                        </div>
                    )}
                    {order.po && <div className="text-sm">PO {order.po}</div>}
                    {order.cancelReason && <div className="text-sm text-danger">Cancelled: {order.cancelReason}</div>}
                    {['delivered', 'shipped', 'paid', 'packing'].includes(order.status) && (
                        <Btn variant="outline" onClick={() => void dispatch(reorder(order.number))}>
                            Reorder these items
                        </Btn>
                    )}
                </section>
            </div>
        </>
    );
}
