import type { ComponentType, ReactNode } from 'react';
import { createBrowserRouter, Navigate, Outlet } from 'react-router';
import { useAppSelector } from '@/app/hooks';
import {
    fetchAccount,
    fetchAccountOrder,
    fetchAccountOrders,
    fetchAddresses,
    fetchDocuments,
    fetchTeam,
} from '@/features/account/accountThunks';
import * as admin from '@/features/admin/adminThunks';
import { fetchApply, fetchInvitation } from '@/features/auth/authThunks';
import { fetchCart } from '@/features/cart/cartThunks';
import { fetchCheckout, fetchConfirmation, fetchPayment } from '@/features/checkout/checkoutThunks';
import { Screen } from '@/features/screens/Screen';
import { lazyPage } from '@/features/screens/lazyPage';
import { selectSessionKnown } from '@/features/session/sessionSlice';
import type { ScreenThunk } from '@/features/screens/screenThunks';
import { fetchProfile, fetchSecurity } from '@/features/settings/settingsThunks';
import { fetchCatalog, fetchHome, fetchProduct, fetchSales } from '@/features/storefront/storefrontThunks';
import AccountLayout from '@/layouts/account-layout';
import AdminLayout from '@/layouts/admin-layout';
import AuthLayout from '@/layouts/auth-layout';
import StoreLayout from '@/layouts/store-layout';
import {
    AccountSkeleton,
    AdminFormSkeleton,
    AdminSkeleton,
    ApplySkeleton,
    AuthCardSkeleton,
    CartSkeleton,
    CatalogSkeleton,
    CheckoutSkeleton,
    DetailSkeleton,
    FormSkeleton,
    HomeSkeleton,
    ProductSkeleton,
    SalesSkeleton,
} from '@/components/skeletons';
import ConfirmPassword from '@/pages/auth/confirm-password';
import ForgotPassword from '@/pages/auth/forgot-password';
import Login from '@/pages/auth/login';
import ResetPassword from '@/pages/auth/reset-password';
import VerifyEmail from '@/pages/auth/verify-email';

// Each screen is its own chunk, loaded when it is first opened.
const AccountDocuments = lazyPage(() => import('@/pages/account/documents'));
const AccountAddresses = lazyPage(() => import('@/pages/account/addresses'));
const AccountOrderShow = lazyPage(() => import('@/pages/account/orders/show'));
const AccountOrders = lazyPage(() => import('@/pages/account/orders/index'));
const AccountPending = lazyPage(() => import('@/pages/account/pending'));
const AccountTeam = lazyPage(() => import('@/pages/account/team'));
const AdminAppearance = lazyPage(() => import('@/pages/admin/appearance'));
const AdminApplications = lazyPage(() => import('@/pages/admin/applications'));
const AdminBackups = lazyPage(() => import('@/pages/admin/backups'));
const AdminBrands = lazyPage(() => import('@/pages/admin/brands'));
const AdminCategories = lazyPage(() => import('@/pages/admin/categories'));
const AdminCustomers = lazyPage(() => import('@/pages/admin/customers'));
const AdminOffers = lazyPage(() => import('@/pages/admin/offers'));
const AdminOrders = lazyPage(() => import('@/pages/admin/orders'));
const AdminOverview = lazyPage(() => import('@/pages/admin/overview'));
const AdminPayments = lazyPage(() => import('@/pages/admin/payments'));
const AdminProductForm = lazyPage(() => import('@/pages/admin/products/form'));
const AdminProducts = lazyPage(() => import('@/pages/admin/products/index'));
const AdminSettings = lazyPage(() => import('@/pages/admin/settings'));
const AdminTopBar = lazyPage(() => import('@/pages/admin/top-bar'));
const AdminVisitors = lazyPage(() => import('@/pages/admin/visitors'));
const Apply = lazyPage(() => import('@/pages/auth/apply'));
const Invitation = lazyPage(() => import('@/pages/auth/invitation'));
const CartPage = lazyPage(() => import('@/pages/cart/show'));
const Confirmation = lazyPage(() => import('@/pages/checkout/confirmation'));
const Pay = lazyPage(() => import('@/pages/checkout/pay'));
const Checkout = lazyPage(() => import('@/pages/checkout/show'));
const Profile = lazyPage(() => import('@/pages/settings/profile'));
const Security = lazyPage(() => import('@/pages/settings/security'));
const Catalog = lazyPage(() => import('@/pages/storefront/catalog'));
const Home = lazyPage(() => import('@/pages/storefront/home'));
const ProductPage = lazyPage(() => import('@/pages/storefront/product'));
const Sales = lazyPage(() => import('@/pages/storefront/sales'));

