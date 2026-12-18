import type { Done } from '@/features/api';
import type { ScreenArg } from '@/features/screens/screensSlice';
import { get, send } from '@/lib/http';

export const checkoutApi = {
    getCheckout: () => get<Record<string, unknown>>('/api/checkout'),
    /** Answers with redirect: the card payment screen or the confirmation. */
    placeOrder: (body: Record<string, unknown>) => send<Done>('post', '/api/checkout', body, { quiet: true }),
    getPayment: (arg: ScreenArg) => get<Record<string, unknown>>(`/api/checkout/orders/${arg.params.order}/pay`),
    getConfirmation: (arg: ScreenArg) => get<Record<string, unknown>>(`/api/orders/${arg.params.order}/placed`),
};
