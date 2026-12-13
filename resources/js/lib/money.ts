const formatter = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });

/** 31204 → "$312.04" */
export function money(cents: number | null | undefined): string {
    if (cents === null || cents === undefined) {
        return '$0.00';
    }

    return formatter.format(cents / 100);
}

export function plural(n: number, one: string, many?: string): string {
    return `${n} ${n === 1 ? one : (many ?? `${one}s`)}`;
}

/** Same rules as App\Domain\Pricing\OfferMath so the product page total matches the cart. */
export function lineTotal(
    unit: { price?: number; type: string; offer?: { type: string; value: number; minQty: number | null } | null },
    qty: number,
): { total: number; regular: number; free: number } {
    const price = unit.price ?? 0;
    const regular = price * qty;
    const offer = unit.offer;
    if (!offer || (offer.minQty !== null && qty < offer.minQty)) {
        return { total: regular, regular, free: 0 };
    }
    switch (offer.type) {
        case 'percent':
            return { total: Math.round((price * (10000 - offer.value)) / 10000) * qty, regular, free: 0 };
        case 'amount':
            return { total: Math.max(0, price - offer.value) * qty, regular, free: 0 };
        case 'buy_x_get_one': {
            const free = Math.floor(qty / (offer.value + 1));
            return { total: (qty - free) * price, regular, free };
        }
        case 'carton_price':
            return unit.type === 'carton' ? { total: offer.value * qty, regular, free: 0 } : { total: regular, regular, free: 0 };
        default:
            return { total: regular, regular, free: 0 };
    }
}
