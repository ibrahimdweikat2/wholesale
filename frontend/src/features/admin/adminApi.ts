import type { Done } from '@/features/api';
import type { ScreenArg } from '@/features/screens/screensSlice';
import { apiPath } from '@/features/screens/screenThunks';
import { get, send } from '@/lib/http';
import type { ListColor } from '@/types';

type Body = Record<string, unknown>;
type Screen = Record<string, unknown>;

/** Back office. Each screen's data is GET /api + the screen path (with its filters). */
export const adminApi = {
    getScreen: (arg: ScreenArg) => get<Screen>(apiPath(arg)),
    getOverview: () => get<Screen>('/api/admin/overview'),
    getProductForm: (arg: ScreenArg) =>
        get<Screen>(
            arg.params.product ? `/api/admin/products/${arg.params.product}/edit` : '/api/admin/products/create',
        ),

    // Orders and payments
    /** expected_status is the status on the screen: if the order moved on in the meantime, nothing changes. */
    transitionOrder: ({ number, ...body }: Body & { number: string; expected_status: string }) =>
        send<Done>('post', `/api/admin/orders/${number}/transition`, body),
    cancelOrder: ({ number, ...body }: Body & { number: string }) =>
        send<Done>('post', `/api/admin/orders/${number}/cancel`, body),
    extendHold: (number: string) => send<Done>('post', `/api/admin/orders/${number}/extend-hold`),
    advancePayment: ({ id, ...body }: Body & { id: number; expected_status: string }) =>
        send<Done>('post', `/api/admin/payments/${id}/advance`, body),
    /** An email to the store: the money is not there yet, or the photo of its check cannot be read. */
    remindPayment: ({ id, about }: { id: number; about: 'money' | 'photo' }) =>
        send<Done>('post', `/api/admin/payments/${id}/remind`, { about }),

    // Applications and customers
    decideApplication: ({
        id,
        decision,
        ...body
    }: Body & { id: number; decision: 'approve' | 'request-document' | 'decline' }) =>
        send<Done>('post', `/api/admin/applications/${id}/${decision}`, body),
    updateCustomer: ({ id, ...body }: Body & { id: number }) => send<Done>('patch', `/api/admin/customers/${id}`, body),
    holdCustomer: ({ id, ...body }: Body & { id: number }) =>
        send<Done>('post', `/api/admin/customers/${id}/hold`, body),
    reactivateCustomer: (id: number) => send<Done>('post', `/api/admin/customers/${id}/reactivate`),
    askCertificate: (id: number) => send<Done>('post', `/api/admin/customers/${id}/ask-certificate`),

    /** A certificate an approved store sent later (renewal). */
    reviewCertificate: ({ id, decision, ...body }: Body & { id: number; decision: 'accept' | 'reject' }) =>
        send<Done>('post', `/api/admin/certificates/${id}/${decision}`, body),

    // Rules and settings
    saveSettings: (body: Body) => send<Done>('put', '/api/admin/settings', body, { quiet: true }),
    inviteStaff: (body: Body) => send<Done>('post', '/api/admin/team/invitations', body, { quiet: true }),
    cancelStaffInvitation: (id: number) => send<Done>('delete', `/api/admin/team/invitations/${id}`),
    updateStaff: ({ id, ...body }: Body & { id: number }) => send<Done>('patch', `/api/admin/team/${id}`, body),

    // Store content
    createProduct: (body: Body) => send<Done>('post', '/api/admin/products', body, { quiet: true }),
    updateProduct: ({ id, ...body }: Body & { id: number }) =>
        send<Done>('put', `/api/admin/products/${id}`, body, { quiet: true }),
    archiveProduct: (id: number) => send<Done>('delete', `/api/admin/products/${id}`),
    /** The list of colors in the product form. */
    saveColor: (body: { name: string; hex: string; code: string }) =>
        send<Done<{ color: ListColor }>>('post', '/api/admin/colors', body, { quiet: true }),
    deleteColor: (id: number) => send<Done>('delete', `/api/admin/colors/${id}`),
    saveCategory: ({ id, ...body }: Body & { id?: number | null }) =>
        send<Done>(id ? 'put' : 'post', id ? `/api/admin/categories/${id}` : '/api/admin/categories', body, {
            quiet: true,
        }),
    moveCategory: ({ id, by }: { id: number; by: -1 | 1 }) =>
        send<Done>('post', `/api/admin/categories/${id}/move`, { by }),
    deleteCategory: (id: number) => send<Done>('delete', `/api/admin/categories/${id}`),
    saveBrand: ({ id, ...body }: Body & { id?: number | null }) =>
        send<Done>(id ? 'put' : 'post', id ? `/api/admin/brands/${id}` : '/api/admin/brands', body, { quiet: true }),
    deleteBrand: (id: number) => send<Done>('delete', `/api/admin/brands/${id}`),
    saveOffer: ({ id, ...body }: Body & { id?: number | null }) =>
        send<Done>(id ? 'put' : 'post', id ? `/api/admin/offers/${id}` : '/api/admin/offers', body, { quiet: true }),
    toggleOffer: (id: number) => send<Done>('post', `/api/admin/offers/${id}/toggle`),
    publishTopBar: (body: Body) => send<Done>('post', '/api/admin/top-bar', body, { quiet: true }),
    // Home page
    /** Order, on and off, pictures and movement together: nothing shows in the store before this. */
    saveHomePage: (body: Body) => send<Done>('put', '/api/admin/home-page', body, { quiet: true }),
    uploadHomePicture: (body: { picture: File; size: 'computer' | 'phone' | 'look' }) =>
        send<Done<{ path: string; url: string }>>('post', '/api/admin/home-page/pictures', body, { silent: true }),
    getPoster: (arg: ScreenArg) =>
        get<Screen>(`/api/admin/home-page/poster${arg.params.poster ? `/${arg.params.poster}` : ''}`),
    savePoster: ({ id, ...body }: Body & { id?: number | null }) =>
        send<Done>(id ? 'put' : 'post', `/api/admin/home-page/posters${id ? `/${id}` : ''}`, body, { quiet: true }),
    deletePoster: (id: number) => send<Done>('delete', `/api/admin/home-page/posters/${id}`),

    requestBackup: () => send<Done>('post', '/api/admin/backups'),
    /** A link to the file that works for 2 minutes. Needs the password of the super admin. */
    backupLink: ({ id, part, password }: { id: string; part: string; password: string }) =>
        send<Done<{ url: string }>>('post', `/api/admin/backups/${id}/${part}/link`, { password }, { quiet: true }),
    saveAppearance: (body: { palette: string }) => send<Done>('put', '/api/admin/appearance', body),
};
