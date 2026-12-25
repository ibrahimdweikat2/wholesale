import type { Auth } from '@/types/auth';

export type * from './auth';
export type * from './ui';

export type Can = {
    seePrices: boolean;
    order: boolean;
    staff: boolean;
    admin: boolean;
    superAdmin: boolean;
    packingOnly: boolean;
};

export type TopBar = {
    text: string;
    mobile: string;
    link: string | null;
    linkText: string | null;
    bg: string;
    fg: string;
    /** false: home page only. */
    showEverywhere: boolean;
} | null;

/** The store's rules and contacts (Admin → Settings). Null: not filled in yet, so leave the sentence out. */
export type StoreInfo = {
    /** In cents. 0: the owner has switched the rule off. */
    minimum: number;
    freeShipping: number;
    approvalSla: string;
    siteName: string;
    phone: string | null;
    email: string | null;
    warehouse: string | null;
    groundCents: number;
    expressCents: number;
    pickup: boolean;
    handling: string;
    holdDays: number;
    payBy: ('card' | 'zelle' | 'check')[];
};

/** "Shop by category". A category without a photo of its own has up to 4 photos of its products. */
export type CategoryLink = { name: string; slug: string; count: number; images: string[] };

export type AdminCounts = { orders: number; applications: number; payments: number; customers: number };

/** GET /api/session: what every screen shares (backend: App/Support/SessionPayload.php). */
export type SessionData = {
    name: string;
    auth: Auth;
    can: Can;
    cartCount: number;
    cartQty: Record<string, number>;
    /** Null for everybody who may not order: it is a wholesale price. */
    cartTotal: number | null;
    /** Everything in the cart has free shipping. */
    cartShipsFree: boolean;
    topBar: TopBar;
    theme: { key: string; vars: Record<string, string> };
    store: StoreInfo;
    categories: CategoryLink[];
    productCount: number;
    passwordRules: string;
};

/** What pages read with useSession(). */
export type SharedProps = SessionData & { adminCounts: AdminCounts | null };

export type UnitInfo = {
    id: number;
    type: 'single' | 'display' | 'carton';
    label: string;
    word: string;
    wordPlural: string;
    /** How buyers order it: "dozen" or "box of 24" for lip products and hair beads, otherwise the unit's own word. */
    soldBy: string;
    soldByPlural: string;
    /**
     * How many units one of those holds. Hair beads are priced per pack and ordered 12 or 24 at a time; a dozen of lip
     * gloss is one unit already. From App\Models\SellingUnit::lot().
     */
    lot: number;
    baseQty: number;
    step: number;
    min: number;
    onePerVariant: boolean;
    sub: string;
    /** Of one unit: a pack of beads, not the dozen. */
    price?: number;
    /** What the smallest order pays for one dozen, box or bottle. */
    effective?: number;
    /** "20% off", "10% off from 10 bottles". */
    deal?: string | null;
    /** Lower prices of one dozen, box or bottle that start at a larger amount ("from" counts them too). */
    later?: { from: number; price: number }[];
    /** Every offer the cart can use for this unit. */
    offers?: UnitOffer[];
};

/** A color of the owner's own list, to pick from in the product form. The code is for item numbers: AW-JELLY-PNK. */
export type ListColor = { id: number; name: string; hex: string; code: string };

/** Its numbers count what is ordered at a time (UnitInfo.lot): $2 off a dozen, from 3 dozen. */
export type UnitOffer = { type: string; value: number; minQty: number | null };

export type ProductCardData = {
    id: number;
    slug: string;
    name: string;
    brand: string;
    itemNumber: string;
    image: string | null;
    category: string;
    categorySlug: string;
    badge: { text: string } | null;
    deal: string | null;
    packText: string;
    /** What is counted inside a dozen, box or carton: "pieces", "packs", "bottles". */
    pieces: string;
    hasColors: boolean;
    variantsText: string | null;
    inStock: boolean;
    groundOnly: boolean;
    /** An order with only such products pays no shipping. */
    shipsFree: boolean;
    defaultUnitId: number | null;
    defaultVariantId: number | null;
    units: UnitInfo[];
};

export type PosterData = {
    id: number | null;
    kind: 'ready' | 'own';
    look: 'purple' | 'pink' | 'gold';
    big: string;
    name: string;
    line: string;
    button: string;
    href: string;
    images: string[];
    /** "Buy 5, get 1 free": the 5, for the drawing. */
    buy: number | null;
    image: string | null;
    imagePhone: string | null;
    alt: string | null;
};

/** A wide picture at the top of the home page that opens a category. */
export type CategoryPictureData = { image: string; imagePhone: string; alt: string; href: string };

export type OrderStep = { name: string; done: boolean };

/** One order as buyers and staff see it (backend: Account/OrderController::presentDetail). */
export type OrderDetail = {
    number: string;
    date: string;
    status: string;
    statusLabel: string;
    buyerStatus: string;
    pay: string;
    method: string;
    shipMethod: string;
    ship: string;
    shipTo: Record<string, string | null> | null;
    shipToLabel: string;
    store: string;
    po: string | null;
    note: string | null;
    carrier: string | null;
    tracking: string | null;
    cancelReason: string | null;
    holdUntil: string | null;
    holdExpired: boolean;
    lines: {
        img: string | null;
        name: string;
        brand: string | null;
        item: string | null;
        unit: string;
        detail: string | null;
        q: number;
        /** "5 dozen" */
        amount: string;
        /** "Pink 2, Black 2, Lime 1" */
        colors: string | null;
        each: string;
        /** "$0.80 a pack" */
        eachText: string;
        deal: string | null;
        t: string;
        was: string | null;
        productId: number | null;
    }[];
    regular: string;
    discount: string | null;
    sub: string;
    shipCost: string;
    tax: string;
    taxExempt: boolean;
    total: string;
    steps: OrderStep[];
};
