import { ButtonLink, Progress } from '@/components/lw/kit';
import { useOrderProgress } from '@/hooks/use-order-progress';
import { useSession } from '@/hooks/use-session';
import { money, plural } from '@/lib/money';

/** Stays at the bottom of the product lists: what the cart is worth and how much is missing. */
export function OrderBar() {
    const { cartCount } = useSession();
    const cart = useOrderProgress();
    if (!cart || cartCount === 0) {
        return null;
    }

    return (
        <section className="order-bar" aria-label="Your cart so far">
            <div className="page-wrap">
                <p className="whitespace-nowrap">
                    <b className="text-[1.375rem] leading-tight tabular-nums">{money(cart.total)}</b>
                    <br />
                    <span className="text-sm text-mute">{plural(cartCount, 'product')} in cart</span>
                </p>
                <div className="bar-text min-w-0 flex-1">
                    {cart.hasGoal && (
                        <>
                            <p className="text-sm">
                                <b className={cart.done ? 'text-ok' : undefined}>{cart.minimumText ?? cart.freeText}</b>
                                {cart.minimumText && cart.reached && cart.freeText && ` ${cart.freeText}`}
                            </p>
                            <Progress className="mt-2" part={cart.part} label={cart.barLabel} ok={cart.done} />
                        </>
                    )}
                </div>
                <p className="flex-1 text-sm leading-tight font-bold desk:hidden">
                    {!cart.reached ? (
                        `${money(cart.missing)} to the minimum`
                    ) : cart.minimumText ? (
                        <span className="text-ok">Minimum reached</span>
                    ) : cart.toFree ? (
                        `${money(cart.toFree)} to free shipping`
                    ) : (
                        cart.toFree === 0 && <span className="text-ok">Free shipping</span>
                    )}
                </p>
                <ButtonLink href="/cart">View cart</ButtonLink>
            </div>
        </section>
    );
}
