import type { UnitInfo, UnitOffer } from '@/types';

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

type PricedUnit = Pick<UnitInfo, 'price' | 'type' | 'lot' | 'offers'>;
type LineTotal = { total: number; regular: number; free: number; each: number };

/**
 * Same rules as App\Domain\Pricing\OfferResolver and OfferMath, so the product page total matches the cart: of the offers
 * this amount is enough for, the one that saves most. "each" is the price of one dozen, box or bottle next to that total.
 */
export function lineTotal(unit: PricedUnit, qty: number): LineTotal {
    const price = unit.price ?? 0;
    const regular = price * qty;
    let best: LineTotal = { total: regular, regular, free: 0, each: price * unit.lot };

    for (const offer of unit.offers ?? []) {
        if (offer.minQty !== null && qty < offer.minQty * unit.lot) {
            continue;
        }
        const line = withOffer(unit, offer, price, qty);
        if (line.total < best.total) {
            best = { ...line, regular };
        }
    }

    return best;
}

function withOffer(unit: PricedUnit, offer: UnitOffer, price: number, qty: number): Omit<LineTotal, 'regular'> {
    const { lot } = unit;
    const flat = (one: number) => ({ total: one * qty, free: 0, each: one * lot });
    switch (offer.type) {
        case 'percent':
            return flat(Math.round((price * (10000 - offer.value)) / 10000));
        case 'amount': {
            // "$2 off" is $2 off a dozen, and never makes it free.
            const each = price * lot - offer.value;
            return each > 0 ? { total: Math.round((qty * each) / lot), free: 0, each } : flat(price);
        }
        case 'buy_x_get_one': {
            // "Buy 5, get 1" counts dozens or boxes: beads step by 12 packs, a lip gloss dozen is already one unit.
            const free = Math.floor(qty / (lot * (offer.value + 1))) * lot;
            return { total: (qty - free) * price, free, each: price * lot };
        }
        case 'carton_price':
            return flat(unit.type === 'carton' ? offer.value : price);
        default:
            return flat(price);
    }
}
