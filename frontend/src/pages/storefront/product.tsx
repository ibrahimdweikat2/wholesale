import { useAppDispatch } from '@/app/hooks';
import { LazyImage } from '@/components/lazy-image';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { saveProductLine } from '@/features/cart/cartThunks';
import { useSession } from '@/hooks/use-session';
import { useOrderLock } from '@/hooks/use-order-lock';
import { ChevronLeft, ChevronRight, Minus, Plus } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Price } from '@/components/lw/price';
import { ProductCard } from '@/components/lw/product-card';
import { Btn } from '@/components/lw/ui';
import { lineTotal, money, plural } from '@/lib/money';
import { cn } from '@/lib/utils';
import type { ProductCardData } from '@/types';

/** available: null for visitors who do not see prices; they only get the words in `stock`. */
type Variant = { id: number; name: string; hex: string | null; available: number | null; stock: string };
type Detail = ProductCardData & {
    description: string | null;
    gallery: { src: string; alt: string }[];
    hasColors: boolean;
    baseUnit: string;
    variants: Variant[];
    chips: string[];
    offerLink: string | null;
    specs: { k: string; v: string }[];
    packaging: { k: string; v: string }[];
    shipping: { k: string; v: string }[];
    scentNotes: { title: string; notes: string; color: string }[];
    isPerfume: boolean;
};

type Props = {
    product: Detail;
    related: ProductCardData[];
    inCart: Record<string, Record<string, number>>;
    breadcrumb: { category: string; categorySlug: string };
};

