import { createApiThunk } from '@/features/api';
import { createScreenThunk } from '@/features/screens/screenThunks';
import { checkoutApi } from './checkoutApi';

export const fetchCheckout = createScreenThunk('checkout', () => checkoutApi.getCheckout());
export const fetchPayment = createScreenThunk('checkoutPay', (arg) => checkoutApi.getPayment(arg));
export const fetchConfirmation = createScreenThunk('orderPlaced', (arg) => checkoutApi.getConfirmation(arg));

export const placeOrder = createApiThunk('checkout/placeOrder', checkoutApi.placeOrder);
