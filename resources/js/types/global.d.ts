import type { SharedProps } from '@/types';

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: SharedProps & { [key: string]: unknown };
        flashDataType: {
            toast?: { type: 'success' | 'info' | 'warning' | 'error'; message: string };
            quickOrder?: { line: string; ok: boolean; message: string }[];
        };
    }
}

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}