/** A route whose data comes from the API: the screen's fetch thunk + the page that shows it. */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const screen = (thunk: ScreenThunk<any>, page: ComponentType<any>, skeleton: ReactNode) => (
    <Screen thunk={thunk} component={page} skeleton={skeleton} />
);

type LayoutText = { title?: string; description?: string };

/** Password reset, verification, confirmation and invitations share the small centered card. */
function AuthCard({ page: Page, children }: { page?: ComponentType & { layout?: LayoutText }; children?: ReactNode }) {
    const text = Page?.layout ?? (children ? { title: 'You are invited' } : {});

    return <AuthLayout {...text}>{Page ? <Page /> : children}</AuthLayout>;
}

/** Signed-in people do not need the sign-in and apply screens. */
function GuestOnly() {
    const session = useAppSelector((s) => s.session.data);
    if (session.auth.user) {
        return (
            <Navigate
                to={session.can.staff ? (session.can.packingOnly ? '/admin/orders' : '/admin') : '/account'}
                replace
            />
        );
    }

    return <Outlet />;
}

/** The apply screen is for visitors, and for the owner of a declined store who applies again. */
function MayApply() {
    const user = useAppSelector((s) => s.session.data.auth.user);

    return user?.isOwner && user.company?.status === 'declined' ? <Outlet /> : <GuestOnly />;
}

/**
 * Screens for signed-in people. The API is the real guard (401/403). While the
 * session is still loading, the screen already loads its data in parallel.
 */
function SignedIn() {
    const known = useAppSelector(selectSessionKnown);
    const user = useAppSelector((s) => s.session.data.auth.user);

    return user || !known ? <Outlet /> : <Navigate to="/login" replace />;
}

function StaffOnly() {
    const known = useAppSelector(selectSessionKnown);
    const can = useAppSelector((s) => s.session.data.can);
    if (known && !can.staff) {
        return <Navigate to="/" replace />;
    }

    return <Outlet />;
}

