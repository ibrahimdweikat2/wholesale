import type { Done } from '@/features/api';
import { get, send } from '@/lib/http';

/** Every cart change answers with the new cart badge and per-product quantities. */
export type CartDone<Extra = object> = Done<
    { cartCount: number; cartQty: Record<string, number>; cartTotal: number | null; cartShipsFree: boolean } & Extra
>;

export type AddLineBody = {
    product_id: number;
    unit_id: number;
    /** add: merge (cards, quick add) · set: replace the color split (product page) · adjust: ±delta (card steppers) */
    mode: 'add' | 'set' | 'adjust';
    items?: Record<number, number>;
    quantity?: number;
    delta?: number;
};

export type QuickOrderResult = { line: string; ok: boolean; message: string };

/** One line of a typed list, read by the API before anything is added to the cart. */
export type QuickOrderItem = {
    line: string;
    /** "Did you mean": products whose number looks like the typed one. */
    similar: { itemNumber: string; name: string }[];
} & (
    | { ok: false; message: string; product: null }
    | {
          ok: boolean;
          message: string | null;
          product: { name: string; slug: string; image: string | null; itemNumber: string };
          /** Counted the way it is ordered: 4 (dozen). */
          quantity: number;
          /** "dozen", "box of 24", and more than one of them. */
          word: string;
          words: string;
          min: number;
          totalCents: number;
          regularCents: number;
          free: number;
          colors: string[];
      }
);

export const cartApi = {
    getCart: () => get<Record<string, unknown>>('/api/cart'),
    addLine: (body: AddLineBody) => send<CartDone>('post', '/api/cart/lines', body),
    updateLine: ({ lineId, quantity }: { lineId: number; quantity: number }) =>
        send<CartDone>('patch', `/api/cart/lines/${lineId}`, { quantity }),
    removeLine: (lineId: number) => send<CartDone>('delete', `/api/cart/lines/${lineId}`),
    quickOrder: (body: { lines: string } | { file: File }) =>
        send<CartDone<{ quickOrder?: QuickOrderResult[] }>>('post', '/api/cart/quick-order', body),
    checkQuickOrder: (body: { lines: string } | { file: File }) =>
        send<{ items: QuickOrderItem[] }>('post', '/api/cart/quick-order/check', body),
    reorder: (orderNumber: string) => send<CartDone>('post', `/api/account/orders/${orderNumber}/reorder`),
};
