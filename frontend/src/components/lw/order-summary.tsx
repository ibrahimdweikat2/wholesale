import { Copy } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { LazyImage } from '@/components/lazy-image';
import { Button } from '@/components/lw/kit';
import { upper } from '@/lib/store-text';
import type { OrderDetail } from '@/types';

/** The small list of what is in an order, next to the total. */
export function MiniLines({
    lines,
}: {
    lines: { key: string | number; image: string | null; name: string; text: string; total: string }[];
}) {
    return (
        <ul className="stack gap-3">
            {lines.map((l) => (
                <li key={l.key} className="row nowrap gap-3">
                    {l.image ? <LazyImage src={l.image} alt="" className="thumb" /> : <span className="thumb" />}
                    <span className="min-w-0 flex-1 leading-[1.3]">
                        {l.name}
                        <span className="block text-sm text-mute">{l.text}</span>
                    </span>
                    <b className="tabular-nums">{l.total}</b>
                </li>
            ))}
        </ul>
    );
}

/** Products, savings, shipping, tax and the total. */
export function Totals({
    products,
    savings,
    shipping,
    shippingLabel = 'Shipping',
    shippingNote,
    tax,
    taxNote,
    total,
    children,
}: {
    /** Before offers. */
    products: string;
    savings: string | null;
    shipping: string;
    shippingLabel?: string;
    shippingNote?: string | null;
    tax: ReactNode;
    taxNote?: string;
    total: string;
    children?: ReactNode;
}) {
    return (
        <>
            <div className="totals tabular-nums">
                <div>
                    <span>Products</span>
                    <span>{products}</span>
                </div>
                {savings && (
                    <div className="font-bold text-ok">
                        <span>You save</span>
                        <span>−{savings}</span>
                    </div>
                )}
                <div>
                    <span>
                        {shippingLabel}
                        {shippingNote && <span className="block text-sm text-mute">{shippingNote}</span>}
                    </span>
                    <span>{shipping}</span>
                </div>
                <div>
                    <span>
                        Sales tax
                        {taxNote && <span className="block text-sm text-mute">{taxNote}</span>}
                    </span>
                    <span>{tax}</span>
                </div>
                <div className="total">
                    <span>Total</span>
                    <span>{total}</span>
                </div>
            </div>
            {children}
        </>
    );
}

/** Copies a text the buyer needs in their bank app, and says so. */
export function CopyButton({ text, children }: { text: string; children: ReactNode }) {
    const [copied, setCopied] = useState(false);

    return (
        <Button
            kind="secondary"
            icon={Copy}
            className="small mt-2"
            onClick={() => {
                void navigator.clipboard.writeText(text).then(() => {
                    setCopied(true);
                    window.setTimeout(() => setCopied(false), 2500);
                });
            }}
        >
            <span aria-live="polite">{copied ? 'Copied' : children}</span>
        </Button>
    );
}

/** The total of an order that was placed. */
export const OrderTotals = ({ order }: { order: OrderDetail }) => (
    <Totals
        products={order.regular}
        savings={order.discount}
        shipping={order.shipCost}
        shippingLabel={order.shipMethod === 'pickup' ? 'Pick up' : `${upper(order.shipMethod)} shipping`}
        tax={order.tax}
        taxNote={order.taxExempt ? 'None, there was a resale certificate' : undefined}
        total={order.total}
    />
);
