import { Ban, Eye, Mail } from 'lucide-react';
import { useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { AdminTitle, BackLink, SearchBox, Tabs, TwoLines, WithReason } from '@/components/lw/admin';
import { Button, DataTable, Note, Status, TextArea, TextField } from '@/components/lw/kit';
import { OrderStatus } from '@/components/lw/order-status';
import {
    askCertificate,
    holdCustomer,
    reactivateCustomer,
    reviewCertificate,
    updateCustomer,
} from '@/features/admin/adminThunks';
import { useVisit } from '@/hooks/use-visit';
import { plural } from '@/lib/money';
import { telHref } from '@/lib/store-text';

type StatusKey = 'active' | 'expiring' | 'hold';
type Row = {
    id: number;
    name: string;
    where: string;
    orders: number;
    spent: string;
    last: string | null;
    statusKey: StatusKey;
    status: string;
    toReview: boolean;
};
type Certificate = {
    id: number;
    name: string;
    state: string | null;
    uploaded: string;
    expires: string | null;
    url: string;
};
type Detail = {
    id: number;
    name: string;
    type: string;
    where: string;
    since: string;
    statusKey: StatusKey;
    status: string;
    onHold: boolean;
    holdReason: string | null;
    orders: number;
    spent: string;
    /** How it pays most of the time. */
    pay: string | null;
    cert: string;
    certEnded: boolean;
    certUrl: string | null;
    recent: { number: string; date: string; status: string; statusLabel: string; total: string }[];
    /** Certificates the store sent after it was approved. */
    toReview: Certificate[];
    owner: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
    note: string | null;
    ein: string | null;
};
type Props = {
    filters: { id: string; name: string; count: number }[];
    status: string;
    q: string;
    rows: Row[];
    selected: Detail | null;
};

const TONE = { active: 'ok', expiring: 'wait', hold: 'bad' } as const;

/** Approved stores, and one of them when an address has ?selected=. */
export default function Customers(props: Props) {
    return props.selected ? (
        <OneCustomer key={props.selected.id} customer={props.selected} />
    ) : (
        <CustomerList {...props} />
    );
}

function CustomerList({ filters, status, q, rows }: Props) {
    const go = useVisit();

    return (
        <>
            <Head title="Customers" />
            <AdminTitle
                title="Customers"
                sub="Stores you approved. Open one to see its orders, or to stop it from ordering."
            />
            <Tabs
                label="Which customers"
                tabs={filters.filter((f) => f.id !== 'review' || f.count > 0 || status === 'review')}
                value={status}
                href={(id) => (id === 'all' ? '/admin/customers' : `/admin/customers?status=${id}`)}
            />
            <div className="row">
                <SearchBox
                    key={q}
                    label="Search customers"
                    placeholder="Store name, city or email"
                    value={q}
                    onSearch={(text) => go('/admin/customers', { q: text })}
                />
            </div>
            {q && (
                <p role="status">
                    <b>{rows.length}</b> found for “{q}”.{' '}
                    <Link href="/admin/customers" className="font-bold text-link underline">
                        Show all customers
                    </Link>
                </p>
            )}
            {rows.length ? (
                <DataTable
                    caption="Customers"
                    minWidth={840}
                    columns={[
                        { label: 'Store', width: 32 },
                        { label: 'Orders', width: 11, right: true },
                        { label: 'Spent', width: 15, right: true },
                        { label: 'Last order', width: 16 },
                        { label: 'State', width: 26 },
                    ]}
                    rows={rows.map((c) => ({
                        key: c.id,
                        cells: [
                            <TwoLines key="n" second={c.where}>
                                <Link href={`/admin/customers?selected=${c.id}`}>{c.name}</Link>
                            </TwoLines>,
                            <span key="o" className="tabular-nums">
                                {c.orders}
                            </span>,
                            <span key="s" className="tabular-nums">
                                {c.spent}
                            </span>,
                            c.last ?? 'No orders yet',
                            <span key="t" className="inline-flex flex-col items-start gap-1.5">
                                <Status tone={TONE[c.statusKey]}>{c.status}</Status>
                                {c.toReview && (
                                    <Status tone="info" icon={Eye}>
                                        New certificate to check
                                    </Status>
                                )}
                            </span>,
                        ],
                    }))}
                />
            ) : (
                <Note>
                    <b>No customers here</b>
                    <p>Choose “All” or search for another name.</p>
                </Note>
            )}
        </>
    );
}

function OneCustomer({ customer: c }: { customer: Detail }) {
    const dispatch = useAppDispatch();
    const [note, setNote] = useState(c.note ?? '');
    const [busy, setBusy] = useState(false);
    const run = (change: Promise<unknown>) => {
        setBusy(true);
        void change.finally(() => setBusy(false));
    };
    const ask = (
        <Button
            kind="secondary"
            icon={Mail}
            full="phone"
            disabled={busy}
            onClick={() => run(dispatch(askCertificate(c.id)))}
        >
            Ask for a new certificate
        </Button>
    );

    return (
        <>
            <Head title={c.name} />
            <div>
                <BackLink href="/admin/customers">Back to the customers</BackLink>
                <AdminTitle
                    title={c.name}
                    sub={`${c.where ? `${c.where}. ` : ''}${c.type}. Customer since ${c.since}.`}
                />
            </div>

            {c.onHold && (
                <Note tone="bad">
                    <b>This store can’t order</b>
                    <p>
                        {c.holdReason ? `The reason you gave: ${c.holdReason}. ` : ''}It sees the prices and its old
                        orders, but the checkout is closed.
                    </p>
                    <div className="row top mt-4 gap-3">
                        <Button full="phone" disabled={busy} onClick={() => run(dispatch(reactivateCustomer(c.id)))}>
                            Let it order again
                        </Button>
                        {c.certEnded && ask}
                    </div>
                </Note>
            )}
            {!c.onHold && c.certEnded && (
                <Note tone="wait">
                    <b>The resale certificate of this store has ended</b>
                    <p>It can still order. Without a valid certificate, sales tax may be added to its orders.</p>
                    <div className="mt-4">{ask}</div>
                </Note>
            )}
            {c.toReview.map((certificate) => (
                <CertificateReview key={certificate.id} certificate={certificate} busy={busy} run={run} />
            ))}

            <div className="master-detail">
                <div className="stack gap-6">
                    <section className="card">
                        <div className="row spread">
                            <h2>Orders</h2>
                            {c.orders > c.recent.length && (
                                <Link
                                    href={`/admin/orders?q=${encodeURIComponent(c.name)}`}
                                    className="inline-flex min-h-11 items-center font-bold text-link underline"
                                >
                                    See all {c.orders} orders
                                </Link>
                            )}
                        </div>
                        {c.recent.length ? (
                            <>
                                <p className="mt-1 text-mute">
                                    {plural(c.orders, 'order')}, {c.spent} in all.
                                    {c.pay &&
                                        ` Pays most of the time by ${c.pay === 'Zelle' ? 'Zelle' : c.pay.toLowerCase()}.`}
                                </p>
                                <div className="mt-4">
                                    <DataTable
                                        caption="Orders of this customer"
                                        minWidth={480}
                                        columns={[
                                            { label: 'Order', width: 26 },
                                            { label: 'Placed', width: 26 },
                                            { label: 'State', width: 28 },
                                            { label: 'Total', width: 20, right: true },
                                        ]}
                                        rows={c.recent.map((o) => ({
                                            key: o.number,
                                            cells: [
                                                <Link key="n" href={`/admin/orders?selected=${o.number}`}>
                                                    {o.number}
                                                </Link>,
                                                o.date,
                                                <OrderStatus key="s" status={o.status} label={o.statusLabel} />,
                                                <span key="t" className="tabular-nums">
                                                    {o.total}
                                                </span>,
                                            ],
                                        }))}
                                    />
                                </div>
                            </>
                        ) : (
                            <p className="mt-2">This store did not order yet.</p>
                        )}
                    </section>
                    <section className="card">
                        <div className="row spread">
                            <h2>Resale certificate</h2>
                            {c.certUrl && (
                                <a
                                    href={c.certUrl}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="btn secondary full-phone"
                                >
                                    <Eye size={22} aria-hidden />
                                    <span>Open the file</span>
                                </a>
                            )}
                        </div>
                        <p className="mt-2">{c.cert}.</p>
                        {c.ein && <p className="mt-2 text-mute">Tax number (EIN): {c.ein}</p>}
                    </section>
                </div>
                <aside className="stack gap-6">
                    <section className="card">
                        <h2>Contact</h2>
                        <p className="mt-2 break-words">
                            {c.owner && (
                                <>
                                    <b>{c.owner}</b>, owner
                                    <br />
                                </>
                            )}
                            {c.phone && (
                                <>
                                    <a href={telHref(c.phone)} className="text-link underline">
                                        {c.phone}
                                    </a>
                                    <br />
                                </>
                            )}
                            {c.email}
                            {c.address && (
                                <>
                                    <br />
                                    {c.address}
                                </>
                            )}
                        </p>
                        <form
                            className="mt-6"
                            onSubmit={(e) => {
                                e.preventDefault();
                                run(dispatch(updateCustomer({ id: c.id, private_note: note })));
                            }}
                        >
                            <TextArea
                                label="Your private note"
                                hint="Only your team sees it."
                                rows={3}
                                maxLength={2000}
                                value={note}
                                onChange={(e) => setNote(e.target.value)}
                            />
                            <Button
                                type="submit"
                                kind="secondary"
                                full
                                className="mt-4"
                                disabled={busy || note === (c.note ?? '')}
                            >
                                Save the note
                            </Button>
                        </form>
                    </section>
                    {!c.onHold && (
                        <section className="card stack gap-3">
                            <h2>Stop this store?</h2>
                            <p className="text-mute">
                                It can still sign in and see its old orders. You can undo it at any time.
                            </p>
                            <WithReason
                                kind="danger"
                                danger
                                full
                                icon={Ban}
                                busy={busy}
                                optional
                                label="Why?"
                                hint="Only your team sees it."
                                send="Stop orders"
                                onSend={(reason) => run(dispatch(holdCustomer({ id: c.id, reason })))}
                            >
                                Stop orders
                            </WithReason>
                        </section>
                    )}
                </aside>
            </div>
        </>
    );
}

/** A renewed certificate: accept it with the date on the paper, or tell the store what is wrong with it. */
function CertificateReview({
    certificate,
    busy,
    run,
}: {
    certificate: Certificate;
    busy: boolean;
    run: (change: Promise<unknown>) => void;
}) {
    const dispatch = useAppDispatch();
    const [expires, setExpires] = useState(certificate.expires ?? '');
    const decide = (decision: 'accept' | 'reject', body: Record<string, unknown>) =>
        run(dispatch(reviewCertificate({ id: certificate.id, decision, ...body })));

    return (
        <section className="card important">
            <div className="row spread top">
                <div>
                    <h2>New resale certificate to check</h2>
                    <p className="mt-2 break-all">
                        {certificate.name}, sent on {certificate.uploaded}
                        {certificate.state && `, from ${certificate.state}`}
                    </p>
                </div>
                <a href={certificate.url} target="_blank" rel="noreferrer" className="btn secondary full-phone">
                    <Eye size={22} aria-hidden />
                    <span>Open the file</span>
                </a>
            </div>
            <TextField
                box="mt-4 max-w-[320px]"
                type="date"
                label="Good until"
                hint="The date printed on the paper"
                value={expires}
                onChange={(e) => setExpires(e.target.value)}
            />
            <div className="row top mt-4 gap-3">
                <Button full="phone" disabled={busy} onClick={() => decide('accept', { expires_at: expires || null })}>
                    Accept it
                </Button>
                <WithReason
                    kind="secondary"
                    full="phone"
                    busy={busy}
                    label="What is wrong with it?"
                    hint="The store gets this by email."
                    placeholder="The certificate is not signed"
                    send="Ask for a new one"
                    onSend={(note) => decide('reject', { note })}
                >
                    It is not good
                </WithReason>
            </div>
        </section>
    );
}
