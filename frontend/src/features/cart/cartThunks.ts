import { createApiThunk } from '@/features/api';
import { createScreenThunk } from '@/features/screens/screenThunks';
import { cartApi } from './cartApi';

export const fetchCart = createScreenThunk('cart', () => cartApi.getCart());

/** Card steppers and quick adds: only the badge and quantities change, the screen stays as it is. */
export const adjustCartLine = createApiThunk('cart/adjustLine', cartApi.addLine);
/** Product page "Add to order / Update order": the product screen reloads to show what is in the cart. */
export const saveProductLine = createApiThunk('cart/saveProductLine', cartApi.addLine, { reload: true });
export const updateCartLine = createApiThunk('cart/updateLine', cartApi.updateLine, { reload: true });
export const removeCartLine = createApiThunk('cart/removeLine', cartApi.removeLine, { reload: true });
export const quickOrder = createApiThunk('cart/quickOrder', cartApi.quickOrder);
/** Goes to the cart (the API answers with redirect: /cart). */
export const reorder = createApiThunk('cart/reorder', cartApi.reorder);
