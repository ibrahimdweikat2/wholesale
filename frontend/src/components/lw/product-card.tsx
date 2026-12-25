import { Lock, Plus, Truck } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { LazyImage } from '@/components/lazy-image';
import { Link } from '@/components/link';
import { Button, ButtonLink, Deal, Stepper } from '@/components/lw/kit';
import { adjustCartLine } from '@/features/cart/cartThunks';
import { useOrderLock } from '@/hooks/use-order-lock';
import { useSession } from '@/hooks/use-session';
import { money, plural } from '@/lib/money';
import type { ProductCardData, UnitInfo } from '@/types';

/**
 * The price of what is ordered at a time (a dozen of beads, not one pack), as the smallest order pays it: an offer that
 * starts at 10 bottles is in <LaterPrices>. Null for people who may not see prices.
 */
export function priceOf(unit: UnitInfo): { now: number; was: number | null } | null {
    if (unit.price === undefined) {
        return null;
    }
    const usual = unit.price * unit.lot;
    const now = unit.effective ?? usual;

    return { now, was: now < usual ? usual : null };
}

/** "12 packs · $0.80 each", for units that hold more than one. */
export function insideOf(unit: UnitInfo, pieces: string): string | null {
    const count = unit.baseQty * unit.lot;
    const price = priceOf(unit);

    return count > 1 ? `${count} ${pieces}${price ? ` · ${money(Math.round(price.now / count))} each` : ''}` : null;
}

export function PriceText({ unit, className }: { unit: UnitInfo; className?: string }) {
    const price = priceOf(unit);

    return price ? (
        <p className={`price tabular-nums ${className ?? ''}`}>
            {money(price.now)} <small>a {unit.soldBy}</small>
            {price.was !== null && (
                <>
                    {' '}
                    <s>
                        <span className="sr-only">Before: </span>
                        {money(price.was)}
                    </s>
                </>
            )}
        </p>
    ) : (
        <Locked />
    );
}

/** "$18.00 a bottle when you buy 10 bottles or more", for offers with a minimum. */
export const laterPrices = (unit: UnitInfo): string[] =>
    (unit.later ?? []).map(
        (l) =>
            `${money(l.price)} a ${unit.soldBy} when you buy ${plural(l.from, unit.soldBy, unit.soldByPlural)} or more`,
    );

export const LaterPrices = ({ unit }: { unit: UnitInfo }) =>
    laterPrices(unit).map((text) => (
        <p key={text} className="font-bold text-ok tabular-nums">
            {text}
        </p>
    ));

/** The mark of a product that ships free, the same on the cards, in the cart and in the product form. */
export const FreeShipping = () => (
    <p className="flex items-center gap-1.5 text-sm font-bold text-ok">
        <Truck size={17} aria-hidden /> Free shipping
    </p>
);

/** In place of a price, with the reason. */
export function Locked() {
    const { auth } = useSession();

    return (
        <p className="locked">
            <Lock size={20} aria-hidden />
            <span>{auth.user ? 'You see prices after we approve your store' : 'Sign in to see the price'}</span>
        </p>
    );
}

/** The button of a card: add one, then − 6 dozen +. Products with colors open their page. */
export function CardOrderControl({ product, unit }: { product: ProductCardData; unit: UnitInfo }) {
    const { cartQty, can } = useSession();
    const lock = useOrderLock();
    const dispatch = useAppDispatch();
    const [busy, setBusy] = useState(false);
    const lot = unit.lot;
    const inCart = Math.round((cartQty[`${product.id}:${unit.id}`] ?? 0) / lot);

    if (lock) {
        // Visitors read "Sign in to see the price" above; the page has one button for that.
        return can.seePrices && !can.staff ? (
            <ButtonLink href={lock.href} kind="secondary" full>
                {lock.short}
            </ButtonLink>
        ) : null;
    }
    if (!product.inStock) {
        return (
            <Button full disabled>
                Out of stock
            </Button>
        );
    }
    if (product.hasColors) {
        return (
            <ButtonLink href={`/products/${product.slug}`} kind="secondary" full>
                {inCart ? `${plural(inCart, unit.soldBy, unit.soldByPlural)} in your cart` : 'Choose colors'}
            </ButtonLink>
        );
    }

    // Only the badge and the numbers on the cards change; the page stays where it is.
    const change = (units: number) => {
        setBusy(true);
        void dispatch(
            adjustCartLine({ product_id: product.id, unit_id: unit.id, mode: 'adjust', delta: units * lot }),
        ).finally(() => setBusy(false));
    };
    const first = Math.max(1, Math.ceil(Math.max(unit.min, unit.step) / lot));
    const step = Math.max(1, Math.ceil(unit.step / lot));

    return inCart ? (
        <Stepper
            wide
            value={inCart}
            what={product.name}
            unit={unit.soldBy}
            text={plural(inCart, unit.soldBy, unit.soldByPlural)}
            disabled={busy}
            onLess={() => change(inCart - step < first ? -inCart : -step)}
            onMore={() => change(step)}
        />
    ) : (
        <Button full icon={Plus} disabled={busy} onClick={() => change(first)}>
            Add {plural(first, unit.soldBy, unit.soldByPlural)}
        </Button>
    );
}

/** A product in the lists of the store. On phones the photo is on the left. */
export function ProductCard({
    product,
    unitId,
    note,
    tag,
    as: Box = 'li',
}: {
    product: ProductCardData;
    /** Show this unit in place of the usual one (the carton on the Sales page). */
    unitId?: number;
    note?: ReactNode;
    tag?: string;
    /** "div" inside a swiper, which brings its own list items. */
    as?: 'li' | 'div';
}) {
    const { can } = useSession();
    const unit = product.units.find((u) => u.id === (unitId ?? product.defaultUnitId)) ?? product.units[0];
    const href = `/products/${product.slug}`;
    const deal = can.seePrices ? (unit?.deal ?? null) : product.deal;
    const inside = unit && can.seePrices ? insideOf(unit, product.pieces) : null;

    return (
        <Box className="product-card">
            <Link href={href} className="photo photo-zoom" tabIndex={-1} aria-hidden>
                {product.image && <LazyImage src={product.image} alt="" />}
            </Link>
            <div className="body">
                <p className="text-sm text-mute">
                    {product.brand} · {product.itemNumber}
                </p>
                <Link href={href} className="name">
                    {product.name}
                </Link>
                {product.hasColors && product.variantsText && (
                    <p className="text-sm text-mute">{product.variantsText}</p>
                )}
                {note && <p className="text-sm text-mute">{note}</p>}
                <div className="buy">
                    {deal ? <Deal>{deal}</Deal> : tag && <Deal plain>{tag}</Deal>}
                    {unit && <PriceText unit={unit} />}
                    {inside && <p className="text-sm text-mute tabular-nums">{inside}</p>}
                    {unit && <LaterPrices unit={unit} />}
                    {product.shipsFree && <FreeShipping />}
                </div>
                {unit && <CardOrderControl product={product} unit={unit} />}
            </div>
        </Box>
    );
}
