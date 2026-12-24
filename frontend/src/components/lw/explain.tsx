import { Help } from '@/components/lw/kit';
import { useSession } from '@/hooks/use-session';
import { shortMoney } from '@/lib/money';
import { payWords } from '@/lib/store-text';

/** Answers that more than one page gives, so they always say the same (docs/01, owner rules). */

export function EinHelp({ open, white }: { open?: boolean; white?: boolean }) {
    return (
        <Help title="What is an EIN and where do I find it?" open={open} white={white}>
            <p>
                It is the 9-digit tax number of your business, like 12-3456789. It is not your own Social Security
                number. Find it on the letter the IRS sent you (form CP 575), or on your last business tax return.
            </p>
        </Help>
    );
}

export function CertificateHelp({ open, white }: { open?: boolean; white?: boolean }) {
    return (
        <Help title="What is a resale certificate and how do I get one?" open={open} white={white}>
            <p>
                It is a paper that says you buy products to sell them. You get the form from the tax office of your
                state; in Texas it is form 01-339. You fill it in and sign it yourself.
            </p>
            <p>It is optional. With it on file you do not pay sales tax.</p>
        </Help>
    );
}

export function MinimumHelp({ white }: { white?: boolean }) {
    const { store } = useSession();

    return store.minimum > 0 ? (
        <Help title={`What does a ${shortMoney(store.minimum)} smallest order mean?`} white={white}>
            <p>
                The products in your cart must add up to {shortMoney(store.minimum)} or more before you can check out.
                You can mix any products. The cart shows how much is left.
            </p>
        </Help>
    ) : null;
}

export function useStoreFacts() {
    const { store } = useSession();

    return { pay: payWords(store), minimum: shortMoney(store.minimum), sla: store.approvalSla || '1 business day' };
}
