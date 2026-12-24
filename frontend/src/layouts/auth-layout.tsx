import type { ReactNode } from 'react';
import { Outlet } from 'react-router';
import { LazyImage } from '@/components/lazy-image';
import { useContact } from '@/components/lw/contact';
import { PlainHeader, SkipLink } from '@/components/lw/store-header';
import { useSession } from '@/hooks/use-session';

/** Only the logo and the way to a person, so nothing takes people away from the form. */
export function PlainLayout() {
    return (
        <div className="flex min-h-screen flex-col">
            <SkipLink />
            <PlainHeader />
            <main id="main" tabIndex={-1} className="flex-1 outline-none">
                <Outlet />
            </main>
        </div>
    );
}

/** Sign in, passwords, email check and invitations: one short form, with product photos beside it on wide screens. */
export default function AuthLayout({
    title,
    description,
    children,
}: {
    title?: string;
    description?: ReactNode;
    children: ReactNode;
}) {
    const { categories } = useSession();
    const { words } = useContact();
    const photos = categories.flatMap((c) => c.images.slice(0, 2)).slice(0, 5);

    return (
        <div className="page-wrap sign-in-page">
            <div>
                {title && <h1>{title}</h1>}
                {description && <p className="lead mt-2">{description}</p>}
                {children}
            </div>
            <div className="stack hidden gap-6 desk:flex">
                {photos.length === 5 && (
                    <div className="photo-mosaic" aria-hidden>
                        {photos.map((src) => (
                            <LazyImage key={src} src={src} alt="" />
                        ))}
                    </div>
                )}
                {words && (
                    <div className="card tinted">
                        <h2 className="text-[1.3125rem]">Stuck? Talk to a person</h2>
                        <p className="mt-2">You can {words}.</p>
                    </div>
                )}
            </div>
        </div>
    );
}
