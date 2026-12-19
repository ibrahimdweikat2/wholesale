import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { decideApplication } from '@/features/admin/adminThunks';
import { useVisit } from '@/hooks/use-visit';
import { FileText } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Btn, Initial, PillGroup, tint } from '@/components/lw/ui';
import { AdminTitle, Card } from '@/layouts/admin-layout';
import { cn } from '@/lib/utils';

type Detail = {
    id: number;
    initial: string;
    name: string;
    type: string;
    sent: string;
    state: string;
    stateColor: string;
    open: boolean;
    contact: { name: string | null; email: string | null; phone: string | null };
    ein: string | null;
    address: { line1: string; line2: string } | null;
    website: string | null;
    certificate: { name: string; status: string; expires: string | null; url: string; state: string | null } | null;
    checklist: Record<string, boolean>;
    note: string | null;
};

type Props = {
    tab: string;
    tabs: { id: string; name: string; count: number }[];
    list: { id: number; initial: string; name: string; type: string; sent: string; hasCert: boolean }[];
    selected: Detail | null;
    /** Admin → Settings → Tax. Off by default: a store may have no certificate. */
    certificateRequired: boolean;
};

const CHECKS: [string, string][] = [
    ['ein_matches', 'EIN looks up to the same business name'],
    ['certificate_valid', 'Resale certificate is signed and not expired'],
    ['storefront_address', 'Address is a store or salon, not a home'],
];

