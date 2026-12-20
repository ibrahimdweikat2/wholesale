import { useAppDispatch } from '@/app/hooks';
import { LazyImage } from '@/components/lazy-image';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { PushInvite } from '@/components/push-settings';
import { decideApplication, transitionOrder } from '@/features/admin/adminThunks';
import { useSession } from '@/hooks/use-session';
import { useState } from 'react';
import { AdminTitle, Card } from '@/layouts/admin-layout';
import { Btn, Initial, StatCard, tint } from '@/components/lw/ui';

type Change = { percent: number; against: string };
type Props = {
    today: string;
    sales: { label: string; amount: string; orders: number; change: Change }[];
    stats: { ordersToday: number; orderedToday: string; waitingAmount: string; waitingCount: number; pendingApps: number; oldestApp: string; toPack: number };
    apps: { id: number; initial: string; name: string; meta: string }[];
    payments: { id: number; number: string; amount: string; method: string; color: string; who: string }[];
    packing: { number: string; who: string; img: string | null; items: string; ship: string; state: string; status: string; color: string; next: string | null; needsTracking: boolean }[];
};

/** How sales moved since the period before: "▲ 35.2% vs November". 0% also when there is nothing to compare with. */
function SalesChange({ percent, against }: Change) {
    if (!percent) return <span className="block text-mute">0% vs {against}</span>;
    const up = percent > 0;
    return (
        <span className="block">
            <span className={up ? 'font-semibold text-[#17633F]' : 'font-semibold text-danger'}>
                <span aria-hidden>{up ? '▲' : '▼'} </span>
                <span className="sr-only">{up ? 'Up ' : 'Down '}</span>
                {Math.abs(percent).toLocaleString('en-US')}%
            </span>{' '}
            vs {against}
        </span>
    );
}

