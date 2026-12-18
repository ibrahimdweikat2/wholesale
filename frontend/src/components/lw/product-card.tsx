import { useState } from 'react';
import { LazyImage } from '@/components/lazy-image';
import { useAppDispatch } from '@/app/hooks';
import { Link } from '@/components/link';
import { adjustCartLine } from '@/features/cart/cartThunks';
import { useSession } from '@/hooks/use-session';
import { useOrderLock } from '@/hooks/use-order-lock';
import { Btn, QtyStepper } from '@/components/lw/ui';
import { Price } from '@/components/lw/price';
import { plural } from '@/lib/money';
import { cn } from '@/lib/utils';
import type { ProductCardData, UnitInfo } from '@/types';

/** Add-to-order control used on cards: button first, then a stepper that moves by the unit's step. */
export function CardOrderControl({ product, unit, className }: { product: ProductCardData; unit: UnitInfo; className?: string }) {
    const { cartQty } = useSession();
    const lock = useOrderLock();
    const dispatch = useAppDispatch();
    const [busy, setBusy] = useState(false);
    const q = cartQty?.[`${product.id}:${unit.id}`] ?? 0;
    const step = Math.max(unit.step, unit.min > q ? unit.min : unit.step);

    if (lock) {
        return (
            <Link
                href={lock.href}
                title={lock.label}
                className={cn('btn flex min-h-11 items-center justify-center rounded-[22px] border border-ink px-3 py-1.5 text-center text-sm leading-tight font-semibold text-balance', className)}
            >
                {lock.short}
            </Link>
        );
    }

    if (!product.inStock) {
        return <span className={cn('flex h-11 items-center justify-center rounded-full bg-surface text-sm font-semibold text-mute', className)}>Out of stock</span>;
    }

    // Adjust the cart line by ±delta (mode "adjust"): only the badge and the card quantities change.
    const go = (delta: number) => {
        setBusy(true);
        void dispatch(adjustCartLine({ product_id: product.id, unit_id: unit.id, mode: 'adjust', delta })).finally(() => setBusy(false));
    };

    if (q === 0) {
        return (
            <Btn className={cn('w-full', className)} disabled={busy} onClick={() => go(Math.max(unit.min, unit.step))}>
                Add {Math.max(unit.min, unit.step) > 1 || unit.word === 'dozen' ? plural(Math.max(unit.min, unit.step), unit.word, unit.wordPlural) : unit.word}
            </Btn>
        );
    }

    return (
        <QtyStepper
            className={className}
            value={q}
            label={plural(q, unit.word, unit.wordPlural)}
            disabled={busy}
            onDec={() => go(q - unit.step < unit.min ? -q : -unit.step)}
            onInc={() => go(step)}
        />
    );
}

/** Catalog / sales product card (docs/07 §5). */
export function ProductCard({ product, unitId, extra, imageRatio = 'aspect-square' }: { product: ProductCardData; unitId?: number; extra?: React.ReactNode; imageRatio?: string }) {
    const unit = product.units.find((u) => u.id === (unitId ?? product.defaultUnitId)) ?? product.units[0];

    return (
        <div className="lift flex animate-pop flex-col gap-2 rounded-[20px] border border-line bg-canvas p-3">
            <Link href={`/products/${product.slug}`} className={cn('relative block overflow-hidden rounded-[14px] bg-surface', imageRatio)}>
                {product.image && <LazyImage className="zoom size-full object-cover" src={product.image} alt={product.name} />}
                {product.badge && (
                    <span className="absolute top-2 left-2 rounded-full px-2.5 py-1 text-[11px] font-semibold text-[#111]" style={{ background: product.badge.color }}>
                        {product.badge.text}
                    </span>
                )}
                {product.deal && <span className="absolute top-2 right-2 rounded-full bg-blush px-2.5 py-1 text-[11px] font-semibold text-[#111]">{product.deal}</span>}
            </Link>
            <span className="text-[11px] font-semibold tracking-[1px] text-mute uppercase">
                {product.brand} · {product.itemNumber}
            </span>
            <Link href={`/products/${product.slug}`} className="text-base leading-snug font-medium hover:underline">
                {product.name}
            </Link>
            <span className="text-[13px] text-mute">{product.packText}</span>
            {extra}
            {unit && (
                <>
                    <Price cents={unit.effective ?? unit.price} was={unit.was} suffix={`/ ${unit.word}`} className="text-lg font-semibold" />
                    <CardOrderControl product={product} unit={unit} className="mt-auto" />
                </>
            )}
        </div>
    );
}
