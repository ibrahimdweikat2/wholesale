import { createApiThunk } from '@/features/api';
import { createScreenThunk } from '@/features/screens/screenThunks';
import { accountApi } from './accountApi';

export const fetchAccount = createScreenThunk('account', () => accountApi.getAccount());
export const fetchAccountOrders = createScreenThunk('accountOrders', (arg) => accountApi.getOrders(arg));
export const fetchAccountOrder = createScreenThunk('accountOrder', (arg) => accountApi.getOrder(arg));
export const fetchAddresses = createScreenThunk('addresses', () => accountApi.getAddresses());
export const fetchDocuments = createScreenThunk('documents', () => accountApi.getDocuments());
export const fetchTeam = createScreenThunk('team', () => accountApi.getTeam());

export const uploadCheckPhoto = createApiThunk('account/uploadCheckPhoto', accountApi.uploadCheckPhoto, {
    reload: true,
});
export const addAddress = createApiThunk('account/addAddress', accountApi.addAddress, { reload: true });
export const updateAddress = createApiThunk('account/updateAddress', accountApi.updateAddress, { reload: true });
export const removeAddress = createApiThunk('account/removeAddress', accountApi.removeAddress, { reload: true });
export const uploadDocument = createApiThunk('account/uploadDocument', accountApi.uploadDocument, { reload: true });
export const inviteMember = createApiThunk('account/inviteMember', accountApi.inviteMember, { reload: true });
export const cancelInvitation = createApiThunk('account/cancelInvitation', accountApi.cancelInvitation, {
    reload: true,
});
export const removeMember = createApiThunk('account/removeMember', accountApi.removeMember, { reload: true });
export const sayMoneySent = createApiThunk('account/sayMoneySent', accountApi.sayMoneySent, { reload: true });
export const cancelOrder = createApiThunk('account/cancelOrder', accountApi.cancelOrder, { reload: true });