export const router = createBrowserRouter([
    {
        Component: StoreLayout,
        children: [
            { index: true, element: screen(fetchHome, Home, <HomeSkeleton />) },
            { path: 'catalog/:slug?', element: screen(fetchCatalog, Catalog, <CatalogSkeleton />) },
            { path: 'products/:slug', element: screen(fetchProduct, ProductPage, <ProductSkeleton />) },
            { path: 'sales', element: screen(fetchSales, Sales, <SalesSkeleton />) },
            {
                Component: SignedIn,
                children: [
                    { path: 'cart', element: screen(fetchCart, CartPage, <CartSkeleton />) },
                    { path: 'checkout', element: screen(fetchCheckout, Checkout, <CheckoutSkeleton />) },
                    {
                        path: 'checkout/orders/:order/pay',
                        element: screen(fetchPayment, Pay, <DetailSkeleton narrow />),
                    },
                    {
                        path: 'orders/:order/placed',
                        element: screen(fetchConfirmation, Confirmation, <DetailSkeleton />),
                    },
                    {
                        Component: AccountLayout,
                        children: [
                            { path: 'account', element: screen(fetchAccount, AccountPending, <AccountSkeleton />) },
                            {
                                path: 'account/orders',
                                element: screen(fetchAccountOrders, AccountOrders, <AccountSkeleton stats rows={6} />),
                            },
                            {
                                path: 'account/orders/:order',
                                element: screen(fetchAccountOrder, AccountOrderShow, <AccountSkeleton rows={3} />),
                            },
                            {
                                path: 'account/addresses',
                                element: screen(fetchAddresses, AccountAddresses, <AccountSkeleton rows={3} />),
                            },
                            {
                                path: 'account/documents',
                                element: screen(fetchDocuments, AccountDocuments, <AccountSkeleton rows={3} />),
                            },
                            {
                                path: 'account/team',
                                element: screen(fetchTeam, AccountTeam, <AccountSkeleton rows={3} />),
                            },
                            { path: 'settings', element: <Navigate to="/settings/profile" replace /> },
                            {
                                path: 'settings/profile',
                                element: screen(fetchProfile, Profile, <FormSkeleton fields={2} />),
                            },
                            {
                                path: 'settings/security',
                                element: screen(fetchSecurity, Security, <FormSkeleton fields={3} />),
                            },
                        ],
                    },
                ],
            },
        ],
    },
    {
        Component: MayApply,
        children: [{ path: 'apply', element: screen(fetchApply, Apply, <ApplySkeleton />) }],
    },
    {
        Component: GuestOnly,
        children: [
            { path: 'login', Component: Login },
            { path: 'forgot-password', element: <AuthCard page={ForgotPassword} /> },
            { path: 'reset-password/:token', element: <AuthCard page={ResetPassword} /> },
            {
                path: 'invitations/:token',
                element: <AuthCard>{screen(fetchInvitation, Invitation, <AuthCardSkeleton />)}</AuthCard>,
            },
        ],
    },
    {
        Component: SignedIn,
        children: [
            { path: 'verify-email', element: <AuthCard page={VerifyEmail} /> },
            { path: 'confirm-password', element: <AuthCard page={ConfirmPassword} /> },
            {
                path: 'admin',
                Component: StaffOnly,
                children: [
                    {
                        Component: AdminLayout,
                        children: [
                            {
                                index: true,
                                element: screen(admin.fetchOverview, AdminOverview, <AdminSkeleton sales />),
                            },
                            {
                                path: 'orders',
                                element: screen(admin.fetchAdminOrders, AdminOrders, <AdminSkeleton stats={false} />),
                            },
                            {
                                path: 'applications',
                                element: screen(
                                    admin.fetchApplications,
                                    AdminApplications,
                                    <AdminSkeleton stats={false} />,
                                ),
                            },
                            {
                                path: 'payments',
                                element: screen(admin.fetchPayments, AdminPayments, <AdminSkeleton detail={false} />),
                            },
                            {
                                path: 'customers',
                                element: screen(admin.fetchCustomers, AdminCustomers, <AdminSkeleton stats={false} />),
                            },
                            {
                                path: 'visitors',
                                element: screen(admin.fetchVisitors, AdminVisitors, <AdminSkeleton detail={false} />),
                            },
                            {
                                path: 'backups',
                                element: screen(
                                    admin.fetchBackups,
                                    AdminBackups,
                                    <AdminSkeleton stats={false} detail={false} />,
                                ),
                            },
                            {
                                path: 'settings',
                                element: screen(admin.fetchAdminSettings, AdminSettings, <AdminFormSkeleton />),
                            },
                            {
                                path: 'products',
                                element: screen(
                                    admin.fetchAdminProducts,
                                    AdminProducts,
                                    <AdminSkeleton stats={false} detail={false} />,
                                ),
                            },
                            {
                                path: 'products/create',
                                element: screen(admin.fetchProductForm, AdminProductForm, <AdminFormSkeleton />),
                            },
                            {
                                path: 'products/:product/edit',
                                element: screen(admin.fetchProductForm, AdminProductForm, <AdminFormSkeleton />),
                            },
                            {
                                path: 'categories',
                                element: screen(
                                    admin.fetchCategories,
                                    AdminCategories,
                                    <AdminSkeleton stats={false} />,
                                ),
                            },
                            {
                                path: 'brands',
                                element: screen(admin.fetchBrands, AdminBrands, <AdminSkeleton stats={false} />),
                            },
                            { path: 'offers', element: screen(admin.fetchOffers, AdminOffers, <AdminFormSkeleton />) },
                            { path: 'top-bar', element: screen(admin.fetchTopBar, AdminTopBar, <AdminFormSkeleton />) },
                            {
                                path: 'appearance',
                                element: screen(
                                    admin.fetchAppearance,
                                    AdminAppearance,
                                    <AdminSkeleton stats={false} detail={false} />,
                                ),
                            },
                        ],
                    },
                ],
            },
        ],
    },
    { path: '*', Component: StoreLayout, children: [{ path: '*', Component: NotFound }] },
]);

function NotFound() {
    return (
        <div className="mx-auto flex min-h-[50vh] max-w-[560px] flex-col items-center justify-center gap-3 px-4 text-center">
            <title>Page not found · AMANA</title>
            <h1 className="font-display text-[44px] leading-none tracking-tight">Page not found</h1>
            <a
                href="/"
                className="btn mt-3 inline-flex h-11 items-center rounded-full bg-ink px-5 text-sm font-semibold text-canvas"
            >
                Back to the store
            </a>
        </div>
    );
}
