import type { ReactNode } from 'react';
import { useSession } from '@/hooks/use-session';
import { telHref } from '@/lib/store-text';

/** "call (555) 010-0199 or write to help@…", with what the owner filled in. Null when there is neither. */
export function useContact(): { words: ReactNode; phone: string | null; email: string | null } {
    const { phone, email } = useSession().store;
    const call = phone && (
        <>
            call{' '}
            <a href={telHref(phone)} className="font-bold whitespace-nowrap text-link underline">
                {phone}
            </a>
        </>
    );
    const write = email && (
        <>
            write to{' '}
            <a href={`mailto:${email}`} className="font-bold break-words text-link underline">
                {email}
            </a>
        </>
    );

    return {
        phone,
        email,
        words:
            call && write ? (
                <>
                    {call} or {write}
                </>
            ) : (
                call || write || null
            ),
    };
}
