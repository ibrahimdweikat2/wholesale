export type AuthUser = {
    id: number;
    name: string;
    email: string;
    emailVerified: boolean;
    role: 'buyer' | 'admin' | 'super_admin';
    roleLabel: string;
    isOwner: boolean;
    company: {
        id: number;
        name: string;
        status: 'pending' | 'info_requested' | 'approved' | 'declined' | 'on_hold';
        statusLabel: string;
        initial: string;
    } | null;
};

/** Kept for the starter-kit settings pages. */
export type User = AuthUser & { email_verified_at?: string | null; [key: string]: unknown };

export type Auth = {
    user: AuthUser | null;
};
