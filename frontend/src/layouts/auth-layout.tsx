import { Link } from '@/components/link';
import { useSession } from '@/hooks/use-session';
import type { CSSProperties, ReactNode } from 'react';
import { Logo } from '@/components/lw/logo';

/** Simple centered layout for password reset, email verification and invitations. */
export default function AuthLayout({ title = '', description = '', children }: { title?: string; description?: string; children: ReactNode }) {
    const { theme } = useSession();

    return (
        <div className="flex min-h-screen flex-col items-center justify-center bg-surface px-4 py-12" style={(theme?.vars ?? {}) as CSSProperties}>
            <div className="w-full max-w-[440px] rounded-[28px] bg-canvas p-8 md:p-10">
                <Link href="/" className="mb-8 inline-block">
                    <Logo className="h-[60px]" sizes="190px" />
                </Link>
                {title && <h1 className="font-display text-[40px] leading-none tracking-tight">{title}</h1>}
                {description && <p className="mt-3 mb-6 text-[15px] text-mute">{description}</p>}
                {children}
            </div>
        </div>
    );
}
