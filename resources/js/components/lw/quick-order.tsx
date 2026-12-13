import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Btn } from '@/components/lw/ui';
import { cn } from '@/lib/utils';

type Result = { line: string; ok: boolean; message: string };

/** Home "#reorder": two-click reorder + quick order by SKU (paste or CSV). */
export function ReorderAndQuickOrder({ recentOrders }: { recentOrders: { number: string; summary: string }[] }) {
    const { can, auth } = usePage().props;
    const [lines, setLines] = useState('MX488, 2 displays\n238, 48 packs');
    const [results, setResults] = useState<Result[]>([]);
    const [busy, setBusy] = useState(false);
    const file = useRef<HTMLInputElement>(null);

    useEffect(
        () =>
            router.on('flash', (event) => {
                const data = (event as CustomEvent).detail?.flash?.quickOrder as Result[] | undefined;
                if (data) {
                    setResults(data);
                }
            }),
        [],
    );

    const send = (payload: { lines: string } | { file: File }) => {
        setBusy(true);
        router.post('/cart/quick-order', payload, { preserveScroll: true, forceFormData: 'file' in payload, onFinish: () => setBusy(false) });
    };

    const locked = !can.order;

    return (
        <section id="reorder" className="mx-auto flex max-w-[1280px] scroll-mt-6 flex-wrap gap-6 px-4 py-24 md:px-8">
            <div className="lift flex-[1_1_400px] rounded-[28px] bg-surface p-7 md:p-9">
                <h2 className="font-display text-[40px] leading-none tracking-tight md:text-[44px]">Reorder in two clicks</h2>
                <p className="mt-3 mb-6 text-base text-mute">Your last orders stay one tap away, with today's stock and prices.</p>
                <div className="flex flex-col gap-2.5">
                    {recentOrders.length === 0 && (
                        <div className="rounded-2xl bg-canvas px-4 py-3.5 text-sm text-mute">
                            {auth.user ? 'Your orders will show here.' : 'Sign in to see your last orders.'}
                        </div>
                    )}
                    {recentOrders.map((o) => (
                        <div key={o.number} className="flex items-center justify-between rounded-2xl bg-canvas px-4 py-3.5 text-sm">
                            <span>
                                <b className="font-semibold">Order #{o.number}</b> · {o.summary}
                            </span>
                            <button type="button" disabled={locked} className="font-semibold underline disabled:opacity-50" onClick={() => router.post(`/account/orders/${o.number}/reorder`)}>
                                Reorder
                            </button>
                        </div>
                    ))}
                </div>
            </div>
            <div className="lift flex-[1_1_400px] rounded-[28px] border border-line p-7 md:p-9">
                <h2 className="font-display text-[40px] leading-none tracking-tight md:text-[44px]">Quick order by SKU</h2>
                <p className="mt-3 mb-6 text-base text-mute">Paste item numbers and quantities, or upload a CSV from your stock system.</p>
                <label htmlFor="sku" className="text-sm font-medium">
                    Item number and quantity, one per line
                </label>
                <textarea
                    id="sku"
                    rows={4}
                    value={lines}
                    onChange={(e) => setLines(e.target.value)}
                    className="mt-2 block w-full resize-y rounded-[14px] border border-line bg-canvas p-3.5 text-[15px] leading-relaxed text-ink"
                />
                <div className="mt-3.5 flex flex-wrap gap-2.5">
                    {locked ? (
                        <Link href={auth.user ? '/account' : '/login'} className="btn inline-flex h-[46px] items-center rounded-full bg-ink px-5 text-[15px] font-semibold text-canvas">
                            {auth.user ? 'Ordering opens after approval' : 'Sign in to order'}
                        </Link>
                    ) : (
                        <>
                            <Btn size="md" disabled={busy} onClick={() => send({ lines })}>
                                Add to order
                            </Btn>
                            <Btn variant="outline" disabled={busy} onClick={() => file.current?.click()}>
                                Upload CSV
                            </Btn>
                            <input
                                ref={file}
                                type="file"
                                accept=".csv,text/csv"
                                className="hidden"
                                aria-label="CSV file with sku, quantity, unit"
                                onChange={(e) => e.target.files?.[0] && send({ file: e.target.files[0] })}
                            />
                        </>
                    )}
                </div>
                {results.length > 0 && (
                    <ul className="mt-4 flex flex-col gap-1.5 text-sm" role="status">
                        {results.map((r, i) => (
                            <li key={i} className={cn('rounded-xl px-3 py-2', r.ok ? 'bg-mint' : 'bg-blush')}>
                                <b className="font-semibold">{r.line}</b> — {r.message}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </section>
    );
}