/** Product artboards (beads with the color grid; perfume with a single quantity). */
export default function ProductPage({ product, related, inCart, breadcrumb }: Props) {
    const { can, auth } = useSession();
    const dispatch = useAppDispatch();
    const [img, setImg] = useState(0);
    const [unitId, setUnitId] = useState<number>(product.defaultUnitId ?? product.units[0]?.id);
    const [tab, setTab] = useState<'details' | 'packaging' | 'shipping'>('details');
    const unit = product.units.find((u) => u.id === unitId) ?? product.units[0];
    const existing = inCart[String(unit?.id)] ?? {};
    const [qty, setQty] = useState<Record<number, number>>(() => {
        const start: Record<number, number> = {};
        Object.entries(existing).forEach(([k, v]) => (start[Number(k)] = v));
        if (!product.hasColors && Object.keys(start).length === 0 && product.defaultVariantId && unit) {
            start[product.defaultVariantId] = Math.max(unit.min, unit.step);
        }
        return start;
    });
    const [busy, setBusy] = useState(false);

    const total = Object.values(qty).reduce((a, b) => a + b, 0);
    const picked = Object.values(qty).filter((v) => v > 0).length;
    const price = useMemo(() => (unit ? lineTotal(unit, total) : null), [unit, total]);
    const inCartAlready = Object.keys(existing).length > 0;
    const n = product.gallery.length;

    const changeUnit = (id: number) => {
        setUnitId(id);
        const next = product.units.find((u) => u.id === id);
        const prior = inCart[String(id)] ?? {};
        const start: Record<number, number> = {};
        Object.entries(prior).forEach(([k, v]) => (start[Number(k)] = v));
        if (!product.hasColors && Object.keys(start).length === 0 && product.defaultVariantId && next) {
            start[product.defaultVariantId] = Math.max(next.min, next.step);
        }
        setQty(start);
    };

    // The most a buyer can order of a color: whole steps only (18 packs in stock is one dozen).
    const maxOf = (variant: Variant) => {
        if (!unit) return 0;
        if (variant.available === null) return variant.stock === 'Out of stock' ? 0 : Infinity;

        return Math.floor(variant.available / unit.baseQty / unit.step) * unit.step;
    };

    const step = (variant: Variant, dir: 1 | -1) => {
        if (!unit) return;
        const next = Math.min(maxOf(variant), Math.max(0, (qty[variant.id] ?? 0) + dir * unit.step));
        setQty({ ...qty, [variant.id]: next });
    };

    // Products without colors have one stepper, for their one variant.
    const only = product.variants.find((v) => v.id === product.defaultVariantId);

    const save = () => {
        if (!unit) return;
        setBusy(true);
        void dispatch(saveProductLine({ product_id: product.id, unit_id: unit.id, items: qty, mode: 'set' })).finally(() => setBusy(false));
    };

    const stepOk = !unit || Object.values(qty).every((q) => q % unit.step === 0);
    const facts = tab === 'details' ? product.specs : tab === 'packaging' ? product.packaging : product.shipping;

    return (
        <main className="mx-auto max-w-[1280px] px-4 pt-7 pb-20 md:px-8">
            <Head title={product.name} />
            <div className="text-[13px] text-mute">
                <Link href="/">Home</Link> / <Link href="/catalog">Catalog</Link> / <Link href={`/catalog/${breadcrumb.categorySlug}`}>{breadcrumb.category}</Link> / {product.itemNumber}
            </div>

            <div className="mt-5 flex flex-wrap items-start gap-12">
                {/* Gallery */}
                <div className="flex min-w-0 flex-[1_1_480px] flex-col-reverse gap-3.5 sm:flex-row">
                    <div className="flex shrink-0 gap-2.5 overflow-x-auto sm:w-[76px] sm:flex-col">
                        {product.gallery.map((g, i) => (
                            <button
                                key={g.src + i}
                                type="button"
                                aria-label={g.alt}
                                aria-pressed={i === img}
                                onClick={() => setImg(i)}
                                className={cn('btn size-[76px] shrink-0 overflow-hidden rounded-[14px] border-2 bg-surface p-0', i === img ? 'border-ink' : 'border-transparent')}
                            >
                                <LazyImage src={g.src} alt="" className="size-full object-cover" />
                            </button>
                        ))}
                    </div>
                    <div className={cn('relative aspect-square min-w-0 flex-1 overflow-hidden rounded-3xl', product.isPerfume ? 'bg-[#0E0E0E]' : 'bg-surface')}>
                        {n > 0 && <LazyImage priority key={img} src={product.gallery[img].src} alt={product.gallery[img].alt} className={cn('size-full animate-fade', product.isPerfume ? 'object-contain' : 'object-cover')} />}
                        {product.badge && (
                            <span className="absolute top-4 left-4 rounded-full px-3 py-1.5 text-xs font-semibold text-[#111]" style={{ background: product.badge.color }}>
                                {product.badge.text}
                            </span>
                        )}
                        {n >= 3 && (
                            <div className="absolute right-3.5 bottom-3.5 flex items-center gap-2">
                                <span className="rounded-full bg-white/90 px-3 py-1.5 text-[13px] font-semibold text-[#111]">
                                    {img + 1} / {n}
                                </span>
                                <button type="button" aria-label="Previous photo" onClick={() => setImg((img + n - 1) % n)} className="btn flex size-11 items-center justify-center rounded-full bg-white text-[#111]">
                                    <ChevronLeft className="size-[18px]" />
                                </button>
                                <button type="button" aria-label="Next photo" onClick={() => setImg((img + 1) % n)} className="btn flex size-11 items-center justify-center rounded-full bg-white text-[#111]">
                                    <ChevronRight className="size-[18px]" />
                                </button>
                            </div>
                        )}
                    </div>
                </div>

                {/* Buy box */}
                <div className="flex min-w-0 flex-[1_1_440px] flex-col gap-[18px]">
                    <div>
                        <div className="text-xs font-semibold tracking-[1.2px] text-mute uppercase">
                            {product.brand} · Item {product.itemNumber}
                        </div>
                        <h1 className="mt-2 font-display text-[40px] leading-[1.05] tracking-tight md:text-[52px]">{product.name}</h1>
                        {product.isPerfume && product.variantsText && (
                            <div className="mt-3.5 flex flex-wrap gap-2">
                                {product.variantsText.split(' · ').map((t) => (
                                    <span key={t} className="rounded-full bg-surface px-3 py-1.5 text-[13px] font-semibold">
                                        {t}
                                    </span>
                                ))}
                                <span className="rounded-full bg-mint px-3 py-1.5 text-[13px] font-semibold text-[#111]">{product.inStock ? 'In stock' : 'Out of stock'}</span>
                            </div>
                        )}
                        {product.description && <p className="mt-3 text-base leading-relaxed text-mute">{product.description}</p>}
                        {product.offerLink && (
                            <Link href="/sales" className="mt-3 inline-flex items-center gap-2 rounded-full bg-blush px-3.5 py-2 text-sm font-semibold text-[#111]">
                                {product.offerLink} <span aria-hidden>›</span>
                            </Link>
                        )}
                    </div>

                    <div role="radiogroup" aria-label="Sold as" className="flex flex-wrap gap-2.5">
                        {product.units.map((u) => {
                            const on = u.id === unitId;
                            return (
                                <button
                                    key={u.id}
                                    type="button"
                                    role="radio"
                                    aria-checked={on}
                                    onClick={() => changeUnit(u.id)}
                                    className={cn('btn flex-[1_1_150px] rounded-2xl border-[1.5px] px-4 py-3.5 text-left', on ? 'border-ink bg-surface' : 'border-[#D9D8D3] bg-canvas')}
                                >
                                    <span className="block text-[15px] font-semibold">By the {u.soldBy}</span>
                                    <span className="mt-0.5 block text-[13px] text-mute">
                                        {u.soldBy === 'dozen' ? u.sub : `${u.label} · ${u.sub}`}
                                    </span>
                                    <span className="mt-2 block text-xl font-semibold">
                                        <Price cents={u.effective ?? u.price} was={u.was} suffix={`/ ${u.word}`} />
                                    </span>
                                </button>
                            );
                        })}
                    </div>

                    {product.hasColors ? (
                        <div className="overflow-hidden rounded-[20px] border border-line">
                            <div className="flex items-center justify-between bg-surface px-[18px] py-3.5">
                                <span className="text-[15px] font-semibold">Order by color</span>
                                <span className="text-[13px] text-mute">{unit?.soldBy === 'dozen' ? 'Each color by the dozen' : unit?.onePerVariant ? 'One color per carton' : 'Mix any colors'}</span>
                            </div>
                            <div className="grid max-h-[430px] grid-cols-1 overflow-auto sm:grid-cols-2">
                                {product.variants.map((v) => (
                                    <div key={v.id} className="flex items-center gap-2.5 border-t border-line py-2 pr-3 pl-[18px] hover:bg-surface">
                                        <span className="size-[22px] shrink-0 rounded-full shadow-[inset_0_0_0_1px_rgba(0,0,0,.12)]" style={{ background: v.hex ?? '#ddd' }} />
                                        <span className="min-w-0 flex-1 text-sm">
                                            {v.name}
                                            <span className={cn('block text-[11px]', v.stock === 'In stock' ? 'text-mute' : 'text-danger')}>{v.stock}</span>
                                        </span>
                                        <div className="flex h-9 items-center rounded-full border border-[#D9D8D3]">
                                            <button type="button" className="btn flex h-[34px] w-8 items-center justify-center" onClick={() => step(v, -1)} aria-label={`Fewer ${v.name}`}>
                                                <Minus className="size-3.5" />
                                            </button>
                                            <span className="min-w-6 text-center text-sm font-semibold">{qty[v.id] ?? 0}</span>
                                            <button type="button" className="btn flex h-[34px] w-8 items-center justify-center" onClick={() => step(v, 1)} aria-label={`More ${v.name}`} disabled={(qty[v.id] ?? 0) >= maxOf(v)}>
                                                <Plus className="size-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                            <BuyFooter
                                {...{ unit, total, picked, price, busy, stepOk, inCartAlready, save, can, auth }}
                                label={`${plural(total, unit?.word ?? 'unit', unit?.wordPlural)} · ${plural(picked, 'color')}`}
                                empty={total === 0}
                                pick="color"
                            />
                        </div>
                    ) : (
                        <div className="overflow-hidden rounded-[20px] border border-line">
                            <div className="flex flex-wrap items-center justify-between gap-3.5 px-[18px] py-4">
                                <div className="flex h-12 items-center rounded-full border border-[#D9D8D3]">
                                    <button type="button" className="btn flex size-[46px] items-center justify-center" aria-label="One less" onClick={() => only && step(only, -1)}>
                                        <Minus className="size-4" />
                                    </button>
                                    <span className="min-w-24 text-center text-[15px] font-semibold">{plural(total, unit?.word ?? 'unit', unit?.wordPlural)}</span>
                                    <button type="button" className="btn flex size-[46px] items-center justify-center" aria-label="One more" disabled={!only || total >= maxOf(only)} onClick={() => only && step(only, 1)}>
                                        <Plus className="size-4" />
                                    </button>
                                </div>
                            </div>
                            <BuyFooter {...{ unit, total, picked, price, busy, stepOk, inCartAlready, save, can, auth }} label={unit ? (unit.soldBy === 'dozen' ? `By the dozen · ${unit.sub}` : `${unit.label} · ${unit.sub}`) : ''} empty={total === 0} pick={unit?.soldBy ?? 'unit'} />
                        </div>
                    )}

                    <div className="flex flex-wrap gap-2">
                        {product.chips.map((c, i) => (
                            <span key={c} className={cn('rounded-full px-3.5 py-2 text-[13px]', i === 0 && product.groundOnly ? 'bg-butter font-semibold text-[#111]' : 'bg-surface')}>
                                {c}
                            </span>
                        ))}
                    </div>
                </div>
            </div>

            {product.scentNotes.length > 0 && (
                <section className="mt-14">
                    <h2 className="font-display text-[40px]">How it smells</h2>
                    <div className="mt-[18px] grid grid-cols-[repeat(auto-fit,minmax(260px,1fr))] gap-4">
                        {product.scentNotes.map((s) => (
                            <div key={s.title} className="rounded-[22px] p-[22px] text-[#111]" style={{ background: s.color }}>
                                <div className="text-[13px] font-semibold tracking-[1px]">{s.title}</div>
                                <div className="mt-2.5 font-display text-[26px] leading-tight">{s.notes}</div>
                            </div>
                        ))}
                    </div>
                </section>
            )}

            <section className="mt-14">
                <div role="tablist" className="flex gap-7 border-b border-line">
                    {(['details', 'packaging', 'shipping'] as const).map((t) => (
                        <button
                            key={t}
                            type="button"
                            role="tab"
                            aria-selected={tab === t}
                            onClick={() => setTab(t)}
                            className={cn('border-b-2 pb-3 text-base font-semibold capitalize', tab === t ? 'border-ink text-ink' : 'border-transparent text-mute')}
                        >
                            {t}
                        </button>
                    ))}
                </div>
                <div key={tab} className="mt-[22px] grid animate-fade grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-[18px]">
                    {facts.map((f) => (
                        <div key={f.k} className="rounded-[18px] bg-surface p-[18px]">
                            <div className="text-[13px] text-mute">{f.k}</div>
                            <div className="mt-1.5 text-base leading-snug font-medium">{f.v}</div>
                        </div>
                    ))}
                </div>
            </section>

            {related.length > 0 && (
                <section className="mt-16">
                    <div className="flex items-baseline justify-between">
                        <h2 className="font-display text-[40px]">{product.isPerfume ? 'More new arrivals' : 'Stock it with'}</h2>
                        <Link href={`/catalog/${breadcrumb.categorySlug}`} className="text-sm font-semibold underline">
                            All {breadcrumb.category.toLowerCase()}
                        </Link>
                    </div>
                    <div className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-[repeat(auto-fill,minmax(230px,1fr))] sm:gap-[18px]">
                        {related.map((r) => (
                            <ProductCard key={r.id} product={r} />
                        ))}
                    </div>
                </section>
            )}
        </main>
    );
}

function BuyFooter({
    unit,
    total,
    price,
    busy,
    stepOk,
    inCartAlready,
    save,
    can,
    auth,
    label,
    empty,
    pick,
}: {
    unit: ProductCardData['units'][number] | undefined;
    total: number;
    picked: number;
    price: { total: number; regular: number; free: number } | null;
    busy: boolean;
    stepOk: boolean;
    inCartAlready: boolean;
    save: () => void;
    can: { order: boolean; seePrices: boolean };
    auth: { user: unknown };
    label: string;
    empty: boolean;
    pick: string;
}) {
    const lock = useOrderLock();
    return (
        <div className="flex flex-wrap items-center justify-between gap-3.5 border-t border-line px-[18px] py-4">
            <div>
                <div className="text-[13px] text-mute">{label}</div>
                <div className="text-[26px] font-semibold">
                    {can.seePrices && price ? (
                        <>
                            {money(price.total)}
                            {price.regular > price.total && <s className="ml-2 text-base font-normal text-mute">{money(price.regular)}</s>}
                            {price.free > 0 && <span className="ml-2 text-sm font-semibold text-[#1E7A52]">{price.free} free</span>}
                        </>
                    ) : (
                        <span className="blur-price">$000.00</span>
                    )}
                </div>
                {!stepOk && unit && <div className="text-[13px] text-danger">{unit.soldBy === 'dozen' ? 'Sold by the dozen.' : `Sold in steps of ${unit.step}.`}</div>}
            </div>
            {!can.order ? (
                <Link href={lock?.href ?? '/login'} className="btn inline-flex h-[52px] items-center rounded-full bg-ink px-7 text-[15px] font-semibold text-canvas">
                    {lock?.label}
                </Link>
            ) : empty && !inCartAlready ? (
                <span className="inline-flex h-[52px] items-center rounded-full bg-[#E6E6E2] px-7 text-[15px] font-semibold text-mute">Pick at least one {pick}</span>
            ) : (
                <Btn size="lg" onClick={save} disabled={busy || !stepOk || (unit !== undefined && total > 0 && total < unit.min)}>
                    {empty ? 'Remove from order' : inCartAlready ? 'Added · update order' : 'Add to order'}
                </Btn>
            )}
        </div>
    );
}