/** Admin artboard: overview. */
export default function Overview({ today, sales, stats, apps, payments, packing }: Props) {
    const { auth } = useSession();
    const dispatch = useAppDispatch();
    const [busy, setBusy] = useState<string | null>(null);
    // One-click actions of the overview (approve, next order step); the screen reloads afterwards.
    const post = (key: string, change: Promise<unknown>) => {
        setBusy(key);
        change.catch(() => undefined).finally(() => setBusy(null));
    };

    const hour = new Date().getHours();
    const greet = hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';

    return (
        <>
            <Head title="Admin overview" />
            <AdminTitle
                title={`${greet}, ${auth.user?.name.split(' ')[0]}`}
                sub={today}
                action={
                    <Link href="/admin/orders" className="btn inline-flex h-11 items-center rounded-full bg-[#111] px-[18px] text-sm font-semibold text-white">
                        Open all orders
                    </Link>
                }
            />

            <PushInvite className="mt-[22px]" />

            <section className="mt-[22px]">
                <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                    <h2 className="text-lg font-semibold">Sales</h2>
                    <span className="text-[13px] text-mute">Paid orders only. Zelle and checks count once you confirm the payment.</span>
                </div>
                <div className="mt-2.5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
                    {sales.map((s, i) => (
                        <StatCard
                            key={s.label}
                            label={s.label}
                            value={s.amount}
                            sub={
                                <>
                                    <SalesChange {...s.change} />
                                    {s.orders.toLocaleString('en-US')} paid {s.orders === 1 ? 'order' : 'orders'}
                                </>
                            }
                            tint={i === 0 ? '#CDEFE3' : undefined}
                        />
                    ))}
                </div>
            </section>

            <h2 className="mt-[22px] text-lg font-semibold">Orders and tasks</h2>
            <div className="mt-2.5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard label="Orders today" value={stats.ordersToday} sub={`${stats.orderedToday} ordered, paid or not`} />
                <StatCard label="Waiting on payment" value={stats.waitingAmount} sub={`${stats.waitingCount} Zelle and check orders`} tint="#FCDCC5" />
                <StatCard label="New applications" value={stats.pendingApps} sub={stats.oldestApp} tint="#F9D3DF" />
                <StatCard label="To pack" value={stats.toPack} sub="Paid orders not shipped yet" tint="#E3E8D0" />
            </div>

            <div className="mt-[18px] grid gap-[18px] xl:grid-cols-2">
                <Card>
                    <div className="flex items-baseline justify-between">
                        <h2 className="text-lg font-semibold">Account applications</h2>
                        <Link href="/admin/applications" className="text-[13px] font-semibold underline">See all</Link>
                    </div>
                    <div className="mt-3 flex flex-col">
                        {apps.length === 0 && <p className="border-t border-line py-4 text-sm text-mute">No applications waiting.</p>}
                        {apps.map((a) => (
                            <div key={a.id} className="flex animate-pop flex-wrap items-center gap-3 border-t border-line py-3">
                                <Initial letter={a.initial} color={tint(a.id)} />
                                <Link href={`/admin/applications?selected=${a.id}`} className="min-w-0 flex-1">
                                    <span className="block text-[15px] font-semibold hover:underline">{a.name}</span>
                                    <span className="block text-xs text-mute">{a.meta}</span>
                                </Link>
                                <span className="flex gap-1.5">
                                    <Link href={`/admin/applications?selected=${a.id}`} className="btn inline-flex h-9 items-center rounded-full border border-[#D9D8D3] bg-white px-3 text-[13px] font-semibold">
                                        Review
                                    </Link>
                                    <Btn size="sm" disabled={busy === `a${a.id}`} onClick={() => post(`a${a.id}`, dispatch(decideApplication({ id: a.id, decision: 'approve' })).unwrap())}>
                                        Approve
                                    </Btn>
                                </span>
                            </div>
                        ))}
                    </div>
                </Card>

                <Card>
                    <div className="flex items-baseline justify-between">
                        <h2 className="text-lg font-semibold">Payments to confirm</h2>
                        <Link href="/admin/payments" className="text-[13px] font-semibold underline">See all</Link>
                    </div>
                    <div className="mt-3 flex flex-col">
                        {payments.length === 0 && <p className="border-t border-line py-4 text-sm text-mute">Every Zelle and check payment is matched.</p>}
                        {payments.map((p) => (
                            <div key={p.id} className="flex animate-pop flex-wrap items-center gap-3 border-t border-line py-3">
                                <span className="w-[58px] shrink-0 rounded-full py-1 text-center text-xs font-semibold" style={{ background: p.color }}>
                                    {p.method}
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block text-[15px] font-semibold">
                                        {p.number} · {p.amount}
                                    </span>
                                    <span className="block text-xs text-mute">{p.who}</span>
                                </span>
                                <Btn size="sm" disabled={busy === p.number} onClick={() => post(p.number, dispatch(transitionOrder({ number: p.number, expected_status: 'awaiting_payment' })).unwrap())}>
                                    Mark as paid
                                </Btn>
                            </div>
                        ))}
                    </div>
                </Card>
            </div>

            <Card className="mt-[18px]">
                <div className="flex items-baseline justify-between">
                    <h2 className="text-lg font-semibold">Packing queue</h2>
                    <span className="text-[13px] text-mute">Paid orders, oldest first</span>
                </div>
                <div className="mt-2.5 overflow-x-auto">
                    <div className="min-w-[720px]">
                        <div className="grid grid-cols-[1fr_1.6fr_1.6fr_0.8fr_1.6fr] gap-3 border-b border-line py-2.5 text-xs font-semibold tracking-[1px] text-mute">
                            <span>ORDER</span>
                            <span>CUSTOMER</span>
                            <span>ITEMS</span>
                            <span>DELIVERY</span>
                            <span className="text-right">STEP</span>
                        </div>
                        {packing.length === 0 && <p className="py-4 text-sm text-mute">Nothing to pack right now.</p>}
                        {packing.map((k) => (
                            <div key={k.number} className="grid grid-cols-[1fr_1.6fr_1.6fr_0.8fr_1.6fr] items-center gap-3 border-b border-line py-2.5 text-sm hover:bg-[#FAF9F6]">
                                <Link href={`/admin/orders?selected=${k.number}`} className="font-semibold hover:underline">
                                    {k.number}
                                </Link>
                                <span>{k.who}</span>
                                <span className="flex items-center gap-2">
                                    {k.img && <LazyImage src={k.img} alt="" className="size-9 rounded-lg object-cover" />}
                                    <span className="text-mute">{k.items}</span>
                                </span>
                                <span>{k.ship}</span>
                                <span className="flex items-center justify-end gap-2">
                                    <span className="rounded-full px-2.5 py-1 text-xs font-semibold" style={{ background: k.color }}>
                                        {k.status}
                                    </span>
                                    {k.next &&
                                        (k.needsTracking ? (
                                            <Link href={`/admin/orders?selected=${k.number}`} className="btn inline-flex h-9 items-center rounded-full border-[1.5px] border-[#111] bg-white px-3.5 text-[13px] font-semibold">
                                                Add tracking
                                            </Link>
                                        ) : (
                                            <button type="button" disabled={busy === k.number} onClick={() => post(k.number, dispatch(transitionOrder({ number: k.number, expected_status: k.state })).unwrap())} className="btn h-9 rounded-full border-[1.5px] border-[#111] bg-white px-3.5 text-[13px] font-semibold">
                                                {k.next}
                                            </button>
                                        ))}
                                </span>
                            </div>
                        ))}
                    </div>
                </div>
            </Card>
        </>
    );
}
