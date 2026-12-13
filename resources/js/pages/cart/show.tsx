import { Head, Link, router } from '@inertiajs/react';
import { Minus, Plus } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/lib/utils';

export type CartLineView = {
    id: number;
    mixed: boolean;
    brand: string;
    name: string;
    detail: string;
    image: string | null;
    cells: { img: string | null; c: string }[];
    unit: string;
    tag: string;
    each: string;
    wasEach: string | null;
    deal: string | null;
    hint: string | null;
    q: number;
    step: number;
    min: number;
    total: string;
    was: string | null;
    href: string;
};

type Summary = {
    lineCount: number;
    pieceCount: number;
    progress: { title: string; pct: number; note: string; done: boolean };
    savings: string | null;
    subtotal: string;
    shipping: string;
    shipNote: string;
    tax: string;
    taxNote: string;
    total: string;
    ready: boolean;
    groundOnly: boolean;
};

export function LineThumb({ line, size = 84 }: { line: CartLineView; size?: number }) {
    if (line.mixed) {
        return (
            <div className="grid shrink-0 grid-cols-6 gap-0.5 rounded-[14px] bg-[#111] p-[5px]" style={{ width: size, height: size }} aria-label="Mixed carton">
                {line.cells.slice(0, 24).map((c, i) => (
                    <span key={i} className="rounded-[3px] bg-white bg-cover bg-center" style={{ backgroundImage: c.img ? `url(${c.img})` : undefined, boxShadow: `inset 0 0 0 1.5px ${c.c}` }} />
                ))}
            </div>
        );
    }

    return line.image ? <img src={line.image} alt={line.name} className="shrink-0 rounded-[14px] bg-surface object-cover" style={{ width: size, height: size }} /> : <span className="shrink-0 rounded-[14px] bg-surface" style={{ width: size, height: size }} />;
}

