import { useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { LazyImage } from '@/components/lazy-image';
import { Link } from '@/components/link';
import { Button, ButtonLink, Help, Note, Progress, Stepper } from '@/components/lw/kit';
import { Totals } from '@/components/lw/order-summary';
import { FreeShipping } from '@/components/lw/product-card';
import { removeCartLine, updateCartLine } from '@/features/cart/cartThunks';
import { orderProgress } from '@/hooks/use-order-progress';
import { money, plural, shortMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

export type CartLineView = {
    id: number;
    name: string;
    itemNumber: string;
    image: string | null;
    href: string;
    /** One of what buyers count: dozen, bottle, carton. */
    word: string;
    words: string;
    count: number;
    /** "$9.60 a dozen" */
    each: string;
    inside: string | null;
    colors: { name: string; count: number }[];
    free: string | null;
    /** The product has free shipping. */
    shipsFree: boolean;
    hint: string | null;
    q: number;
    step: number;
    min: number;
    total: string;
    was: string | null;
};

type Summary = {
    regular: string;
    savings: string | null;
    subtotalCents: number;
    shipping: string;
    shippingNote: string | null;
    shipsFree: boolean;
    exempt: boolean;
    total: string;
    ready: boolean;
    /** In cents. 0: the owner has switched the rule off. */
    minimum: number;
    freeShipping: number;
    express: string | null;
};

export default function CartPage({ lines, summary }: { lines: CartLineView[]; summary: Summary }) {
    const [busy, setBusy] = useState<number | null>(null);
    const dispatch = useAppDispatch();
    const goal = orderProgress(summary.subtotalCents, summary.minimum, summary.freeShipping, summary.shipsFree);

    const run = (line: CartLineView, action: ReturnType<typeof updateCartLine> | ReturnType<typeof removeCartLine>) => {
        setBusy(line.id);
        void dispatch(action as ReturnType<typeof updateCartLine>).finally(() => setBusy(null));
    };
    const setQty = (line: CartLineView, q: number) => run(line, updateCartLine({ lineId: line.id, quantity: q }));

    if (!lines.length) {
        return (
            <div className="page-wrap section">
                <Head title="Your cart" />
                <div className="card stack mx-auto max-w-[620px] items-start">
                    <h1>Your cart is empty</h1>
                    <p>Add products from the catalog, or add everything from an old order again.</p>
                    <div className="row gap-3">
                        <ButtonLink href="/catalog">Look at the products</ButtonLink>
                        <ButtonLink href="/account/orders" kind="secondary">
                            See my orders
                        </ButtonLink>
                    </div>
                </div>
            </div>
        );
    }

    return (
        <div className="page-wrap pb-[52px]">
            <Head title="Your cart" />
            <div className="row spread mt-8">
                <h1>Your cart</h1>
                <Link className="font-bold text-link underline" href="/catalog">
                    Keep shopping
                </Link>
            </div>
            <div className="split mt-6">
                <ul className="cart-lines" aria-label="Products in your cart">
                    {lines.map((l) => {
                        const lot = l.q / l.count;

                        return (
                            <li key={l.id} className={cn(busy === l.id && 'opacity-60')} aria-busy={busy === l.id}>
                                {l.image ? <LazyImage src={l.image} alt="" /> : <span />}
                                <div>
                                    <Link className="font-bold text-ink underline" href={l.href}>
                                        {l.name}
                                    </Link>
                                    <p className="text-sm text-mute">
                                        Item {l.itemNumber} · {l.each}
                                    </p>
                                    {l.inside && <p className="text-sm text-mute">{l.inside}</p>}
                                    {l.colors.length > 0 && (
                                        <p className="text-sm">
                                            {l.colors.map((c) => `${c.name} ${c.count}`).join(', ')} ·{' '}
                                            <Link className="font-bold text-link underline" href={l.href}>
                                                Change colors
                                            </Link>
                                        </p>
                                    )}
                                    {l.shipsFree && <FreeShipping />}
                                    {l.free && <p className="text-sm font-bold text-ok">{l.free}</p>}
                                    {l.hint && <p className="text-sm font-bold">{l.hint}</p>}
                                    <Button
                                        kind="quiet"
                                        className="remove"
                                        disabled={busy !== null}
                                        aria-label={`Remove ${l.name}`}
                                        onClick={() => run(l, removeCartLine(l.id))}
                                    >
                                        Remove
                                    </Button>
                                </div>
                                {/* With more colors, + would add to a color the buyer did not choose. */}
                                {l.colors.length > 1 ? (
                                    <p className="font-bold">{plural(l.count, l.word, l.words)}</p>
                                ) : (
                                    <Stepper
                                        value={l.count}
                                        text={plural(l.count, l.word, l.words)}
                                        what={l.name}
                                        unit={l.word}
                                        min={Math.ceil(l.min / lot)}
                                        disabled={busy !== null}
                                        onLess={() => setQty(l, l.q - l.step)}
                                        onMore={() => setQty(l, l.q + l.step)}
                                    />
                                )}
                                <div className="line-total">
                                    <b className="text-lg tabular-nums">{l.total}</b>
                                    {l.was && (
                                        <s className="block text-mute tabular-nums">
                                            <span className="sr-only">Before: </span>
                                            {l.was}
                                        </s>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>

                <aside className="stack" aria-label="Order total">
                    <div className="card">
                        {summary.ready ? (
                            summary.minimum > 0 && (
                                <Note tone="ok" className="mb-6 p-[12px_14px]!">
                                    <b>You reached the {shortMoney(summary.minimum)} minimum.</b>
                                    <p>You can check out now.</p>
                                </Note>
                            )
                        ) : (
                            <div className="mb-6">
                                <h2 className="text-[1.3125rem]">Add {money(goal.missing)} more to check out</h2>
                                <p className="mt-2">
                                    Your products are {money(summary.subtotalCents)}. The smallest order is{' '}
                                    {shortMoney(summary.minimum)}.
                                </p>
                                <Progress className="mt-4" part={goal.part} label={goal.barLabel} />
                            </div>
                        )}
                        <h2 className="text-[1.3125rem]">Order total</h2>
                        <div className="mt-4">
                            <Totals
                                products={summary.regular}
                                savings={summary.savings}
                                shipping={summary.shipping}
                                shippingLabel="Ground shipping"
                                shippingNote={summary.shippingNote}
                                tax={summary.exempt ? '$0.00' : 'At checkout'}
                                taxNote={summary.exempt ? 'None, you have a resale certificate' : undefined}
                                total={summary.total}
                            >
                                {summary.ready ? (
                                    <ButtonLink href="/checkout" big full className="mt-4">
                                        Go to checkout
                                    </ButtonLink>
                                ) : (
                                    <ButtonLink href="/catalog" big full className="mt-4">
                                        Add more products
                                    </ButtonLink>
                                )}
                            </Totals>
                        </div>
                    </div>
                    {summary.ready && goal.toFree !== null && goal.toFree > 0 && (
                        <div className="card tinted">
                            <p className="font-bold">{goal.freeText}</p>
                            <Progress className="mt-2" part={goal.part} label={goal.barLabel} />
                            <p className="mt-2 text-sm text-mute">
                                You save the {summary.shipping} shipping cost on orders of{' '}
                                {shortMoney(summary.freeShipping)} or more.
                            </p>
                        </div>
                    )}
                    <Help title="Is this price final?" white>
                        <p>
                            {summary.exempt
                                ? 'Yes. Offers are already taken off, and you have no sales tax to pay.'
                                : 'Offers are already taken off. Sales tax is added at checkout, for the state we ship to. With a resale certificate on file you do not pay it.'}
                            {summary.express &&
                                ` If you choose express delivery at checkout, shipping is ${summary.express} in place of ${summary.shipping === 'Free' ? 'free' : summary.shipping}.`}
                        </p>
                    </Help>
                </aside>
            </div>
        </div>
    );
}
