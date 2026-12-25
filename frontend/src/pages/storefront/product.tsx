import { ShoppingCart, Truck } from 'lucide-react';
import { useState, type PointerEvent } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { LazyImage } from '@/components/lazy-image';
import { Button, ButtonLink, Choice, Crumbs, Deal, Help, Note, Pack, Status, Stepper } from '@/components/lw/kit';
import {
    insideOf,
    LaterPrices,
    laterPrices,
    Locked,
    priceOf,
    PriceText,
    ProductCard,
} from '@/components/lw/product-card';
import { saveProductLine } from '@/features/cart/cartThunks';
import { useOrderLock } from '@/hooks/use-order-lock';
import { useSession } from '@/hooks/use-session';
import { lineTotal, money, plural } from '@/lib/money';
import { cn } from '@/lib/utils';
import type { ProductCardData, UnitInfo } from '@/types';

/** available: null for visitors who do not see prices; they only get the words in `stock`. */
type Variant = { id: number; name: string; hex: string | null; available: number | null; stock: string };
type Fact = { k: string; v: string };
type Detail = ProductCardData & {
    description: string | null;
    gallery: { src: string; alt: string }[];
    baseUnit: string;
    variants: Variant[];
    offerLink: string | null;
    specs: Fact[];
    packaging: Fact[];
    shipping: Fact[];
    scentNotes: { title: string; notes: string }[];
};

type Props = {
    product: Detail;
    related: ProductCardData[];
    /** Quantities in the cart: unit id → variant id → quantity. */
    inCart: Record<string, Record<string, number>>;
    breadcrumb: { category: string; categorySlug: string };
};

export default function ProductPage({ product, related, inCart, breadcrumb }: Props) {
    const facts: Fact[] = [
        ...product.scentNotes.map((s) => ({ k: s.title, v: s.notes })),
        ...product.specs,
        ...product.packaging,
        { k: 'Brand', v: product.brand },
        { k: 'Item number', v: product.itemNumber },
        ...product.shipping,
    ];

    return (
        <div className="page-wrap pb-[52px]">
            <Head title={product.name} />
            <Crumbs
                items={[
                    { label: 'Home', href: '/' },
                    { label: breadcrumb.category, href: `/catalog/${breadcrumb.categorySlug}` },
                    { label: product.name },
                ]}
            />
            <div className="product-page mt-6">
                <Photos photos={product.gallery} name={product.name} />
                <BuyBox key={product.id} product={product} inCart={inCart} />
                <div className="stack pdp-details">
                    <h2>About this product</h2>
                    {product.description && <p>{product.description}</p>}
                    <dl className="facts-list">
                        {facts.map((f) => (
                            <div key={f.k} className="contents">
                                <dt>{f.k}</dt>
                                <dd>{f.v}</dd>
                            </div>
                        ))}
                    </dl>
                </div>
            </div>
            {related.length > 0 && (
                <section className="mt-12">
                    <h2>Stores also buy</h2>
                    <ul className="product-grid one-row mt-6">
                        {related.map((p) => (
                            <ProductCard key={p.id} product={p} />
                        ))}
                    </ul>
                </section>
            )}
        </div>
    );
}

