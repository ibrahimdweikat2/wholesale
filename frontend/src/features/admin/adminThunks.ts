import { createAppAsyncThunk } from '@/app/createAppAsyncThunk';
import { createApiThunk } from '@/features/api';
import { createScreenThunk, reloadScreen } from '@/features/screens/screenThunks';
import { fetchAdminCounts, fetchSession } from '@/features/session/sessionThunks';
import { toApiError } from '@/lib/api-error';
import { adminApi } from './adminApi';

// Screens
export const fetchOverview = createScreenThunk('admin/overview', () => adminApi.getOverview());
export const fetchAdminOrders = createScreenThunk('admin/orders', (arg) => adminApi.getScreen(arg));
export const fetchApplications = createScreenThunk('admin/applications', (arg) => adminApi.getScreen(arg));
export const fetchPayments = createScreenThunk('admin/payments', (arg) => adminApi.getScreen(arg));
export const fetchCustomers = createScreenThunk('admin/customers', (arg) => adminApi.getScreen(arg));
export const fetchAdminSettings = createScreenThunk('admin/settings', (arg) => adminApi.getScreen(arg));
export const fetchAdminProducts = createScreenThunk('admin/products', (arg) => adminApi.getScreen(arg));
export const fetchProductForm = createScreenThunk('admin/productForm', (arg) => adminApi.getProductForm(arg));
export const fetchCategories = createScreenThunk('admin/categories', (arg) => adminApi.getScreen(arg));
export const fetchBrands = createScreenThunk('admin/brands', (arg) => adminApi.getScreen(arg));
export const fetchOffers = createScreenThunk('admin/offers', (arg) => adminApi.getScreen(arg));
export const fetchHomePage = createScreenThunk('admin/homePage', (arg) => adminApi.getScreen(arg));
export const fetchPoster = createScreenThunk('admin/poster', (arg) => adminApi.getPoster(arg));
export const fetchTopBar = createScreenThunk('admin/topBar', (arg) => adminApi.getScreen(arg));
export const fetchAppearance = createScreenThunk('admin/appearance', (arg) => adminApi.getScreen(arg));
export const fetchVisitors = createScreenThunk('admin/visitors', (arg) => adminApi.getScreen(arg));
export const fetchServer = createScreenThunk('admin/server', (arg) => adminApi.getScreen(arg));
export const fetchBackups = createScreenThunk('admin/backups', (arg) => adminApi.getScreen(arg));

/** Changes in the back office reload the screen and the sidebar counts. */
function adminChange<Returned, Arg>(
    type: string,
    call: (arg: Arg) => Promise<Returned>,
    {
        menu,
        ...reload
    }: { fresh?: boolean; /** Also the menu and the texts of the store change. */ menu?: boolean } = {},
) {
    return createAppAsyncThunk(type, async (arg: Arg, { dispatch, rejectWithValue }) => {
        try {
            const result = await call(arg);
            if (!(result as { redirect?: string | null } | null)?.redirect) {
                await dispatch(reloadScreen(reload));
            }
            void dispatch(fetchAdminCounts());
            if (menu) {
                void dispatch(fetchSession());
            }

            return result;
        } catch (error) {
            return rejectWithValue(toApiError(error));
        }
    });
}

// Orders and payments
export const transitionOrder = adminChange('admin/transitionOrder', adminApi.transitionOrder);
export const cancelOrder = adminChange('admin/cancelOrder', adminApi.cancelOrder);
export const extendHold = adminChange('admin/extendHold', adminApi.extendHold);
export const advancePayment = adminChange('admin/advancePayment', adminApi.advancePayment);
export const remindPayment = createApiThunk('admin/remindPayment', adminApi.remindPayment);

// Applications and customers
export const decideApplication = adminChange('admin/decideApplication', adminApi.decideApplication);
export const updateCustomer = adminChange('admin/updateCustomer', adminApi.updateCustomer);
export const holdCustomer = adminChange('admin/holdCustomer', adminApi.holdCustomer);
export const reactivateCustomer = adminChange('admin/reactivateCustomer', adminApi.reactivateCustomer);
export const askCertificate = createApiThunk('admin/askCertificate', adminApi.askCertificate);
export const reviewCertificate = adminChange('admin/reviewCertificate', adminApi.reviewCertificate);

// Rules and settings
export const saveSettings = adminChange('admin/saveSettings', adminApi.saveSettings, { menu: true });
export const inviteStaff = adminChange('admin/inviteStaff', adminApi.inviteStaff);
export const cancelStaffInvitation = adminChange('admin/cancelStaffInvitation', adminApi.cancelStaffInvitation);
export const updateStaff = adminChange('admin/updateStaff', adminApi.updateStaff);

// Backups
export const requestBackup = createApiThunk('admin/requestBackup', adminApi.requestBackup, { reload: true });
export const backupLink = createApiThunk('admin/backupLink', adminApi.backupLink);

// Store content
export const createProduct = createApiThunk('admin/createProduct', adminApi.createProduct);
/** Starts the form over: new colors now have an id, new photos are saved and the stock may have moved. */
export const updateProduct = adminChange('admin/updateProduct', adminApi.updateProduct, { fresh: true });
export const archiveProduct = createApiThunk('admin/archiveProduct', adminApi.archiveProduct);
/** What is typed in the product form stays: only its list of colors is new. */
export const saveColor = adminChange('admin/saveColor', adminApi.saveColor);
export const deleteColor = adminChange('admin/deleteColor', adminApi.deleteColor);
export const saveCategory = adminChange('admin/saveCategory', adminApi.saveCategory, { menu: true });
export const moveCategory = adminChange('admin/moveCategory', adminApi.moveCategory, { menu: true });
export const deleteCategory = adminChange('admin/deleteCategory', adminApi.deleteCategory, { menu: true });
export const saveBrand = adminChange('admin/saveBrand', adminApi.saveBrand);
export const deleteBrand = adminChange('admin/deleteBrand', adminApi.deleteBrand);
export const saveOffer = adminChange('admin/saveOffer', adminApi.saveOffer);
export const toggleOffer = adminChange('admin/toggleOffer', adminApi.toggleOffer);

// Home page: posters and photos
export const saveHomePage = adminChange('admin/saveHomePage', adminApi.saveHomePage, { fresh: true });
export const uploadHomePicture = createApiThunk('admin/uploadHomePicture', adminApi.uploadHomePicture);
export const savePoster = createApiThunk('admin/savePoster', adminApi.savePoster);
export const deletePoster = createApiThunk('admin/deletePoster', adminApi.deletePoster);

export const publishTopBar = createAppAsyncThunk(
    'admin/publishTopBar',
    async (body: Record<string, unknown>, { dispatch, rejectWithValue }) => {
        try {
            const result = await adminApi.publishTopBar(body);
            await Promise.all([dispatch(reloadScreen()), dispatch(fetchSession())]);

            return result;
        } catch (error) {
            return rejectWithValue(toApiError(error));
        }
    },
);
/** The storefront palette is part of the session (theme). */
export const saveAppearance = createAppAsyncThunk(
    'admin/saveAppearance',
    async (body: { palette: string }, { dispatch, rejectWithValue }) => {
        try {
            const result = await adminApi.saveAppearance(body);
            await Promise.all([dispatch(reloadScreen()), dispatch(fetchSession())]);

            return result;
        } catch (error) {
            return rejectWithValue(toApiError(error));
        }
    },
);
