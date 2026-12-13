import { Head, Link } from '@inertiajs/react';
import { Elements, PaymentElement, useElements, useStripe } from '@stripe/react-stripe-js';
import { loadStripe } from '@stripe/stripe-js';
import { useMemo, useState } from 'react';
import { Btn } from '@/components/lw/ui';

type Props = { order: { number: string; total: string }; clientSecret: string | null; publishableKey: string | null; returnUrl?: string; error: string | null };

/** Card step: Stripe Payment Element. Card data goes straight to Stripe (docs/03 §6). */
export default function Pay({ order, clientSecret, publishableKey, returnUrl, error }: Props) {
    const stripePromise = useMemo(() => (publishableKey ? loadStripe(publishableKey) : null), [publishableKey]);

    return (
        <main className="mx-auto max-w-[640px] px-4 pt-10 pb-20">
            <Head title="Pay by card" />
            <Link href={`/account/orders/${order.number}`} className="text-sm font-semibold underline">
                Order {order.number}
            </Link>
            <h1 className="mt-2.5 font-display text-[44px] leading-none tracking-tight">Pay {order.total}</h1>
            <p className="mt-3 text-[15px] text-mute">Your stock is reserved. Enter your card to finish the order.</p>
            <div className="mt-6 rounded-[22px] border border-line p-6">
                {error || !clientSecret || !stripePromise ? (
                    <div className="rounded-2xl bg-blush px-4 py-3 text-sm text-[#111]" role="alert">
                        {error ?? 'Card payments are not configured.'}
                    </div>
                ) : (
                    <Elements stripe={stripePromise} options={{ clientSecret, appearance: { theme: 'stripe', variables: { colorPrimary: '#111111', borderRadius: '12px', fontFamily: 'Instrument Sans, system-ui, sans-serif' } } }}>
                        <CardForm total={order.total} returnUrl={returnUrl ?? window.location.origin} />
                    </Elements>
                )}
            </div>
            <p className="mt-4 text-xs text-mute">Card details are handled by Stripe and never stored on our servers.</p>
        </main>
    );
}

function CardForm({ total, returnUrl }: { total: string; returnUrl: string }) {
    const stripe = useStripe();
    const elements = useElements();
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<string | null>(null);

    const submit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!stripe || !elements) {
            return;
        }
        setBusy(true);
        const { error } = await stripe.confirmPayment({ elements, confirmParams: { return_url: returnUrl } });
        if (error) {
            setMessage(error.message ?? 'The payment did not go through.');
        }
        setBusy(false);
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-4">
            <PaymentElement options={{ layout: 'tabs' }} />
            {message && (
                <div className="text-sm text-danger" role="alert">
                    {message}
                </div>
            )}
            <Btn type="submit" size="lg" disabled={!stripe || busy}>
                {busy ? 'Processing…' : `Pay ${total} and place order`}
            </Btn>
        </form>
    );
}
