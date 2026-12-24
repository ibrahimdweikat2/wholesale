import { createScreenThunk } from '@/features/screens/screenThunks';
import { storefrontApi } from './storefrontApi';

export const fetchHome = createScreenThunk('home', () => storefrontApi.getHome());
export const fetchCatalog = createScreenThunk('catalog', (arg) => storefrontApi.getCatalog(arg));
export const fetchProduct = createScreenThunk('product', (arg) => storefrontApi.getProduct(arg));
export const fetchBrands = createScreenThunk('brands', () => storefrontApi.getBrands());
export const fetchSales = createScreenThunk('sales', () => storefrontApi.getSales());
