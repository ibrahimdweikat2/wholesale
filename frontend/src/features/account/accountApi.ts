import type { Done } from '@/features/api';
import type { ScreenArg } from '@/features/screens/screensSlice';
import { apiPath } from '@/features/screens/screenThunks';
import { get, send } from '@/lib/http';

export type AddressBody = Record<string, unknown> & { id?: number };

export const accountApi = {
    /** Approved stores get redirect: /account/orders; others see their application status. */
    getAccount: () => get<Record<string, unknown>>('/api/account'),
    getOrders: (arg: ScreenArg) => get<Record<string, unknown>>(apiPath(arg)),
    getOrder: (arg: ScreenArg) => get<Record<string, unknown>>(`/api/account/orders/${arg.params.order}`),
    uploadCheckPhoto: ({ number, photo }: { number: string; photo: File }) =>
        send<Done>('post', `/api/account/orders/${number}/check-photo`, { check_photo: photo }),
    sayMoneySent: (number: string) => send<Done>('post', `/api/account/orders/${number}/sent`),
    cancelOrder: (number: string) => send<Done>('post', `/api/account/orders/${number}/cancel`),
    getAddresses: () => get<Record<string, unknown>>('/api/account/addresses'),
    getDocuments: () => get<Record<string, unknown>>('/api/account/documents'),
    getTeam: () => get<Record<string, unknown>>('/api/account/team'),

    addAddress: (body: AddressBody) =>
        send<Done<{ newAddressId: number }>>('post', '/api/account/addresses', body, { quiet: true }),
    updateAddress: ({ id, ...body }: AddressBody) =>
        send<Done>('put', `/api/account/addresses/${id}`, body, { quiet: true }),
    removeAddress: (id: number) => send<Done>('delete', `/api/account/addresses/${id}`),
    uploadDocument: (body: Record<string, unknown>) =>
        send<Done>('post', '/api/account/documents', body, { quiet: true }),
    inviteMember: (body: Record<string, unknown>) => send<Done>('post', '/api/account/team', body, { quiet: true }),
    cancelInvitation: (id: number) => send<Done>('delete', `/api/account/team/invitations/${id}`),
    removeMember: (id: number) => send<Done>('delete', `/api/account/team/${id}`),
};
