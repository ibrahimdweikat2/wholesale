import { Check, Eye, Mail } from 'lucide-react';
import { useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { AdminTitle, BackLink, HowTo, Tabs, TwoLines, WithReason } from '@/components/lw/admin';
import { Button, ButtonLink, CheckRow, DataTable, Note, Status, TextField } from '@/components/lw/kit';
import { decideApplication } from '@/features/admin/adminThunks';
import { telHref } from '@/lib/store-text';

type Detail = {
    id: number;
    name: string;
    type: string;
    /** "Wednesday, December 23 at 3:40 PM" */
    sent: string;
    late: boolean;
    state: 'pending' | 'info_requested' | 'approved' | 'declined';
    open: boolean;
    decided: string | null;
    companyId: number | null;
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
    list: {
        id: number;
        name: string;
        where: string;
        sent: string;
        late: boolean;
        ein: string | null;
        hasCert: boolean;
    }[];
    selected: Detail | null;
    /** Admin → Settings → Sales tax. Off by default: a store may have no certificate. */
    certificateRequired: boolean;
};

/** Stores that asked for an account, and one of them when an address has ?selected=. */
export default function NewStores(props: Props) {
    return props.selected ? (
        <OneStore key={props.selected.id} store={props.selected} certificateRequired={props.certificateRequired} />
    ) : (
        <StoreList {...props} />
    );
}

const EMPTY: Record<string, [string, string]> = {
    pending: ['No store is waiting', 'New stores show up here, and we email you about them.'],
    info: ['No open questions', 'Stores you asked something are listed here until they answer.'],
    approved: ['No approved stores yet', 'You find them under Customers too.'],
    declined: ['No refused stores', 'A store you refuse can correct its details and apply again.'],
};

function StoreList({ tab, tabs, list, certificateRequired }: Props) {
    const waiting = tab === 'pending' || tab === 'info';
    const [title, text] = EMPTY[tab] ?? EMPTY.pending;

    return (
        <>
            <Head title="New stores" />
            <AdminTitle
                title="New stores"
                sub="These stores want to buy from you. They see no prices until you approve them."
            />
            <Tabs
                label="Which stores"
                tabs={tabs}
                value={tab}
                href={(id) => (id === 'pending' ? '/admin/applications' : `/admin/applications?tab=${id}`)}
            />
            {list.length ? (
                <DataTable
                    caption={tabs.find((t) => t.id === tab)?.name ?? 'Stores'}
                    minWidth={820}
                    columns={[
                        { label: 'Store', width: 34 },
                        { label: 'Sent', width: 18 },
                        { label: 'Tax number (EIN)', width: 20 },
                        { label: 'Certificate', width: 14 },
                        { label: '', width: 14, right: true },
                    ]}
                    rows={list.map((a) => ({
                        key: a.id,
                        cells: [
                            <TwoLines key="n" second={a.where}>
                                {a.name}
                            </TwoLines>,
                            <span key="s">
                                {a.sent}
                                {a.late && (
                                    <span className="block">
                                        <Status tone="bad">Answer today</Status>
                                    </span>
                                )}
                            </span>,
                            <span key="e" className="tabular-nums">
                                {a.ein ?? 'Not given'}
                            </span>,
                            a.hasCert ? 'Sent' : 'Not sent',
                            <ButtonLink
                                key="b"
                                kind={waiting ? 'main' : 'secondary'}
                                href={`/admin/applications?selected=${a.id}`}
                                aria-label={`${waiting ? 'Check' : 'Open'} ${a.name}`}
                            >
                                {waiting ? 'Check' : 'Open'}
                            </ButtonLink>,
                        ],
                    }))}
                />
            ) : (
                <Note tone={tab === 'pending' ? 'ok' : 'info'}>
                    <b>{title}</b>
                    <p>{text}</p>
                </Note>
            )}
            <HowTo
                title="What should I look at before I approve?"
                steps={[
                    'Is it a real store? Look at its website or its address on a map.',
                    'Does the tax number belong to that name?',
                    certificateRequired
                        ? 'Is the resale certificate signed and still valid? Your settings ask for one.'
                        : 'A resale certificate is optional. With it, the store pays no sales tax.',
                ]}
            />
        </>
    );
}

function OneStore({ store, certificateRequired }: { store: Detail; certificateRequired: boolean }) {
    const dispatch = useAppDispatch();
    const [checks, setChecks] = useState<Record<string, boolean>>(store.checklist);
    const [expires, setExpires] = useState(store.certificate?.expires ?? '');
    const [busy, setBusy] = useState(false);
    const certificate = store.certificate;

    const decide = (decision: 'approve' | 'request-document' | 'decline', body: Record<string, unknown>) => {
        setBusy(true);
        void dispatch(decideApplication({ id: store.id, decision, ...body })).finally(() => setBusy(false));
    };
    const check = (key: string, label: string, hint?: string) => (
        <CheckRow
            checked={!!checks[key]}
            disabled={!store.open}
            hint={hint}
            onChange={(e) => setChecks({ ...checks, [key]: e.target.checked })}
        >
            {label}
        </CheckRow>
    );

    return (
        <>
            <Head title={store.name} />
            <div>
                <BackLink href="/admin/applications">Back to the new stores</BackLink>
                <AdminTitle
                    title={store.name}
                    sub={`Sent on ${store.sent}.${store.late ? ' Please answer today.' : ''}`}
                />
            </div>
            {store.state === 'approved' && (
                <Note tone="ok">
                    <b>This store is approved{store.decided && ` since ${store.decided}`}</b>
                    <p>
                        It sees the prices and can order.{' '}
                        {store.companyId && (
                            <Link
                                href={`/admin/customers?selected=${store.companyId}`}
                                className="font-bold text-link underline"
                            >
                                Open this customer
                            </Link>
                        )}
                    </p>
                </Note>
            )}
            {store.state === 'declined' && (
                <Note tone="bad">
                    <b>You refused this store{store.decided && ` on ${store.decided}`}</b>
                    {store.note && <p>We wrote to them: {store.note}</p>}
                    <p>They can correct their details and apply again.</p>
                </Note>
            )}
            {store.state === 'info_requested' && (
                <Note tone="wait">
                    <b>We wait for an answer of this store</b>
                    <p>{store.note ? `You asked: ${store.note}` : 'You asked for a resale certificate.'}</p>
                </Note>
            )}
            <div className="master-detail">
                <div className="stack gap-6">
                    <section className="card">
                        <h2>What the store told us</h2>
                        <dl className="facts-list mt-4">
                            <dt>Kind of store</dt>
                            <dd>{store.type}</dd>
                            <dt>Address</dt>
                            <dd>
                                {store.address ? (
                                    <>
                                        {store.address.line1}, {store.address.line2}
                                        <br />
                                        <a
                                            href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${store.address.line1}, ${store.address.line2}`)}`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex min-h-11 items-center text-link underline"
                                        >
                                            See it on a map
                                        </a>
                                    </>
                                ) : (
                                    'Not given'
                                )}
                            </dd>
                            <dt>Tax number (EIN)</dt>
                            <dd className="tabular-nums">{store.ein ?? 'Not given'}</dd>
                            <dt>Contact</dt>
                            <dd>
                                {store.contact.name}
                                {store.contact.phone && (
                                    <>
                                        ,{' '}
                                        <a
                                            href={telHref(store.contact.phone)}
                                            className="whitespace-nowrap text-link underline"
                                        >
                                            {store.contact.phone}
                                        </a>
                                    </>
                                )}
                            </dd>
                            <dt>Email</dt>
                            <dd className="break-all">{store.contact.email}</dd>
                            <dt>Website or social page</dt>
                            <dd className="break-all">{store.website ?? 'Not given'}</dd>
                        </dl>
                    </section>
                    <section className="card">
                        <div className="row spread">
                            <h2>Resale certificate</h2>
                            {certificate && (
                                <a
                                    href={certificate.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="btn secondary full-phone"
                                >
                                    <Eye size={22} aria-hidden />
                                    <span>Open the file</span>
                                </a>
                            )}
                        </div>
                        {certificate ? (
                            <>
                                <p className="mt-2 break-all">
                                    {certificate.name}
                                    {certificate.state && `, from ${certificate.state}`}
                                </p>
                                {store.open && (
                                    <TextField
                                        box="mt-4 max-w-[320px]"
                                        type="date"
                                        label="Good until"
                                        hint="The date printed on the paper"
                                        value={expires}
                                        onChange={(e) => setExpires(e.target.value)}
                                    />
                                )}
                            </>
                        ) : (
                            <p className="mt-2">
                                {certificateRequired
                                    ? 'The store did not send one. Your settings ask for it, so ask the store before you approve.'
                                    : 'The store did not send one. It is optional: the store can add it later under Business documents.'}
                            </p>
                        )}
                    </section>
                </div>
                {store.open && (
                    <aside className="card">
                        <h2>Did you check these?</h2>
                        <div className="mt-2">
                            {check('storefront_address', 'The store is real', 'Website, map or phone call')}
                            {check('ein_matches', 'The tax number matches the name')}
                            {(certificate || certificateRequired) &&
                                check('certificate_valid', 'The certificate is readable and still valid')}
                        </div>
                        <div className="stack mt-4 gap-3">
                            <Button
                                big
                                full
                                icon={Check}
                                disabled={busy}
                                onClick={() =>
                                    decide('approve', { checklist: checks, certificate_expires: expires || null })
                                }
                            >
                                Approve this store
                            </Button>
                            <WithReason
                                kind="secondary"
                                full
                                icon={Mail}
                                busy={busy}
                                label="What do you want to ask?"
                                hint="The store gets it by email, with a button to add a paper."
                                placeholder="Please send a photo of your business license"
                                send="Send the question"
                                onSend={(note) => decide('request-document', { note })}
                            >
                                Ask the store a question
                            </WithReason>
                            <WithReason
                                kind="danger"
                                danger
                                full
                                busy={busy}
                                label="Why do you refuse it?"
                                hint="The store gets this by email."
                                placeholder="We only sell to stores with a shop"
                                send="Refuse this store"
                                onSend={(note) => decide('decline', { note })}
                            >
                                Refuse
                            </WithReason>
                        </div>
                        <p className="mt-4 text-sm text-mute">
                            After you approve, the store gets an email and sees the prices right away.
                        </p>
                    </aside>
                )}
            </div>
        </>
    );
}
