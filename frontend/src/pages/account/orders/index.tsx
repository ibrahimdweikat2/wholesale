import { RotateCcw, Truck } from 'lucide-react';
import { useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { LazyImage } from '@/components/lazy-image';
import { Link } from '@/components/link';
import { Button, ButtonLink } from '@/components/lw/kit';
import { OrderStatus } from '@/components/lw/order-status';
import { reorder } from '@/features/cart/cartThunks';

type Order = {
    number: string;
    date: string;
    thumbs: string[];
    items: string;
    total: string;
    status: string;
    statusLabel: string;
    /** The next step is ours to take: send the money, finish the card payment, add the photo of the check. */
    payNow: boolean;
};
type Props = {
    filters: { id: string; name: string; count: number }[];
    status: string;
    orders: { data: Order[]; prev: string | null; next: string | null };
};

export default function MyOrders({ filters, status, orders }: Props) {
    const [busy, setBusy] = useState<string | null>(null);
    const dispatch = useAppDispatch();

    const again = (number: string) => {
        setBusy(number);
        void dispatch(reorder(number)).finally(() => setBusy(null));
    };

    return (
        <>
            <Head title="My orders" />
            <h1>My orders</h1>
            <nav className="tabs" aria-label="Which orders">
                {filters
                    .filter((f) => f.count > 0 || f.id === 'all' || f.id === status)
                    .map((f) => (
                        <Link
                            key={f.id}
                            href={f.id === 'all' ? '/account/orders' : `/account/orders?status=${f.id}`}
                            aria-current={f.id === status ? 'page' : undefined}
                        >
                            {f.name} <b>{f.count}</b>
                        </Link>
                    ))}
            </nav>

            {orders.data.length === 0 ? (
                <div className="card stack items-start">
                    <h2>{status === 'all' ? 'No orders yet' : 'No orders here'}</h2>
                    <p>
                        {status === 'all'
                            ? 'Your orders show up here after you place the first one.'
                            : 'Choose “All” to see your other orders.'}
                    </p>
                    <ButtonLink href={status === 'all' ? '/catalog' : '/account/orders'}>
                        {status === 'all' ? 'Look at the products' : 'See all my orders'}
                    </ButtonLink>
                </div>
            ) : (
                <ul className="flow-2">
                    {orders.data.map((o) => (
                        <li key={o.number} className="card flex flex-col justify-between gap-4">
                            <div className="row spread top">
                                <div>
                                    <h2 className="text-[1.3125rem]">
                                        <Link href={`/account/orders/${o.number}`} className="underline">
                                            Order {o.number}
                                        </Link>
                                    </h2>
                                    <p className="text-mute">
                                        {o.date} · {o.items}
                                    </p>
                                </div>
                                <div className="row gap-3">
                                    <OrderStatus status={o.status} label={o.statusLabel} />
                                    <b className="text-[1.3125rem] tabular-nums">{o.total}</b>
                                </div>
                            </div>
                            <div className="row spread">
                                <div className="row gap-2">
                                    {o.thumbs.map((t) => (
                                        <LazyImage key={t} src={t} alt="" className="thumb" />
                                    ))}
                                </div>
                                <div className="row gap-2">
                                    {o.payNow ? (
                                        <ButtonLink
                                            href={`/account/orders/${o.number}`}
                                            aria-label={`Pay order ${o.number}`}
                                        >
                                            Pay now
                                        </ButtonLink>
                                    ) : o.status === 'shipped' ? (
                                        <ButtonLink
                                            href={`/account/orders/${o.number}`}
                                            kind="secondary"
                                            icon={Truck}
                                            aria-label={`Track the box of order ${o.number}`}
                                        >
                                            Track the box
                                        </ButtonLink>
                                    ) : null}
                                    {o.status !== 'awaiting_payment' && (
                                        <Button
                                            kind="secondary"
                                            icon={RotateCcw}
                                            disabled={busy !== null}
                                            aria-label={`Add these to my cart, order ${o.number}`}
                                            onClick={() => again(o.number)}
                                        >
                                            {busy === o.number ? 'Adding…' : 'Add these to my cart'}
                                        </Button>
                                    )}
                                </div>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {(orders.prev || orders.next) && (
                <nav className="row gap-3" aria-label="More orders">
                    {orders.prev && (
                        <ButtonLink href={orders.prev} kind="secondary">
                            Newer orders
                        </ButtonLink>
                    )}
                    {orders.next && (
                        <ButtonLink href={orders.next} kind="secondary">
                            Older orders
                        </ButtonLink>
                    )}
                </nav>
            )}
        </>
    );
}
