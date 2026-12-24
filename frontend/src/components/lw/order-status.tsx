import { Check, CircleX, Package } from 'lucide-react';
import { Status } from '@/components/lw/kit';
import type { Tone } from '@/components/lw/kit';
import type { LucideIcon } from 'lucide-react';

const LOOK: Record<string, { tone: Tone; icon?: LucideIcon }> = {
    awaiting_payment: { tone: 'wait' },
    paid: { tone: 'ok' },
    packing: { tone: 'info', icon: Package },
    shipped: { tone: 'info' },
    delivered: { tone: 'ok', icon: Check },
    cancelled: { tone: 'off', icon: CircleX },
};

/** The state of an order in words, color and icon. */
export function OrderStatus({ status, label }: { status: string; label: string }) {
    const { tone, icon } = LOOK[status] ?? { tone: 'off' as const };

    return (
        <Status tone={tone} icon={icon}>
            {label}
        </Status>
    );
}
