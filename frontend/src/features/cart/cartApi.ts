import type { Done } from '@/features/api';
import { get, send } from '@/lib/http';

/** Every cart change answers with the new cart badge and per-product quantities. */
export type CartDone<Extra = object> = Done<{ cartCount: number; cartQty: Record<string, number> } & Extra>;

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

export const cartApi = {
    getCart: () => get<Record<string, unknown>>('/api/cart'),
    addLine: (body: AddLineBody) => send<CartDone>('post', '/api/cart/lines', body),
    updateLine: ({ lineId, quantity }: { lineId: number; quantity: number }) =>
        send<CartDone>('patch', `/api/cart/lines/${lineId}`, { quantity }),
    removeLine: (lineId: number) => send<CartDone>('delete', `/api/cart/lines/${lineId}`),
    quickOrder: (body: { lines: string } | { file: File }) =>
        send<CartDone<{ quickOrder?: QuickOrderResult[] }>>('post', '/api/cart/quick-order', body),
    reorder: (orderNumber: string) => send<CartDone>('post', `/api/account/orders/${orderNumber}/reorder`),
};
