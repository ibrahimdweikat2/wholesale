import { money } from '@/lib/money';
import { cn } from '@/lib/utils';

/**
 * Wholesale price. When the server sent no price (guest / unapproved), a blurred
 * placeholder is drawn instead; the real number never reaches the browser.
 */
export function Price({
    cents,
    was,
    suffix,
    className,
    wasClassName,
}: {
    cents?: number | null;
    was?: number | null;
    suffix?: string;
    className?: string;
    wasClassName?: string;
}) {
    if (cents === undefined || cents === null) {
        return (
            <span className={cn('blur-price inline-flex items-baseline gap-2', className)} aria-label="Price shown after sign-in">
                $00.00{suffix && <span className="text-[13px] font-normal">{suffix}</span>}
            </span>
        );
    }

    return (
        <span className="inline-flex flex-wrap items-baseline gap-2">
            <span className={className}>
                {money(cents)}
                {suffix && <span className="ml-1 text-[13px] font-normal text-mute">{suffix}</span>}
            </span>
            {was && was > cents ? <s className={cn('text-sm text-mute', wasClassName)}>{money(was)}</s> : null}
        </span>
    );
}
