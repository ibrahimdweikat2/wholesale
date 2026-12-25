import type { ComponentType, ReactNode } from 'react';
import { Suspense } from 'react';
import type { RouteObject } from 'react-router';
import { createBrowserRouter, Navigate, Outlet, useLocation, useSearchParams } from 'react-router';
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
import { PageError } from '@/features/screens/PageError';
import { Screen, ScreenError } from '@/features/screens/Screen';
import { lazyPage } from '@/features/screens/lazyPage';
import { selectSessionKnown } from '@/features/session/sessionSlice';
import type { ScreenThunk } from '@/features/screens/screenThunks';
import { fetchProfile } from '@/features/settings/settingsThunks';
import { fetchBrands, fetchCatalog, fetchHome, fetchProduct, fetchSales } from '@/features/storefront/storefrontThunks';
import { afterSignIn, signInPath } from '@/lib/navigation';
import AccountLayout from '@/layouts/account-layout';
import AdminLayout from '@/layouts/admin-layout';
import AuthLayout, { PlainLayout } from '@/layouts/auth-layout';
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
const AdminHelp = lazyPage(() => import('@/pages/admin/help'));
const AdminHomePage = lazyPage(() => import('@/pages/admin/home/index'));
const AdminPoster = lazyPage(() => import('@/pages/admin/home/poster'));
const AdminOffers = lazyPage(() => import('@/pages/admin/offers'));
const AdminOrders = lazyPage(() => import('@/pages/admin/orders'));
const AdminOverview = lazyPage(() => import('@/pages/admin/overview'));
const AdminPayments = lazyPage(() => import('@/pages/admin/payments'));
const AdminProductForm = lazyPage(() => import('@/pages/admin/products/form'));
const AdminProducts = lazyPage(() => import('@/pages/admin/products/index'));
const AdminSettings = lazyPage(() => import('@/pages/admin/settings'));
const AdminTopBar = lazyPage(() => import('@/pages/admin/top-bar'));
const AdminVisitors = lazyPage(() => import('@/pages/admin/visitors'));
const AdminServer = lazyPage(() => import('@/pages/admin/server'));
const Apply = lazyPage(() => import('@/pages/auth/apply'));
const Invitation = lazyPage(() => import('@/pages/auth/invitation'));
const CartPage = lazyPage(() => import('@/pages/cart/show'));
const Confirmation = lazyPage(() => import('@/pages/checkout/confirmation'));
const Pay = lazyPage(() => import('@/pages/checkout/pay'));
const Checkout = lazyPage(() => import('@/pages/checkout/show'));
const Profile = lazyPage(() => import('@/pages/settings/profile'));
const Catalog = lazyPage(() => import('@/pages/storefront/catalog'));
const Home = lazyPage(() => import('@/pages/storefront/home'));
const ProductPage = lazyPage(() => import('@/pages/storefront/product'));
const Brands = lazyPage(() => import('@/pages/storefront/brands'));
const HelpPage = lazyPage(() => import('@/pages/storefront/help'));
const QuickOrder = lazyPage(() => import('@/pages/storefront/quick-order'));
const Sales = lazyPage(() => import('@/pages/storefront/sales'));

/** A route whose data comes from the API: the screen's fetch thunk + the page that shows it. */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const screen = (thunk: ScreenThunk<any>, page: ComponentType<any>, skeleton: ReactNode) => (
    <Screen thunk={thunk} component={page} skeleton={skeleton} />
);

/** A page of the store that needs no data of its own. It starts at the top, like every screen. */
const plain = (Page: ComponentType, skeleton: ReactNode) => (
    <Suspense fallback={skeleton}>
        <Page />
    </Suspense>
);

/** A short form with its title, in the layout of the sign-in page. */
const form = (Page: ComponentType & { layout: { title: string; description: string } }) => (
    <AuthLayout {...Page.layout}>
        <Page />
    </AuthLayout>
);

/** Signed-in people do not need the sign-in and apply screens. They go where signing in brings them (LoginResponse). */
function GuestOnly() {
    const { auth, can } = useAppSelector((s) => s.session.data);
    const [params] = useSearchParams();
    if (!auth.user) {
        return <Outlet />;
    }
    const approved = ['approved', 'on_hold'].includes(auth.user.company?.status ?? '');
    const office = can.packingOnly ? '/admin/orders' : '/admin';

    return (
        <Navigate to={afterSignIn(params.get('return'), can.staff ? office : approved ? '/' : '/account')} replace />
    );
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
    const location = useLocation();

    return user || !known ? <Outlet /> : <Navigate to={signInPath(location)} replace />;
}

function StaffOnly() {
    const known = useAppSelector(selectSessionKnown);
    const can = useAppSelector((s) => s.session.data.can);
    if (known && !can.staff) {
        return <Navigate to="/" replace />;
    }

    return <Outlet />;
}

