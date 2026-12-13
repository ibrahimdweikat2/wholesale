import { cn } from '@/lib/utils';

export type OrderLine = {
    img: string | null;
    name: string;
    brand: string | null;
    item: string | null;
    unit: string;
    detail: string | null;
    mixed: boolean;
    q: number;
    each: string;
    deal: string | null;
    t: string;
    was: string | null;
    productId: number | null;
};

export type OrderDetailData = {
    number: string;
    date: string;
    status: string;
    statusLabel: string;
    buyerStatus: string;
    color: string;
    pay: string;
    method: string;
    shipMethod: string;
    ship: string;
    shipTo: Record<string, string | boolean | null>;
    shipToLabel: string;
    store: string;
    po: string | null;
    note: string | null;
    carrier: string | null;
    tracking: string | null;
    cancelReason: string | null;
    holdUntil: string | null;
    holdExpired: boolean;
    lines: OrderLine[];
    regular: string;
    discount: string | null;
    sub: string;
    shipCost: string;
    tax: string;
    taxExempt: boolean;
    total: string;
    steps: { name: string; done: boolean }[];
    events: { to: string; at: string; note: string | null }[];
};

export function OrderLines({ lines, compact = false }: { lines: OrderLine[]; compact?: boolean }) {
    return (
        <div className="flex flex-col gap-2.5">
            {lines.map((l, i) => (
                <div key={i} className="flex items-center gap-2.5">
                    {l.img ? <img src={l.img} alt="" className={cn('shrink-0 rounded-[10px] bg-surface object-cover', compact ? 'size-12' : 'size-14')} /> : <span className="size-12 shrink-0 rounded-[10px] bg-surface" />}
                    <span className="min-w-0 flex-1 text-sm leading-snug">
                        {l.name}
                        <span className="block text-xs text-mute">
                            {l.unit} × {l.q}
                            {l.detail ? ` · ${l.detail}` : ''}
                            {l.deal ? ` · ${l.deal}` : ''}
                        </span>
                    </span>
                    <span className="text-right text-sm font-semibold">
                        {l.t}
                        {l.was && <s className="block text-xs font-normal text-mute">{l.was}</s>}
                    </span>
                </div>
            ))}
        </div>
    );
}

export function OrderTotals({ order }: { order: OrderDetailData }) {
    return (
        <div className="flex flex-col gap-1.5 border-t border-line pt-3 text-sm">
            {order.discount && (
                <div className="flex justify-between">
                    <span>Offers</span>
                    <span>−{order.discount}</span>
                </div>
            )}
            <div className="flex justify-between">
                <span>Subtotal</span>
                <span>{order.sub}</span>
            </div>
            <div className="flex justify-between">
                <span>Shipping</span>
                <span>{order.shipCost}</span>
            </div>
            <div className="flex justify-between">
                <span>Sales tax{order.taxExempt ? ' (exempt)' : ''}</span>
                <span>{order.tax}</span>
            </div>
            <div className="flex justify-between text-[17px] font-semibold">
                <span>Total</span>
                <span>{order.total}</span>
            </div>
        </div>
    );
}

export function OrderSteps({ steps }: { steps: { name: string; done: boolean }[] }) {
    return (
        <ol className="grid grid-cols-5 gap-1.5">
            {steps.map((t) => (
                <li key={t.name}>
                    <div className={cn('h-1.5 rounded-sm', t.done ? 'bg-done' : 'bg-[#E6E6E2]')} />
                    <div className="mt-1.5 text-[11px] font-semibold">{t.name}</div>
                </li>
            ))}
        </ol>
    );
}
