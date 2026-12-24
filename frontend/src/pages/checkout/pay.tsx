import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { Elements, PaymentElement, useElements, useStripe } from '@stripe/react-stripe-js';
import { loadStripe, type Appearance, type StripePaymentElementOptions } from '@stripe/stripe-js';
import { Lock } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Button, Help, Note } from '@/components/lw/kit';
import { MiniLines, OrderTotals } from '@/components/lw/order-summary';
import type { OrderDetail } from '@/types';

type Props = {
    order: OrderDetail;
    /** How long an unpaid card order keeps its stock. */
    minutes: number;
    clientSecret: string | null;
    publishableKey: string | null;
    returnUrl: string;
    /** When the unpaid order is cancelled and its stock released. */
    payBy: string | null;
    /** Why the last attempt failed. */
    declined: string | null;
    error: string | null;
};

/** Without Link the form is the card alone: Link also adds bank and Klarna tabs. Stores are in the US, so ask for a ZIP code. */
const FORM: StripePaymentElementOptions = {
    layout: 'tabs',
    wallets: { link: 'never' },
    defaultValues: { billingDetails: { address: { country: 'US' } } },
};

/** The card fields live in a frame of Stripe, which cannot read our styles: it gets the same colors as text. */
const look = (): Appearance => {
    const color = (name: string) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();

    return {
        theme: 'stripe',
        variables: {
            colorPrimary: color('--lw-accent'),
            colorText: color('--lw-ink'),
            colorDanger: color('--lw-danger'),
            borderRadius: '10px',
            fontFamily: 'Atkinson Hyperlegible Next, system-ui, sans-serif',
            fontSizeBase: '17px',
        },
    };
};

const UNAVAILABLE = 'The card form did not load. Check your connection or ad blocker, then reload the page.';

/** Card step: Stripe Payment Element. Card data goes straight to Stripe (docs/03 §6). */
export default function Pay({
    order,
    minutes,
    clientSecret,
    publishableKey,
    returnUrl,
    payBy,
    declined,
    error,
}: Props) {
    const [blocked, setBlocked] = useState(false);
    const stripePromise = useMemo(
        () =>
            publishableKey
                ? loadStripe(publishableKey).catch(() => {
                      setBlocked(true);
                      return null;
                  })
                : null,
        [publishableKey],
    );
    const problem =
        error ?? (blocked ? UNAVAILABLE : !clientSecret || !stripePromise ? 'Card payments are not configured.' : null);

    return (
        <div className="page-wrap pb-[60px]">
            <Head title="Pay by card" />
            <p className="mt-6">
                <Link href={`/account/orders/${order.number}`} className="font-bold text-link underline">
                    See order {order.number}
                </Link>
            </p>
            <h1 className="mt-2">Pay {order.total} by card</h1>
            <p className="lead mt-2">
                Order {order.number}. This is the last step.
                {payBy &&
                    ` We keep your products until ${new Date(payBy).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })}.`}
            </p>
            <div className="split mt-6">
                <div className="stack gap-6">
                    <div className="card">
                        {problem ? (
                            <Note tone="bad" role="alert">
                                <b>You can’t pay by card right now.</b>
                                <p>{problem}</p>
                            </Note>
                        ) : (
                            <Elements
                                stripe={stripePromise}
                                options={{ clientSecret: clientSecret!, appearance: look() }}
                            >
                                <CardForm total={order.total} returnUrl={returnUrl} declined={declined} />
                            </Elements>
                        )}
                    </div>
                    <Help title="What if my card is declined?" open={!!declined}>
                        <p>
                            Nothing is charged. You can try another card on this page. We keep your products for{' '}
                            {minutes} minutes. After that the order is cancelled, and you can place it again and pay
                            another way.
                        </p>
                    </Help>
                </div>
                <aside className="card" aria-label="Your order">
                    <h2 className="text-[1.3125rem]">Your order</h2>
                    <div className="mt-4">
                        <MiniLines
                            lines={order.lines.map((l, i) => ({
                                key: i,
                                image: l.img,
                                name: l.name,
                                text: l.amount,
                                total: l.t,
                            }))}
                        />
                    </div>
                    <hr />
                    <OrderTotals order={order} />
                </aside>
            </div>
        </div>
    );
}

function CardForm({ total, returnUrl, declined }: { total: string; returnUrl: string; declined: string | null }) {
    const stripe = useStripe();
    const elements = useElements();
    const [ready, setReady] = useState(false);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState(declined);

    const submit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!stripe || !elements) {
            return;
        }
        setBusy(true);
        setMessage(null);
        // On success Stripe opens returnUrl, so the code below runs only when the card was not charged.
        const { error } = await stripe.confirmPayment({ elements, confirmParams: { return_url: returnUrl } });
        if (error.code === 'payment_intent_unexpected_state') {
            // Paid in another tab, or the order was cancelled meanwhile: the server knows where to go.
            window.location.reload();
            return;
        }
        setMessage(error.message ?? 'The payment did not go through.');
        setBusy(false);
    };

    return (
        <form onSubmit={submit} className="stack gap-6">
            <PaymentElement options={FORM} onReady={() => setReady(true)} onLoadError={() => setMessage(UNAVAILABLE)} />
            <div role="alert" className="empty:hidden">
                {message && (
                    <Note tone="bad">
                        <b>The payment did not go through.</b>
                        <p>{message}</p>
                    </Note>
                )}
            </div>
            <Button type="submit" big full icon={Lock} disabled={!stripe || !ready || busy}>
                {busy ? 'Paying…' : `Pay ${total}`}
            </Button>
            <p className="text-mute">Stripe handles the payment. AMANA never sees or keeps your card number.</p>
        </form>
    );
}