/** A page of the back office without data of its own, so no 403 of the API keeps other staff out. */
function SuperAdminOnly({ children }: { children: ReactNode }) {
    const known = useAppSelector(selectSessionKnown);
    const can = useAppSelector((s) => s.session.data.can);
    if (can.superAdmin) {
        return children;
    }

    return known ? (
        <Navigate to={can.packingOnly ? '/admin/orders' : '/admin'} replace />
    ) : (
        <AdminSkeleton stats={false} detail={false} />
    );
}

/** When one of these pages cannot be shown, <PageError> takes its place and the layout around it stays. */
const guarded = (pages: RouteObject[]): RouteObject[] => [{ ErrorBoundary: PageError, children: pages }];

const routes: RouteObject[] = [
    {
        Component: StoreLayout,
        children: guarded([
            { index: true, element: screen(fetchHome, Home, <HomeSkeleton />) },
            { path: 'catalog/:slug?', element: screen(fetchCatalog, Catalog, <CatalogSkeleton />) },
            { path: 'products/:slug', element: screen(fetchProduct, ProductPage, <ProductSkeleton />) },
            { path: 'brands', element: screen(fetchBrands, Brands, <SalesSkeleton />) },
            { path: 'help', element: plain(HelpPage, <SalesSkeleton />) },
            { path: 'quick-order', element: plain(QuickOrder, <CartSkeleton />) },
            { path: 'sales', element: screen(fetchSales, Sales, <SalesSkeleton />) },
            {
                Component: SignedIn,
                children: [
                    { path: 'cart', element: screen(fetchCart, CartPage, <CartSkeleton />) },
                    { path: 'checkout', element: screen(fetchCheckout, Checkout, <CheckoutSkeleton />) },
                    {
                        path: 'checkout/orders/:order/pay',
                        element: screen(fetchPayment, Pay, <DetailSkeleton />),
                    },
                    {
                        path: 'orders/:order/placed',
                        element: screen(fetchConfirmation, Confirmation, <DetailSkeleton />),
                    },
                    {
                        Component: AccountLayout,
                        children: guarded([
                            { path: 'account', element: screen(fetchAccount, AccountPending, <AccountSkeleton />) },
                            {
                                path: 'account/orders',
                                element: screen(fetchAccountOrders, AccountOrders, <AccountSkeleton stats rows={4} />),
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
                                element: <Navigate to="/settings/profile" replace />,
                            },
                        ]),
                    },
                ],
            },
        ]),
    },
    {
        Component: PlainLayout,
        children: guarded([
            {
                Component: MayApply,
                children: [{ path: 'apply', element: screen(fetchApply, Apply, <ApplySkeleton />) }],
            },
            {
                Component: GuestOnly,
                children: [
                    { path: 'login', element: form(Login) },
                    { path: 'forgot-password', Component: ForgotPassword },
                    { path: 'reset-password/:token', element: form(ResetPassword) },
                    {
                        path: 'invitations/:token',
                        element: screen(
                            fetchInvitation,
                            Invitation,
                            <AuthLayout title="Invitation">
                                <AuthCardSkeleton />
                            </AuthLayout>,
                        ),
                    },
                ],
            },
            {
                Component: SignedIn,
                children: [
                    { path: 'verify-email', Component: VerifyEmail },
                    { path: 'confirm-password', element: form(ConfirmPassword) },
                ],
            },
        ]),
    },
    {
        Component: SignedIn,
        children: [
            {
                path: 'admin',
                Component: StaffOnly,
                children: [
                    {
                        Component: AdminLayout,
                        children: guarded([
                            {
                                index: true,
                                element: screen(admin.fetchOverview, AdminOverview, <AdminSkeleton />),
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
                                path: 'server',
                                element: screen(admin.fetchServer, AdminServer, <AdminSkeleton detail={false} />),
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
                                path: 'home-page',
                                element: screen(admin.fetchHomePage, AdminHomePage, <AdminSkeleton stats={false} />),
                            },
                            {
                                path: 'home-page/poster/:poster?',
                                element: screen(admin.fetchPoster, AdminPoster, <AdminFormSkeleton />),
                            },
                            {
                                path: 'help',
                                element: (
                                    <SuperAdminOnly>
                                        {plain(AdminHelp, <AdminSkeleton stats={false} detail={false} />)}
                                    </SuperAdminOnly>
                                ),
                            },
                            {
                                path: 'appearance',
                                element: screen(
                                    admin.fetchAppearance,
                                    AdminAppearance,
                                    <AdminSkeleton stats={false} detail={false} />,
                                ),
                            },
                        ]),
                    },
                ],
            },
        ],
    },
    { path: '*', Component: StoreLayout, children: [{ path: '*', Component: NotFound }] },
];

// The outer one is for the layouts themselves.
export const router = createBrowserRouter(guarded(routes));

function NotFound() {
    return <ScreenError status={404} />;
}
