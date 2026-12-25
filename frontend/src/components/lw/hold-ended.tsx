import { useContact } from '@/components/lw/contact';

/** In place of how to pay, when an order was not paid in time: its products may be sold by now. */
export function HoldEnded() {
    const { words } = useContact();

    return (
        <>
            <h2>Please ask us before you pay</h2>
            <p className="mt-2">
                We are not holding the products of this order any more, because the payment did not arrive in time. Ask
                us first if we still have them{words ? <>: {words}.</> : '. You can answer any of our emails.'}
            </p>
        </>
    );
}
