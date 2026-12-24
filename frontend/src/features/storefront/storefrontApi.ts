import { get } from '@/lib/http';
import type { ScreenArg } from '@/features/screens/screensSlice';
import { apiPath } from '@/features/screens/screenThunks';

/** Public storefront. Prices are only in the JSON for approved buyers and staff. */
export const storefrontApi = {
    getHome: () => get<Record<string, unknown>>('/api/home'),
    getCatalog: (arg: ScreenArg) => get<Record<string, unknown>>(apiPath(arg)),
    getProduct: (arg: ScreenArg) => get<Record<string, unknown>>(`/api/products/${arg.params.slug}`),
    getBrands: () => get<Record<string, unknown>>('/api/brands'),
    getSales: () => get<Record<string, unknown>>('/api/sales'),
};
