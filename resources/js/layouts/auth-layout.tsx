import { Link, usePage } from '@inertiajs/react';
import type { CSSProperties, ReactNode } from 'react';
import { Wordmark } from '@/components/lw/ui';

/** Simple centered layout for password reset, email verification and invitations. */
export default function AuthLayout({ title = '', description = '', children }: { title?: string; description?: string; children: ReactNode }) {
    const { theme } = usePage().props;

    return (
        <div className="flex min-h-screen flex-col items-center justify-center bg-surface px-4 py-12" style={(theme?.vars ?? {}) as CSSProperties}>
            <div className="w-full max-w-[440px] rounded-[28px] bg-canvas p-8 md:p-10">
                <Link href="/" className="mb-8 inline-block">
                    <Wordmark size={30} />
                </Link>
                {title && <h1 className="font-display text-[40px] leading-none tracking-tight">{title}</h1>}
                {description && <p className="mt-3 mb-6 text-[15px] text-mute">{description}</p>}
                {children}
            </div>
        </div>
    );
}