/** AdminApplications artboard. */
export default function Applications({ tab, tabs, list, selected, certificateRequired }: Props) {
    const [checks, setChecks] = useState<Record<string, boolean>>(selected?.checklist ?? {});
    const [expires, setExpires] = useState(selected?.certificate?.expires ?? '');
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const dispatch = useAppDispatch();
    const go = useVisit();

    useEffect(() => {
        setChecks(selected?.checklist ?? {});
        setExpires(selected?.certificate?.expires ?? '');
        setNote('');
    }, [selected?.id]);

    const act = (decision: 'approve' | 'request-document' | 'decline', data: Record<string, unknown>) => {
        if (!selected) return;
        setBusy(true);
        void dispatch(decideApplication({ id: selected.id, decision, ...data })).finally(() => setBusy(false));
    };

    return (
        <>
            <Head title="Account applications" />
            <AdminTitle title="Account applications" sub="Approve stores that sell to the public: check the EIN and that the address is a real shop or salon." />
            <div className="mt-[18px]">
                <PillGroup size="sm" options={tabs} value={tab} onChange={(t) => go('/admin/applications', { tab: t })} />
            </div>

            <div className="mt-4 flex flex-col items-start gap-[18px] lg:flex-row">
                <Card className="w-full p-2 md:p-2 lg:w-[360px]">
                    {list.length === 0 && <div className="px-3 py-6 text-[15px] text-mute">Nothing here yet.</div>}
                    {list.map((a) => (
                        <button
                            key={a.id}
                            type="button"
                            aria-pressed={selected?.id === a.id}
                            onClick={() => go('/admin/applications', { tab, selected: a.id }, { preserveState: true })}
                            className={cn('flex w-full items-center gap-3 rounded-2xl p-3 text-left hover:bg-[#FAF9F6]', selected?.id === a.id && 'bg-surface')}
                        >
                            <Initial letter={a.initial} color={tint(a.id)} size={44} />
                            <span className="min-w-0 flex-1">
                                <span className="block text-[15px] font-semibold">{a.name}</span>
                                <span className="block text-xs text-mute">
                                    {a.type} · sent {a.sent}
                                </span>
                            </span>
                            {(a.hasCert || certificateRequired) && (
                                <span className="rounded-full px-2.5 py-1 text-[11px] font-semibold" style={{ background: a.hasCert ? '#CDEFE3' : '#FCDCC5' }}>
                                    {a.hasCert ? 'Certificate' : 'No certificate'}
                                </span>
                            )}
                        </button>
                    ))}
                </Card>

                {selected && (
                    <Card className="flex w-full min-w-0 flex-1 animate-pop flex-col gap-[18px]">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div className="flex items-center gap-3.5">
                                <Initial letter={selected.initial} color={tint(selected.id)} size={56} />
                                <div>
                                    <h2 className="text-2xl font-semibold">{selected.name}</h2>
                                    <div className="text-sm text-mute">
                                        {selected.type} · sent {selected.sent}
                                    </div>
                                </div>
                            </div>
                            <span className="rounded-full px-3 py-1.5 text-xs font-semibold" style={{ background: selected.stateColor }}>
                                {selected.state}
                            </span>
                        </div>

                        <div className="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-3">
                            <Fact k="Contact" v={selected.contact.name} s={[selected.contact.email, selected.contact.phone].filter(Boolean).join(' · ')} />
                            <Fact k="EIN" v={selected.ein} s="Check the name on the IRS letter" />
                            <Fact k="Store address" v={selected.address?.line1} s={selected.address?.line2} />
                            <Fact k="Website or social" v={selected.website ?? '—'} s="Should show a retail shop" />
                        </div>

                        <div className="flex items-center gap-3.5 rounded-2xl border-[1.5px] border-dashed p-4" style={{ borderColor: selected.certificate || !certificateRequired ? '#D9D8D3' : '#F2A97C' }}>
                            <FileText className="size-[34px] shrink-0" aria-hidden />
                            <div className="flex-1">
                                <div className="text-[15px] font-semibold">{selected.certificate?.name ?? 'No resale certificate'}</div>
                                <div className="text-[13px] text-mute">
                                    {selected.certificate
                                        ? `${selected.certificate.status}${selected.certificate.state ? ` · ${selected.certificate.state}` : ''}`
                                        : certificateRequired
                                          ? 'Ask the store to upload one before approving'
                                          : 'Optional. The store can add one later under Business documents'}
                                </div>
                            </div>
                            {selected.certificate && (
                                <a href={selected.certificate.url} target="_blank" rel="noreferrer" className="text-sm font-semibold underline">
                                    Open file
                                </a>
                            )}
                        </div>

                        <fieldset className="flex flex-col gap-1">
                            <legend className="mb-1.5 text-[15px] font-semibold">Review checklist</legend>
                            {CHECKS.filter(([k]) => k !== 'certificate_valid' || selected.certificate || certificateRequired).map(([k, label]) => (
                                <label key={k} className="flex min-h-9 items-center gap-2.5 text-sm">
                                    <input type="checkbox" className="size-[18px]" checked={!!checks[k]} disabled={!selected.open} onChange={(e) => setChecks({ ...checks, [k]: e.target.checked })} />
                                    {label}
                                </label>
                            ))}
                        </fieldset>

                        {selected.open ? (
                            <>
                                <div className={cn('grid gap-3', selected.certificate && 'sm:grid-cols-2')}>
                                    {selected.certificate && (
                                        <label className="label">
                                            Certificate expires on
                                            <input className="field" type="date" value={expires} onChange={(e) => setExpires(e.target.value)} />
                                        </label>
                                    )}
                                    <label className="label">
                                        <span>Message to the store <span className="hint">(for "ask" or "decline")</span></span>
                                        <input className="field" value={note} onChange={(e) => setNote(e.target.value)} placeholder="Please upload a signed certificate" />
                                    </label>
                                </div>
                                <div className="flex flex-wrap gap-2.5">
                                    <Btn size="lg" disabled={busy} onClick={() => act('approve', { checklist: checks, certificate_expires: expires || null })}>
                                        Approve account
                                    </Btn>
                                    <Btn size="lg" variant="outline" disabled={busy} onClick={() => act('request-document', { note })}>
                                        Ask for a document
                                    </Btn>
                                    <button
                                        type="button"
                                        disabled={busy || !note}
                                        title={note ? undefined : 'Write the reason in "Message to the store" first'}
                                        onClick={() => act('decline', { note })}
                                        className="h-[50px] px-4 text-[15px] font-semibold text-danger underline"
                                    >
                                        Decline
                                    </button>
                                </div>
                            </>
                        ) : (
                            <div className="rounded-2xl px-4 py-3.5 text-sm leading-normal" style={{ background: selected.stateColor }}>
                                {selected.state === 'Approved' && 'Approved. A welcome email went to the contact, and wholesale prices are visible to this store.'}
                                {selected.state === 'Declined' && `Declined. ${selected.note ?? ''}`}
                            </div>
                        )}
                        {selected.state === 'Asked for a document' && selected.note && <p className="text-sm text-mute">Asked: {selected.note}</p>}
                    </Card>
                )}
            </div>
        </>
    );
}

function Fact({ k, v, s }: { k: string; v?: string | null; s?: string | null }) {
    return (
        <div className="rounded-2xl bg-surface px-4 py-3.5">
            <div className="text-xs text-mute">{k}</div>
            <div className="mt-1 text-[15px] font-semibold break-words">{v ?? '—'}</div>
            {s && <div className="text-[13px] break-words">{s}</div>}
        </div>
    );
}
