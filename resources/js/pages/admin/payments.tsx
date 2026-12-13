import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Btn, PillGroup, StatCard } from '@/components/lw/ui';
import { AdminTitle, Card } from '@/layouts/admin-layout';

type Open = { id: number; number: string; amount: string; method: string; color: string; who: string; when: string; isCheck: boolean; stage: string; reference: string | null; label: string; needsRef: boolean };
type Props = {
    tab: string;
    stats: { toAmount: string; toCount: number; zelle: number; checks: number; cardWeek: string; cardWeekCount: number };
    tabs: { id: string; name: string; count: number }[];
    open: Open[];
    confirmed: { id: number; number: string; amount: string; method: string; color: string; who: string; when: string; reference: string | null }[];
    card: { id: number; number: string; who: string; amount: string; card: string; status: string; color: string }[];
};

/** AdminPayments artboard. */
export default function Payments({ tab, stats, tabs, open, confirmed, card }: Props) {
    return (
        <>
            <Head title="Payments" />
            <AdminTitle title="Payments" sub="Card payments confirm themselves through Stripe. Zelle and checks wait here until you match them to an order." />
            <div className="mt-5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard label="To confirm" value={stats.toAmount} sub={`${stats.toCount} payments`} tint="#FCDCC5" />
                <StatCard label="Zelle waiting" value={stats.zelle} sub="Match the memo to the order" tint="#D3E6F7" />
                <StatCard label="Checks in progress" value={stats.checks} sub="Mailed, received or clearing" tint="#F6EBB5" />
                <StatCard label="Card this week" value={stats.cardWeek} sub={`${stats.cardWeekCount} payments · Stripe`} muted />
            </div>
            <div className="mt-[22px]">
                <PillGroup size="sm" options={tabs} value={tab} onChange={(t) => router.get('/admin/payments', { tab: t }, { preserveScroll: true })} />
            </div>

            {tab === 'confirm' && (
                <div className="mt-4 flex flex-col gap-3">
                    {open.length === 0 && <Card className="text-center text-base">Every Zelle and check payment is matched. Paid orders moved to the packing queue.</Card>}
                    {open.map((p) => (
                        <OpenRow key={p.id} p={p} />
                    ))}
                </div>
            )}

            {tab === 'done' && (
                <Card className="mt-4 overflow-x-auto py-2 md:py-2">
                    <div className="min-w-[620px]">
                        {confirmed.length === 0 && <p className="py-4 text-sm text-mute">No confirmed offline payments yet.</p>}
                        {confirmed.map((p) => (
                            <div key={p.id} className="grid grid-cols-[80px_1.1fr_1fr_1.4fr_1.4fr] items-center gap-3 border-b border-line py-3.5 text-sm last:border-0">
                                <span className="rounded-full py-1 text-center text-xs font-semibold" style={{ background: p.color }}>
                                    {p.method}
                                </span>
                                <span className="font-semibold">{p.number}</span>
                                <span>{p.amount}</span>
                                <span className="text-mute">
                                    {p.who}
                                    {p.reference && ` · ref ${p.reference}`}
                                </span>
                                <span>
                                    <span className="rounded-full bg-mint px-3 py-1 text-xs font-semibold">{p.when}</span>
                                </span>
                            </div>
                        ))}
                    </div>
                </Card>
            )}

            {tab === 'card' && (
                <Card className="mt-4 overflow-x-auto py-2 md:py-2">
                    <div className="min-w-[620px]">
                        {card.length === 0 && <p className="py-4 text-sm text-mute">No card payments yet.</p>}
                        {card.map((p) => (
                            <div key={p.id} className="grid grid-cols-[1fr_1.4fr_1fr_1.2fr_1fr] items-center gap-3 border-b border-line py-3.5 text-sm last:border-0">
                                <span className="font-semibold">{p.number}</span>
                                <span className="text-mute">{p.who}</span>
                                <span className="font-semibold">{p.amount}</span>
                                <span>{p.card}</span>
                                <span>
                                    <span className="rounded-full px-3 py-1 text-xs font-semibold" style={{ background: p.color }}>
                                        {p.status}
                                    </span>
                                </span>
                            </div>
                        ))}
                        <div className="py-3.5 text-[13px] text-mute">Refunds and disputes are handled in the Stripe dashboard.</div>
                    </div>
                </Card>
            )}
        </>
    );
}

function OpenRow({ p }: { p: Open }) {
    const [ref, setRef] = useState(p.reference ?? '');
    const [busy, setBusy] = useState(false);

    return (
        <Card className="flex animate-pop flex-wrap items-center gap-4 py-[18px] md:py-[18px]">
            <span className="w-16 rounded-full py-1.5 text-center text-[13px] font-semibold" style={{ background: p.color }}>
                {p.method}
            </span>
            <div className="min-w-0 flex-[1_1_220px]">
                <div className="text-base font-semibold">
                    {p.number} · {p.amount}
                </div>
                <div className="text-[13px] text-mute">
                    {p.who} · {p.when}
                </div>
            </div>
            <div className="flex-[0_1_160px] text-[13px]">
                <div className="text-mute">Look for memo</div>
                <div className="font-semibold">{p.number}</div>
            </div>
            {p.needsRef ? (
                <label className="label flex-[0_1_220px]">
                    {p.isCheck ? 'Check number' : 'Zelle confirmation'}
                    <input className="field" value={ref} onChange={(e) => setRef(e.target.value)} placeholder={p.isCheck ? 'e.g. 1042' : 'From your bank app'} />
                </label>
            ) : (
                <div className="flex-[0_1_220px] text-[13px]">
                    <div className="text-mute">Check number</div>
                    <div className="font-semibold">{p.reference}</div>
                </div>
            )}
            <div className="flex items-center gap-2">
                {p.isCheck && <span className="rounded-full bg-surface px-3 py-1.5 text-xs font-semibold">{p.stage}</span>}
                <Btn
                    disabled={busy || (p.needsRef && !ref)}
                    onClick={() => {
                        setBusy(true);
                        router.post(`/admin/payments/${p.id}/advance`, { reference: ref }, { preserveScroll: true, onFinish: () => setBusy(false) });
                    }}
                >
                    {p.label}
                </Btn>
            </div>
        </Card>
    );
}
