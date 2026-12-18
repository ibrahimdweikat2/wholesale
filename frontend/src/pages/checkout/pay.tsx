import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { Elements, PaymentElement, useElements, useStripe } from '@stripe/react-stripe-js';
import { loadStripe, type StripePaymentElementOptions } from '@stripe/stripe-js';
import { useMemo, useState } from 'react';
import { Btn } from '@/components/lw/ui';

type Props = {
    order: { number: string; total: string };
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

const UNAVAILABLE = 'The card form did not load. Check your connection or ad blocker, then reload the page.';

/** Card step: Stripe Payment Element. Card data goes straight to Stripe (docs/03 §6). */
export default function Pay({ order, clientSecret, publishableKey, returnUrl, payBy, declined, error }: Props) {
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
    const problem = error ?? (blocked ? UNAVAILABLE : !clientSecret || !stripePromise ? 'Card payments are not configured.' : null);

    return (
        <main className="mx-auto max-w-[640px] px-4 pt-10 pb-20">
            <Head title="Pay by card" />
            <Link href={`/account/orders/${order.number}`} className="text-sm font-semibold underline">
                Order {order.number}
            </Link>
            <h1 className="mt-2.5 font-display text-[44px] leading-none tracking-tight">Pay {order.total}</h1>
            <p className="mt-3 text-[15px] text-mute">
                {payBy
                    ? `Your stock is reserved until ${new Date(payBy).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })}. Enter your card to finish the order.`
                    : 'Enter your card to finish the order.'}
            </p>
            <div className="mt-6 rounded-[22px] border border-line p-6">
                {problem ? (
                    <div className="rounded-2xl bg-blush px-4 py-3 text-sm text-[#111]" role="alert">
                        {problem}
                    </div>
                ) : (
                    <Elements stripe={stripePromise} options={{ clientSecret: clientSecret!, appearance: { theme: 'stripe', variables: { colorPrimary: '#111111', borderRadius: '12px', fontFamily: 'Instrument Sans, system-ui, sans-serif' } } }}>
                        <CardForm total={order.total} returnUrl={returnUrl} declined={declined} />
                    </Elements>
                )}
            </div>
            <p className="mt-4 text-xs text-mute">Card details are handled by Stripe and never stored on our servers.</p>
        </main>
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
        <form onSubmit={submit} className="flex flex-col gap-4">
            <PaymentElement options={FORM} onReady={() => setReady(true)} onLoadError={() => setMessage(UNAVAILABLE)} />
            {message && (
                <div className="text-sm text-danger" role="alert">
                    {message}
                </div>
            )}
            <Btn type="submit" size="lg" disabled={!stripe || !ready || busy}>
                {busy ? 'Processing…' : `Pay ${total} and place order`}
            </Btn>
        </form>
    );
}
