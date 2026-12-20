import type { Auth } from '@/types/auth';

export type * from './auth';
export type * from './ui';

export type Can = {
    seePrices: boolean;
    order: boolean;
    staff: boolean;
    admin: boolean;
    /** Only there for a super admin. */
    superAdmin?: boolean;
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

/** Where the back office listens for changes (backend: SessionPayload::live()). */
export type Live = { key: string; host: string; port: number; scheme: string; alerts: boolean };

export type AdminCounts = { orders: number; applications: number; payments: number; customers: number };

/** GET /api/session: what every screen shares (backend: App/Support/SessionPayload.php). */
export type SessionData = {
    name: string;
    auth: Auth;
    can: Can;
    cartCount: number;
    cartQty: Record<string, number>;
    topBar: TopBar;
    theme: { key: string; vars: Record<string, string> };
    store: { minimum: number; freeShipping: number; approvalSla: string; siteName: string };
    passwordRules: string;
    /** Null for buyers, and on a server without a WebSocket. */
    live: Live | null;
    /** What this person can be notified of on their devices, and the key to turn it on. */
    push: { key: string; topics: ('store' | 'orders' | 'offers')[] } | null;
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
    badge: { text: string; color: string } | null;
    deal: string | null;
    packText: string;
    variantsText: string | null;
    inStock: boolean;
    groundOnly: boolean;
    defaultUnitId: number | null;
    defaultVariantId: number | null;
    units: UnitInfo[];
};
