const formatter = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });

/** 31204 → "$312.04" */
export function money(cents: number | null | undefined): string {
    if (cents === null || cents === undefined) {
        return '$0.00';
    }

    return formatter.format(cents / 100);
}

/** Round amounts without cents, for sentences: 25000 → "$250". */
export function shortMoney(cents: number): string {
    return cents % 100 === 0 ? money(cents).slice(0, -3) : money(cents);
}

/** "1,250.50" or "$1,250.50" → 125050. Null when it is not an amount, so the API can ask for one. */
export function parseMoney(text: string | number): number | null {
    const clean = String(text).replace(/[$,\s]/g, '');

    return /^(\d+\.?\d*|\.\d+)$/.test(clean) ? Math.round(Number(clean) * 100) : null;
}

export function plural(n: number, one: string, many?: string): string {
    return `${n} ${n === 1 ? one : (many ?? `${one}s`)}`;
}

/**
 * How many units one press of + adds. Hair beads are priced per pack and ordered 12 at a time; a dozen of lip gloss is
 * one unit already. Same rule as App\Models\SellingUnit::lot().
 */
export function lotOf(unit: { type: string; step: number }): number {
    return unit.type === 'single' && unit.step === 12 ? 12 : 1;
}

/** Same rules as App\Domain\Pricing\OfferMath so the product page total matches the cart. */
export function lineTotal(
    unit: {
        price?: number;
        type: string;
        soldBy: string;
        step: number;
        offer?: { type: string; value: number; minQty: number | null } | null;
    },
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
            // "Buy 5, get 1" counts dozens: beads step by 12 packs, a lip gloss dozen is already one unit.
            const lot = lotOf(unit);
            const free = Math.floor(qty / (lot * (offer.value + 1))) * lot;
            return { total: (qty - free) * price, regular, free };
        }
        case 'carton_price':
            return unit.type === 'carton'
                ? { total: offer.value * qty, regular, free: 0 }
                : { total: regular, regular, free: 0 };
        default:
            return { total: regular, regular, free: 0 };
    }
}
