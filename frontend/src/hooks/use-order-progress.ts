import { useSession } from '@/hooks/use-session';
import { money, shortMoney } from '@/lib/money';

/** How far a cart is from the smallest order and from free shipping, in words and as a part of the way. */
export function orderProgress(total: number, minimum: number, freeShipping: number) {
    const missing = Math.max(0, minimum - total);
    const toFree = freeShipping > 0 ? Math.max(0, freeShipping - total) : null;

    return {
        missing,
        toFree,
        reached: missing === 0,
        /** The goal the bar shows: first the minimum, then free shipping. */
        part: missing ? total / minimum : toFree ? total / freeShipping : 1,
        barLabel: missing
            ? `${Math.floor((total / minimum) * 100)} percent of the smallest order`
            : toFree
              ? `${Math.floor((total / freeShipping) * 100)} percent of the way to free shipping`
              : 'You reached free shipping',
        minimumText: missing
            ? `Add ${money(missing)} more to check out. The smallest order is ${shortMoney(minimum)}.`
            : `Minimum of ${shortMoney(minimum)} reached. You can check out.`,
        freeText:
            toFree === null ? null : toFree ? `Add ${money(toFree)} more and shipping is free.` : 'Shipping is free.',
    };
}

export function useOrderProgress() {
    const { cartTotal, store } = useSession();

    return cartTotal === null
        ? null
        : { total: cartTotal, ...orderProgress(cartTotal, store.minimum, store.freeShipping) };
}
