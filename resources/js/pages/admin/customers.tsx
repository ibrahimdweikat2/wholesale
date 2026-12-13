import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Btn, Initial, PillGroup, tint } from '@/components/lw/ui';
import { AdminTitle, Card } from '@/layouts/admin-layout';
import { cn } from '@/lib/utils';

type Row = { id: number; initial: string; name: string; where: string; type: string; orders: number; spent: string; last: string; status: string; color: string };
type Detail = {
    id: number;
    initial: string;
    name: string;
    type: string;
    since: string;
    status: string;
    color: string;
    onHold: boolean;
    holdReason: string | null;
    orders: number;
    spent: string;
    pay: string;
    cert: string;
    certUrl: string | null;
    owner: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
    note: string | null;
    ein: string | null;
};

/** AdminCustomers artboard. */
export default function Customers({ filters, status, q, rows, selected }: { filters: { id: string; name: string; count: number }[]; status: string; q: string; rows: Row[]; selected: Detail | null }) {
    const [search, setSearch] = useState(q);
    const [note, setNote] = useState(selected?.note ?? '');
    const [reason, setReason] = useState('');
    useEffect(() => {
        setNote(selected?.note ?? '');
        setReason('');
    }, [selected?.id]);

    const params = (extra: Record<string, string | number>) => ({ ...(status !== 'all' ? { status } : {}), ...(q ? { q } : {}), ...extra });

    return (
        <>
            <Head title="Customers" />
            <AdminTitle
                title="Customers"
                action={
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.get('/admin/customers', { ...(status !== 'all' ? { status } : {}), q: search });
                        }}
                        className="flex h-11 w-full max-w-[320px] items-center gap-2.5 rounded-full bg-white px-4 text-sm text-mute"
                    >
                        <Search className="size-[18px]" aria-hidden />
                        <input aria-label="Search customers" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Store name, city or state" className="w-full bg-transparent text-ink outline-none" />
                    </form>
                }
            />
            <div className="mt-[18px]">
                <PillGroup size="sm" options={filters} value={status} onChange={(s) => router.get('/admin/customers', s === 'all' ? {} : { status: s })} />
            </div>
            <div className="mt-4 flex flex-col items-start gap-[18px] xl:flex-row">
                <Card className="w-full min-w-0 flex-1 overflow-x-auto p-0 md:p-0">
                    <div className="min-w-[700px] py-2">
                        <div className="grid grid-cols-[1.8fr_1.1fr_.7fr_.9fr_.8fr_1.3fr] gap-3 px-5 py-3 text-xs font-semibold tracking-[1px] text-mute">
                            <span>STORE</span>
                            <span>TYPE</span>
                            <span className="text-right">ORDERS</span>
                            <span className="text-right">SPENT</span>
                            <span>LAST ORDER</span>
                            <span>STATUS</span>
                        </div>
                        {rows.length === 0 && <div className="border-t border-line px-5 py-7 text-[15px] text-mute">No customers match.</div>}
                        {rows.map((c) => (
                            <button
                                key={c.id}
                                type="button"
                                aria-pressed={selected?.id === c.id}
                                onClick={() => router.get('/admin/customers', params({ selected: c.id }), { preserveState: true, preserveScroll: true, only: ['selected'] })}
                                className={cn('grid w-full grid-cols-[1.8fr_1.1fr_.7fr_.9fr_.8fr_1.3fr] items-center gap-3 border-t border-line px-5 py-3 text-left text-sm hover:bg-[#FAF9F6]', selected?.id === c.id && 'bg-surface')}
                            >
                                <span className="flex items-center gap-2.5">
                                    <Initial letter={c.initial} color={tint(c.id)} size={34} />
                                    <span>
                                        <b className="font-semibold">{c.name}</b>
                                        <span className="block text-xs text-mute">{c.where}</span>
                                    </span>
                                </span>
                                <span>{c.type}</span>
                                <span className="text-right">{c.orders}</span>
                                <span className="text-right font-semibold">{c.spent}</span>
                                <span className="text-mute">{c.last}</span>
                                <span>
                                    <span className="inline-block rounded-full px-3 py-1 text-xs font-semibold" style={{ background: c.color }}>
                                        {c.status}
                                    </span>
                                </span>
                            </button>
                        ))}
                    </div>
                </Card>

                {selected && (
                    <Card className="flex w-full animate-pop flex-col gap-3.5 xl:w-[380px]">
                        <div className="flex items-center gap-3">
                            <Initial letter={selected.initial} color={tint(selected.id)} size={52} />
                            <div>
                                <h2 className="text-[22px] font-semibold">{selected.name}</h2>
                                <div className="text-[13px] text-mute">
                                    {selected.type} · customer since {selected.since}
                                </div>
                            </div>
                        </div>
                        <span className="self-start rounded-full px-3 py-1.5 text-xs font-semibold" style={{ background: selected.color }}>
                            {selected.status}
                            {selected.holdReason && ` · ${selected.holdReason}`}
                        </span>
                        <div className="grid grid-cols-2 gap-2.5">
                            {[
                                ['Orders', selected.orders],
                                ['Spent', selected.spent],
                                ['Usually pays by', selected.pay],
                                ['Resale certificate', selected.cert],
                            ].map(([k, v]) => (
                                <div key={k} className="rounded-[14px] bg-surface px-3.5 py-3">
                                    <div className="text-xs text-mute">{k}</div>
                                    <div className="text-base font-semibold">{v}</div>
                                </div>
                            ))}
                        </div>
                        <div className="text-sm leading-relaxed">
                            <b className="font-semibold">{selected.owner}</b> · Owner
                            <br />
                            {selected.email}
                            <br />
                            {selected.phone}
                            <br />
                            {selected.address}
                            {selected.ein && <><br />EIN {selected.ein}</>}
                        </div>
                        {selected.certUrl && (
                            <a href={selected.certUrl} target="_blank" rel="noreferrer" className="text-sm font-semibold underline">
                                Open the resale certificate
                            </a>
                        )}
                        <label className="label">
                            Private note
                            <textarea className="field" placeholder="Only admins see this" value={note} onChange={(e) => setNote(e.target.value)} />
                        </label>
                        {note !== (selected.note ?? '') && (
                            <Btn size="sm" variant="soft" onClick={() => router.patch(`/admin/customers/${selected.id}`, { private_note: note }, { preserveScroll: true })}>
                                Save note
                            </Btn>
                        )}
                        {!selected.onHold && (
                            <label className="label">
                                <span>Reason for a hold <span className="hint">(optional)</span></span>
                                <input className="field" value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Certificate expired" />
                            </label>
                        )}
                        <div className="flex flex-wrap gap-2">
                            <Btn
                                variant="outline"
                                className="flex-1"
                                onClick={() =>
                                    router.post(`/admin/customers/${selected.id}/${selected.onHold ? 'reactivate' : 'hold'}`, selected.onHold ? {} : { reason }, { preserveScroll: true })
                                }
                            >
                                {selected.onHold ? 'Reactivate account' : 'Put on hold'}
                            </Btn>
                            <Link href={`/admin/orders?q=${encodeURIComponent(selected.name)}`} className="btn inline-flex h-11 flex-1 items-center justify-center rounded-full bg-[#111] text-sm font-semibold text-white">
                                See orders
                            </Link>
                        </div>
                    </Card>
                )}
            </div>
        </>
    );
}
