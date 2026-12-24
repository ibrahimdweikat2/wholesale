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
    /** How buyers order it: "dozen" for lip products and hair beads, otherwise the unit's own word. */
    soldBy: string;
    baseQty: number;
    step: number;
    min: number;
    onePerVariant: boolean;
    sub: string;
    price?: number;
    effective?: number;
    was?: number | null;
    offer?: { id: number; type: string; value: number; badge: string; minQty: number | null } | null;
};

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