/** Cart artboard. */
export default function CartPage({ lines, summary }: { lines: CartLineView[]; summary: Summary }) {
    const [busy, setBusy] = useState<number | null>(null);

    const setQty = (line: CartLineView, q: number) => {
        setBusy(line.id);
        router.patch(`/cart/lines/${line.id}`, { quantity: Math.max(0, q) }, { preserveScroll: true, onFinish: () => setBusy(null) });
    };

    const remove = (line: CartLineView) => {
        setBusy(line.id);
        router.delete(`/cart/lines/${line.id}`, { preserveScroll: true, onFinish: () => setBusy(null) });
    };

    return (
        <main className="mx-auto max-w-[1280px] px-4 pt-8 pb-20 md:px-8">
            <Head title="Your order" />
            <div className="flex flex-wrap items-end justify-between gap-3">
                <h1 className="font-display text-[44px] leading-none tracking-tight md:text-[56px]">
                    Your order{' '}
                    <span className="font-sans text-xl text-mute">
                        {summary.lineCount} lines · {summary.pieceCount.toLocaleString('en-US')} pieces
                    </span>
                </h1>
                <Link href="/catalog" className="text-sm font-semibold underline">
                    Keep shopping
                </Link>
            </div>

            <div className="mt-7 flex flex-col gap-8 lg:flex-row lg:items-start">
                <div className="flex min-w-0 flex-1 flex-col gap-3.5">
                    {lines.length > 0 && (
                        <div className="hidden grid-cols-[1fr_150px_140px_110px] gap-4 px-5 text-xs font-semibold tracking-[1px] text-mute md:grid">
                            <span>PRODUCT</span>
                            <span>SOLD AS</span>
                            <span>QUANTITY</span>
                            <span className="text-right">TOTAL</span>
                        </div>
                    )}
                    {lines.length === 0 && (
                        <div className="rounded-[20px] bg-surface p-10 text-center">
                            <p className="text-[17px]">Your order is empty.</p>
                            <Link href="/catalog" className="btn mt-4 inline-flex h-11 items-center rounded-full bg-ink px-5 text-sm font-semibold text-canvas">
                                Browse the catalog
                            </Link>
                        </div>
                    )}
                    {lines.map((l) => (
                        <div key={l.id} className={cn('grid animate-pop grid-cols-1 items-center gap-4 rounded-[20px] border border-line px-5 py-4 md:grid-cols-[1fr_150px_140px_110px]', busy === l.id && 'opacity-60')}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <LineThumb line={l} />
                                <div className="min-w-0">
                                    <div className="text-[11px] font-semibold tracking-[1px] text-mute">{l.brand}</div>
                                    <Link href={l.href} className="mt-0.5 block text-base font-medium hover:underline">
                                        {l.name}
                                    </Link>
                                    <div className="mt-1 text-[13px] leading-snug text-mute">{l.detail}</div>
                                    {l.hint && <div className="mt-1 text-[13px] font-semibold">{l.hint}</div>}
                                    <button type="button" onClick={() => remove(l)} className="mt-1.5 text-[13px] text-mute underline">
                                        Remove
                                    </button>
                                </div>
                            </div>
                            <div>
                                <span className="inline-block rounded-full px-3 py-1 text-[13px] font-semibold text-[#111]" style={{ background: l.tag }}>
                                    {l.unit}
                                </span>
                                <div className="mt-1.5 text-[13px] text-mute">
                                    {l.each} {l.wasEach && <s>{l.wasEach}</s>}
                                </div>
                                {l.deal && <span className="mt-1.5 inline-block rounded-full bg-blush px-2.5 py-0.5 text-xs font-semibold text-[#111]">{l.deal}</span>}
                            </div>
                            <div className="flex h-10 w-32 items-center justify-between rounded-full border border-[#D9D8D3]">
                                <button type="button" aria-label="Fewer" disabled={busy !== null} className="btn flex size-[38px] items-center justify-center" onClick={() => setQty(l, l.q - l.step < l.min ? 0 : l.q - l.step)}>
                                    <Minus className="size-4" />
                                </button>
                                <span className="text-[15px] font-semibold">{l.q}</span>
                                <button type="button" aria-label="More" disabled={busy !== null} className="btn flex size-[38px] items-center justify-center" onClick={() => setQty(l, l.q + l.step)}>
                                    <Plus className="size-4" />
                                </button>
                            </div>
                            <div className="md:text-right">
                                <div className="text-[17px] font-semibold">{l.total}</div>
                                {l.was && <s className="text-[13px] text-mute">{l.was}</s>}
                            </div>
                        </div>
                    ))}
                    <Link href="/#mixed" className="flex items-center gap-3.5 rounded-[20px] border-[1.5px] border-dashed border-[#D9D8D3] px-5 py-[18px] text-[15px] font-medium">
                        <span className="inline-flex size-10 items-center justify-center rounded-full bg-butter text-[22px] text-[#111]">+</span>
                        Build another mixed carton
                    </Link>
                </div>

                <aside className="flex w-full flex-col gap-4 rounded-3xl bg-surface p-6 lg:sticky lg:top-6 lg:w-[400px]">
                    <h2 className="text-xl font-semibold">Order summary</h2>
                    <div className="rounded-2xl bg-canvas px-4 py-3.5">
                        <div className="flex justify-between text-sm font-semibold">
                            <span>{summary.progress.title}</span>
                            <span>{summary.progress.pct}%</span>
                        </div>
                        <div className="mt-2.5 h-2 overflow-hidden rounded bg-[#E6E6E2]">
                            <div className="h-full rounded transition-[width] duration-500" style={{ width: `${summary.progress.pct}%`, background: summary.progress.done ? '#7FCFB3' : 'var(--lw-ink)' }} />
                        </div>
                        <div className="mt-2 text-[13px] text-mute">{summary.progress.note}</div>
                    </div>
                    <div className="flex flex-col gap-2.5 text-[15px]">
                        {summary.savings && (
                            <div className="flex items-center justify-between">
                                <span className="rounded-full bg-blush px-2.5 py-0.5 text-[13px] font-semibold text-[#111]">Offers</span>
                                <span className="font-semibold">−{summary.savings}</span>
                            </div>
                        )}
                        <div className="flex justify-between">
                            <span>Subtotal</span>
                            <span>{summary.subtotal}</span>
                        </div>
                        <div className="flex justify-between">
                            <span>Shipping</span>
                            <span>{summary.shipping}</span>
                        </div>
                        <div className="-mt-1 text-[13px] text-mute">{summary.shipNote}</div>
                        <div className="flex justify-between">
                            <span>Sales tax</span>
                            <span>{summary.tax}</span>
                        </div>
                        <div className="-mt-1 text-[13px] text-mute">{summary.taxNote}</div>
                    </div>
                    <div className="flex items-baseline justify-between border-t border-[#D9D8D3] pt-3.5">
                        <span className="text-base font-semibold">Total</span>
                        <span className="text-[30px] font-semibold">{summary.total}</span>
                    </div>
                    {summary.ready ? (
                        <Link href="/checkout" className="btn flex h-[54px] items-center justify-center rounded-full bg-ink text-base font-semibold text-canvas">
                            Go to checkout
                        </Link>
                    ) : (
                        <span className="flex h-[54px] items-center justify-center rounded-full bg-[#E6E6E2] text-base font-semibold text-mute">Reach the minimum to check out</span>
                    )}
                    <div className="flex flex-wrap gap-2 text-xs font-semibold">
                        {['Card', 'Zelle', 'Check'].map((m) => (
                            <span key={m} className="rounded-full bg-canvas px-3 py-1.5">
                                {m}
                            </span>
                        ))}
                    </div>
                </aside>
            </div>
        </main>
    );
}
