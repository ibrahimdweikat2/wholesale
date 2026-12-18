import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { cn } from '@/lib/utils';

type Props = {
    order: { number: string; total: string; method: string; paid: boolean; holdUntil: string | null };
    doneLine: string;
    pay: { title: string; text: string } | null;
    timeline: { name: string; sub: string; done: boolean }[];
};

/** Checkout confirmation (second state of the Checkout artboard). */
export default function Confirmation({ order, doneLine, pay, timeline }: Props) {
    return (
        <main className="mx-auto max-w-[760px] px-4 pt-16 pb-20 text-center md:px-8">
            <Head title={`Order ${order.number} placed`} />
            <div className="mx-auto flex size-[84px] animate-rise items-center justify-center rounded-full bg-mint">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#111111" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                    <path d="M5 12.5l4.5 4.5L19 7.5" />
                </svg>
            </div>
            <h1 className="mt-[22px] font-display text-[44px] leading-none tracking-tight md:text-[52px]">Order {order.number} placed</h1>
            <p className="mt-2.5 text-[17px] text-mute">{doneLine}</p>

            {pay && (
                <div className="mt-7 rounded-[22px] bg-peach px-6 py-[22px] text-left text-[15px] leading-relaxed text-[#111]">
                    <div className="text-[13px] font-semibold tracking-[1px]">NEXT STEP · {pay.title}</div>
                    <div className="mt-1.5">{pay.text}</div>
                    <div className="mt-3 flex flex-wrap gap-2.5">
                        <span className="rounded-full bg-white px-3.5 py-2 text-sm font-semibold">Amount {order.total}</span>
                        <span className="rounded-full bg-white px-3.5 py-2 text-sm font-semibold">Memo {order.number}</span>
                        {order.holdUntil && <span className="rounded-full bg-white px-3.5 py-2 text-sm font-semibold">Stock held until {order.holdUntil}</span>}
                    </div>
                </div>
            )}

            <ol className="mt-8 grid grid-cols-2 gap-2 text-left sm:grid-cols-4">
                {timeline.map((t) => (
                    <li key={t.name}>
                        <div className={cn('h-1.5 rounded', t.done ? 'bg-done' : 'bg-[#E6E6E2]')} />
                        <div className="mt-2.5 text-sm font-semibold">{t.name}</div>
                        <div className="text-xs text-mute">{t.sub}</div>
                    </li>
                ))}
            </ol>

            <div className="mt-9 flex flex-wrap justify-center gap-3">
                <Link href="/account/orders" className="btn inline-flex h-[52px] items-center rounded-full bg-ink px-[26px] text-[15px] font-semibold text-canvas">
                    View my orders
                </Link>
                <Link href="/catalog" className="btn inline-flex h-[52px] items-center rounded-full border-[1.5px] border-ink px-[26px] text-[15px] font-semibold">
                    Back to the catalog
                </Link>
            </div>
        </main>
    );
}