function Photos({ photos, name }: { photos: Detail['gallery']; name: string }) {
    const [at, setAt] = useState(0);
    const shown = photos[at] ?? photos[0];

    return (
        <div className="stack pdp-photos">
            <div className="card overflow-hidden p-0!">
                {shown ? (
                    <PhotoWithLens
                        key={shown.src}
                        src={shown.src}
                        alt={photos.length > 1 ? `${shown.alt}, photo ${at + 1} of ${photos.length}` : shown.alt}
                    />
                ) : (
                    <p className="flex aspect-square items-center justify-center text-mute">No photo of {name} yet</p>
                )}
            </div>
            {photos.length > 1 && (
                <div className="thumb-row" role="group" aria-label="Photos">
                    {photos.map((p, i) => (
                        <button
                            key={p.src + i}
                            type="button"
                            aria-label={`Show photo ${i + 1} of ${photos.length}`}
                            aria-pressed={i === at}
                            onClick={() => setAt(i)}
                        >
                            <LazyImage src={p.src} alt="" />
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}

/** How much bigger the lens shows the photo. Below the least it would show nothing new, so it stays away. */
const LENS = { most: 2, least: 1.2 };

/** The main photo. Under the mouse a round lens shows a small part of it bigger, from the same file. */
function PhotoWithLens({ src, alt }: { src: string; alt: string }) {
    const [lens, setLens] = useState<{ x: number; y: number; width: number; height: number; zoom: number } | null>(
        null,
    );

    const follow = (e: PointerEvent<HTMLDivElement>) => {
        const photo = e.currentTarget.querySelector('img');
        // A finger has no hover: on a phone the lens would only hide the photo.
        if (e.pointerType !== 'mouse' || !photo) {
            return setLens(null);
        }
        const { left, top, width, height } = photo.getBoundingClientRect();
        // Never bigger than the file itself, or the lens shows a blurred photo. It is 1 pixel until it has loaded.
        const zoom = Math.min(LENS.most, Math.max(photo.naturalWidth / width, photo.naturalHeight / height));
        setLens(zoom < LENS.least ? null : { x: e.clientX - left, y: e.clientY - top, width, height, zoom });
    };

    return (
        <div
            className={cn('photo-lens', lens && 'on')}
            onPointerEnter={follow}
            onPointerMove={follow}
            onPointerLeave={() => setLens(null)}
        >
            <LazyImage priority src={src} alt={alt} className="aspect-square w-full bg-canvas object-contain" />
            {lens && (
                <div className="lens" aria-hidden style={{ left: lens.x, top: lens.y }}>
                    <img
                        src={src}
                        alt=""
                        style={{
                            width: lens.width * lens.zoom,
                            height: lens.height * lens.zoom,
                            translate: `${-lens.x * lens.zoom}px ${-lens.y * lens.zoom}px`,
                        }}
                    />
                </div>
            )}
        </div>
    );
}

/** What the cart holds of one unit; a product without colors starts at the smallest amount. */
function startOf(product: Detail, unit: UnitInfo | undefined, inCart: Props['inCart']): Record<number, number> {
    // A color that is not sold any more has no row to change it, so it does not go along.
    const kept = Object.entries(inCart[String(unit?.id)] ?? {}).filter(([id]) => isSold(product, id));
    if (kept.length || product.hasColors || !unit || !product.defaultVariantId) {
        return Object.fromEntries(kept);
    }

    return { [product.defaultVariantId]: Math.max(unit.min, unit.step) };
}

const isSold = (product: Detail, variantId: string) => product.variants.some((v) => v.id === Number(variantId));

function BuyBox({ product, inCart }: { product: Detail; inCart: Props['inCart'] }) {
    const { can } = useSession();
    const lock = useOrderLock();
    const dispatch = useAppDispatch();
    const [unitId, setUnitId] = useState(product.defaultUnitId ?? product.units[0]?.id);
    const unit = product.units.find((u) => u.id === unitId) ?? product.units[0];
    const [qty, setQty] = useState(() => startOf(product, unit, inCart));
    const [busy, setBusy] = useState(false);

    if (!unit) {
        return (
            <div className="stack pdp-buy gap-6">
                <Title product={product} />
                <Note tone="wait">
                    <b>You can’t order this product right now.</b>
                </Note>
            </div>
        );
    }

    const lot = unit.lot;
    const words = unit.soldByPlural;
    const total = Object.values(qty).reduce((a, b) => a + b, 0);
    const count = total / lot;
    const kinds = Object.values(qty).filter((n) => n > 0).length;
    const price = lineTotal(unit, total);
    const kept = Object.values(inCart[String(unit.id)] ?? {}).reduce((a, b) => a + b, 0);
    const saved = price ? price.regular - price.total : 0;
    const gone = Object.keys(inCart[String(unit.id)] ?? {}).filter((id) => !isSold(product, id)).length;

    // The most a buyer can order of a color: whole steps only (18 packs in stock is one dozen).
    const most = (v: Variant) =>
        v.available === null
            ? v.stock === 'Out of stock'
                ? 0
                : Infinity
            : Math.floor(v.available / unit.baseQty / unit.step) * unit.step;
    const change = (v: Variant, by: number) =>
        setQty((q) => ({ ...q, [v.id]: Math.min(most(v), Math.max(0, (q[v.id] ?? 0) + by * unit.step)) }));
    const oneOfEach = () =>
        setQty((q) =>
            Object.fromEntries(product.variants.map((v) => [v.id, Math.min(most(v), (q[v.id] ?? 0) + unit.step)])),
        );
    const choose = (next: UnitInfo) => {
        setUnitId(next.id);
        setQty(startOf(product, next, inCart));
    };
    const save = () => {
        setBusy(true);
        void dispatch(saveProductLine({ product_id: product.id, unit_id: unit.id, items: qty, mode: 'set' })).finally(
            () => setBusy(false),
        );
    };

    const only = product.variants.find((v) => v.id === product.defaultVariantId);
    const inside = insideOf(unit, product.pieces);
    const several = product.units.length > 1;
    // Pieces in one dozen or box, for products that are sold that way.
    const boxed = /^(dozen|box of)/.test(unit.soldBy) ? unit.baseQty * lot : 1;
    const orderable = !lock && product.inStock;

    const send = (
        <>
            {price && price.free > 0 && (
                <p className="mt-2 font-bold text-ok">
                    {plural(Math.round(price.free / lot), unit.soldBy, words)} free with this offer
                </p>
            )}
            {total > 0 && total < unit.min && (
                <p className="mt-2 font-bold text-danger">
                    The smallest amount is {plural(unit.min / lot, unit.soldBy, words)}.
                </p>
            )}
            {gone > 0 && (
                <Note tone="wait" className="mt-4">
                    <b>
                        {gone === 1 ? 'A color in your cart is' : `${gone} colors in your cart are`} not sold any more
                    </b>
                    <p>It is not counted here. Press the button to take it out of your cart.</p>
                </Note>
            )}
            {!total && !kept ? (
                <Button big full disabled className="mt-4" icon={ShoppingCart}>
                    {product.hasColors ? 'Choose at least 1 color' : 'Choose how many'}
                </Button>
            ) : (
                <Button
                    big
                    full
                    className="mt-4"
                    icon={ShoppingCart}
                    disabled={busy || (total > 0 && total < unit.min)}
                    onClick={save}
                >
                    {!total
                        ? 'Remove from my cart'
                        : kept
                          ? `Change my cart to ${plural(count, unit.soldBy, words)}`
                          : `Add ${plural(count, unit.soldBy, words)} to my cart`}
                </Button>
            )}
            {kept > 0 && (
                <p className="mt-3 text-center text-mute">
                    You have {plural(kept / lot, unit.soldBy, words)} of this in your cart.
                </p>
            )}
        </>
    );

    return (
        <div className="stack pdp-buy gap-6">
            <Title product={product} />

            {!several && (
                <div>
                    {can.seePrices ? (
                        <PriceText unit={unit} className="big" />
                    ) : (
                        <p className="text-[1.3125rem] font-bold">Sold by the {unit.soldBy}</p>
                    )}
                    <p className="text-mute tabular-nums">{inside ?? unit.sub}</p>
                    <LaterPrices unit={unit} />
                </div>
            )}
            <div className="row gap-2 empty:hidden">
                {product.offerLink ? (
                    <Deal>{product.offerLink}</Deal>
                ) : (
                    !can.seePrices && product.deal && <Deal>{product.deal}</Deal>
                )}
                {(!product.hasColors || !product.inStock) && (
                    <Status tone={product.inStock ? 'ok' : 'bad'}>
                        {product.inStock ? 'In stock' : 'Out of stock'}
                    </Status>
                )}
                {product.shipsFree && (
                    <Status tone="ok" icon={Truck}>
                        Free shipping
                    </Status>
                )}
                {product.groundOnly && (
                    <Status tone="off" icon={Truck}>
                        Ground shipping only
                    </Status>
                )}
            </div>

            {several && (
                <fieldset className="stack gap-3">
                    <legend className="mb-3 text-[1.3125rem] font-bold">How do you want to buy it?</legend>
                    {product.units.map((u) => (
                        <UnitChoice
                            key={u.id}
                            unit={u}
                            single={product.units.find((x) => x.type === 'single')}
                            pieces={product.pieces}
                            piece={product.baseUnit}
                            checked={u.id === unit.id}
                            onChoose={() => choose(u)}
                        />
                    ))}
                </fieldset>
            )}

            {lock && (
                <section className="card tinted stack gap-3" aria-label="Order this product">
                    {!can.seePrices && <Locked />}
                    <div className="row gap-3">
                        <ButtonLink href={lock.href} big full="phone">
                            {lock.label}
                        </ButtonLink>
                        {lock.href === '/login' && (
                            <ButtonLink href="/apply" kind="secondary" big full="phone">
                                Open an account
                            </ButtonLink>
                        )}
                    </div>
                </section>
            )}

            {product.hasColors && (
                <section className="card overflow-hidden p-0!">
                    <div className="row spread bg-surface p-4">
                        <h2 className="text-[1.3125rem]">
                            {orderable ? `How many ${words} of each color?` : (product.variantsText ?? 'Colors')}
                        </h2>
                        {orderable && product.variants.length > 2 && (
                            <Button kind="secondary" className="small" onClick={oneOfEach}>
                                Add 1 {unit.soldBy} of every color
                            </Button>
                        )}
                    </div>
                    <ul className="color-rows">
                        {product.variants.map((v) => {
                            const max = most(v);
                            const few = v.available !== null && max > 0 && v.stock !== 'In stock';

                            return (
                                <li key={v.id} className={cn((qty[v.id] ?? 0) > 0 && 'on')}>
                                    <span className="swatch" style={{ background: v.hex ?? undefined }} />
                                    <div>
                                        <b>{v.name}</b>
                                        <span
                                            className={cn(
                                                'block text-sm',
                                                max && v.stock === 'In stock' ? 'text-mute' : 'font-bold text-danger',
                                            )}
                                        >
                                            {max === 0
                                                ? 'Out of stock'
                                                : few
                                                  ? `Only ${plural(max / lot, unit.soldBy, words)} left`
                                                  : v.stock}
                                        </span>
                                    </div>
                                    {orderable && (
                                        <Stepper
                                            value={(qty[v.id] ?? 0) / lot}
                                            what={v.name}
                                            unit={unit.soldBy}
                                            disabled={max === 0}
                                            atMost={(qty[v.id] ?? 0) >= max}
                                            onLess={() => change(v, -1)}
                                            onMore={() => change(v, 1)}
                                        />
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                </section>
            )}

            {orderable && price && (
                <section className="card tinted" aria-label="Your choice">
                    <div className="row spread">
                        {product.hasColors ? (
                            <div role="status">
                                <p className="text-lg font-bold">
                                    {total
                                        ? `${plural(count, unit.soldBy, words)} in ${plural(kinds, 'color')}`
                                        : 'Nothing chosen yet'}
                                </p>
                                {lot * unit.baseQty > 1 && total > 0 && (
                                    <p className="text-mute">
                                        {total * unit.baseQty} {product.pieces}
                                    </p>
                                )}
                            </div>
                        ) : (
                            <div className="stack gap-2">
                                <span className="font-bold">How many {words}?</span>
                                {only && (
                                    <Stepper
                                        value={count}
                                        what={product.name}
                                        unit={unit.soldBy}
                                        atMost={total >= most(only)}
                                        onLess={() => change(only, -1)}
                                        onMore={() => change(only, 1)}
                                    />
                                )}
                            </div>
                        )}
                        <p className="text-right">
                            {!product.hasColors && (
                                <span className="block text-mute tabular-nums">
                                    {plural(count, unit.soldBy, words)} ×{' '}
                                    {money(total ? price.each : priceOf(unit)?.now)}
                                </span>
                            )}
                            <b className="text-[1.8125rem] tabular-nums">{money(price.total)}</b>
                            {saved > 0 && <span className="block font-bold text-ok">You save {money(saved)}</span>}
                        </p>
                    </div>
                    {send}
                </section>
            )}

            {boxed > 1 && (
                <Help title={`What does “by the ${unit.soldBy}” mean?`} open={!lock}>
                    <div className="row top nowrap gap-5">
                        <Pack kind="dozen" count={boxed} />
                        <p>
                            1 {boxed === 12 ? 'dozen' : 'box'} is {boxed} {product.pieces}
                            {product.hasColors ? ' of the same color' : ', at one price'}. Press + once and you get{' '}
                            {boxed} {product.pieces}.{product.hasColors && ' You can order as many colors as you want.'}
                        </p>
                    </div>
                </Help>
            )}
            {product.shipsFree && (
                <Help title="When do I get free shipping?">
                    <p>
                        When every product in your cart has free shipping, you pay nothing for delivery, in 3 to 5
                        business days. With other products in the cart, the order pays normal shipping.
                    </p>
                </Help>
            )}
            {product.groundOnly && (
                <Help title="Why is this “ground shipping only”?">
                    <p>
                        Perfume contains alcohol, so carriers do not take it by air. An order with perfume travels by
                        road, in 3 to 5 business days. Express is not available for it.
                    </p>
                </Help>
            )}
        </div>
    );
}

const Title = ({ product }: { product: Detail }) => (
    <div>
        <p className="text-mute">
            {product.brand} · Item {product.itemNumber}
        </p>
        <h1 className="mt-2">{product.name}</h1>
        {!product.hasColors && product.variantsText && <p className="lead mt-2">{product.variantsText}</p>}
    </div>
);

/** "By the carton: 24 bottles, $20.25 each. You save $102.00", with the price on the right. */
function UnitChoice({
    unit,
    single,
    pieces,
    piece,
    checked,
    onChoose,
}: {
    unit: UnitInfo;
    single: UnitInfo | undefined;
    pieces: string;
    piece: string;
    checked: boolean;
    onChoose: () => void;
}) {
    const price = priceOf(unit);
    const alone = single && priceOf(single);
    const count = unit.baseQty * unit.lot;
    const singles = single ? single.baseQty * single.lot : 1;
    const saves = price && alone && unit.id !== single?.id ? Math.round((alone.now / singles) * count) - price.now : 0;

    return (
        <Choice
            name="unit"
            checked={checked}
            onChange={onChoose}
            title={`By the ${unit.soldBy}`}
            hint={
                <>
                    {count > 1 ? `${count} ${pieces}` : `1 ${piece}`}
                    {price && count > 1 && `, ${money(Math.round(price.now / count))} each`}
                    {saves > 0 && `. You save ${money(saves)}`}
                    {laterPrices(unit).map((text) => (
                        <span key={text} className="block font-bold text-ok">
                            {text}
                        </span>
                    ))}
                </>
            }
            right={
                price && (
                    <>
                        {price.was !== null && (
                            <s className="block text-right font-normal text-mute">
                                <span className="sr-only">Before: </span>
                                {money(price.was)}
                            </s>
                        )}
                        {money(price.now)}
                    </>
                )
            }
        />
    );
}
