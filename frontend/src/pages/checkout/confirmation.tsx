import { Check } from 'lucide-react';
import { Head } from '@/components/head';
import { useContact } from '@/components/lw/contact';
import { HoldEnded } from '@/components/lw/hold-ended';
import { ButtonLink, HowSteps, Note, Tracker } from '@/components/lw/kit';
import { CopyButton } from '@/components/lw/order-summary';
import { useSession } from '@/hooks/use-session';
import { plural } from '@/lib/money';

type Props = {
    order: {
        number: string;
        total: string;
        method: 'card' | 'zelle' | 'check';
        paid: boolean;
        /** "Today" or "December 19" */
        placedOn: string;
        holdUntil: string | null;
        /** Not paid in time: the products are back on sale. */
        holdExpired: boolean;
    };
    pay: { zelleTo: string | null; zelleName: string | null; holdDays: number };
    pickup: boolean;
    express: boolean;
};

export default function Confirmation({ order, pay, pickup, express }: Props) {
    const { store, auth } = useSession();
    const { words } = useContact();
    const zelle = order.method === 'zelle';
    const check = order.method === 'check';
    const waiting = zelle ? 'Waiting for you' : check ? '3 to 5 business days' : 'Waiting for your bank';

    return (
        <div className="page-wrap pb-[60px]">
            <Head title={`Order ${order.number} placed`} />
            <div className="row top nowrap mt-8">
                <span className="number-badge size-[52px]! bg-ok!">
                    <Check size={30} aria-hidden />
                </span>
                <div>
                    <h1>Your order is placed</h1>
                    <p className="lead mt-2">
                        Order number <b className="text-ink">{order.number}</b>. We sent the details to{' '}
                        {auth.user?.email ?? 'your email'}.
                    </p>
                </div>
            </div>

            <div className="split even mt-6">
                <section className="card important">
                    {order.holdExpired && !order.paid ? (
                        <HoldEnded />
                    ) : zelle && !order.paid && pay.zelleTo ? (
                        <>
                            <h2>Now send {order.total} with Zelle</h2>
                            <div className="mt-4">
                                <HowSteps
                                    steps={[
                                        'Open the Zelle page in your bank app.',
                                        <>
                                            Send the money to <b className="break-words">{pay.zelleTo}</b>
                                            {pay.zelleName && ` (${pay.zelleName})`}.
                                            <br />
                                            <CopyButton text={pay.zelleTo}>Copy the address</CopyButton>
                                        </>,
                                        <>
                                            Write <b>{order.number}</b> in the memo, so we know it is yours.
                                            <br />
                                            <CopyButton text={order.number}>Copy the order number</CopyButton>
                                        </>,
                                        <>
                                            Then open your order here and press <b>I sent the money</b>.
                                        </>,
                                    ]}
                                />
                            </div>
                            {order.holdUntil && (
                                <Note tone="wait" className="mt-6">
                                    <b>Please pay by {order.holdUntil}.</b>
                                    <p>
                                        We hold your products for {plural(pay.holdDays, 'business day')}. After that
                                        they go back on sale.
                                    </p>
                                </Note>
                            )}
                        </>
                    ) : zelle && !order.paid ? (
                        <>
                            <h2>Ask us how to pay {order.total}</h2>
                            <p className="mt-4">We cannot show you where to send the money right now.</p>
                        </>
                    ) : check && !order.paid ? (
                        <>
                            <h2>We have the photo of your check</h2>
                            <p className="mt-4">
                                You have nothing more to do, and nothing to mail. We ship when the check for{' '}
                                {order.total} clears, usually after 3 to 5 business days.
                            </p>
                            <p className="mt-3">
                                If we cannot read the photo, we write to you and you can add a new one.
                            </p>
                        </>
                    ) : order.paid ? (
                        <>
                            <h2>Your payment of {order.total} arrived</h2>
                            <p className="mt-4">
                                You have nothing more to do. We are packing your order
                                {pickup ? ' and email you when it is ready.' : ' and email you the tracking number.'}
                            </p>
                        </>
                    ) : (
                        <>
                            <h2>Your bank is checking the payment</h2>
                            <p className="mt-4">
                                This can take a few minutes. We email you as soon as the {order.total} arrive. You do
                                not need to pay again.
                            </p>
                        </>
                    )}
                    {words && <p className="mt-6 text-mute">Do you need help? You can {words}.</p>}
                </section>

                <section className="card">
                    <h2>What happens after that</h2>
                    <div className="mt-6">
                        <Tracker
                            upright
                            at={order.paid ? 2 : 1}
                            steps={[
                                { label: 'Order placed', note: order.placedOn },
                                { label: 'Payment confirmed', note: order.paid ? 'Done' : waiting },
                                { label: 'Packing', note: store.handling.replace('–', ' to ') },
                                pickup
                                    ? { label: 'Ready to pick up', note: 'We email you' }
                                    : {
                                          label: 'On the way',
                                          note: express ? '1 to 2 business days' : '3 to 5 business days',
                                      },
                                { label: pickup ? 'Picked up' : 'Delivered', note: ' ' },
                            ]}
                        />
                    </div>
                    <div className="row mt-4 gap-3">
                        <ButtonLink href={`/account/orders/${order.number}`} kind="secondary" full="phone">
                            See my order
                        </ButtonLink>
                        <ButtonLink href="/catalog" kind="quiet" full="phone">
                            Go back to the products
                        </ButtonLink>
                    </div>
                </section>
            </div>
        </div>
    );
}
