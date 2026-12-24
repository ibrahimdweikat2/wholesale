import { Camera, Check, Mail } from 'lucide-react';
import { useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { AdminTitle, HowTo, Tabs } from '@/components/lw/admin';
import { Confirm } from '@/components/lw/confirm';
import { Button, DataTable, Note, Status, TextField } from '@/components/lw/kit';
import type { Tone } from '@/components/lw/kit';
import { advancePayment, remindPayment } from '@/features/admin/adminThunks';
import { plural } from '@/lib/money';
import { apiUrl } from '@/lib/http';

type Open = {
    id: number;
    number: string;
    amount: string;
    who: string;
    placed: string;
    heldUntil: string | null;
    late: boolean;
    lastDay: boolean;
    isCheck: boolean;
    photo: string | null;
    /** "waiting", or "received": the check is deposited and has to clear. */
    status: string;
    sentOn: string | null;
    depositedOn: string | null;
    reference: string | null;
    needsRef: boolean;
};
type Props = {
    tab: string;
    stats: {
        toAmount: string;
        toCount: number;
        zelle: number;
        checks: number;
        cardWeek: string;
        cardWeekCount: number;
    };
    tabs: { id: string; name: string; count: number }[];
    open: Open[];
    confirmed: {
        id: number;
        number: string;
        amount: string;
        method: string;
        who: string;
        when: string;
        reference: string | null;
        photo: string | null;
    }[];
    card: {
        id: number;
        number: string;
        who: string;
        amount: string;
        card: string;
        when: string;
        state: string;
        status: string;
        refunded: string | null;
    }[];
};

const orderLink = (number: string) => <Link href={`/admin/orders?selected=${number}`}>{number}</Link>;

export default function Payments({ tab, stats, tabs, open, confirmed, card }: Props) {
    const zelle = open.filter((p) => !p.isCheck);
    const checks = open.filter((p) => p.isCheck);

    return (
        <>
            <Head title="Payments" />
            <AdminTitle
                title="Payments to check"
                sub="Card payments confirm themselves. Zelle and checks need your eyes."
            />
            <Tabs
                label="Which payments"
                tabs={tabs}
                value={tab}
                href={(id) => (id === 'confirm' ? '/admin/payments' : `/admin/payments?tab=${id}`)}
            />

            {tab === 'confirm' && open.length === 0 && (
                <Note tone="ok">
                    <b>Every payment is checked</b>
                    <p>Orders paid with Zelle or a check show up here.</p>
                </Note>
            )}
            {tab === 'confirm' && zelle.length > 0 && (
                <>
                    <HowTo
                        title="How do I check a Zelle payment?"
                        steps={[
                            'Open the bank account and look at the Zelle payments you received.',
                            'Find one with the same amount and the order number in the memo.',
                            <>
                                Press <b>The money arrived</b>. The order moves to packing and the store gets an email.
                            </>,
                        ]}
                    />
                    <section aria-label="Zelle payments">
                        <h2>{plural(zelle.length, 'Zelle payment')}</h2>
                        <ul className="flow-2 mt-4">
                            {zelle.map((p) => (
                                <Zelle key={p.id} p={p} />
                            ))}
                        </ul>
                    </section>
                </>
            )}
            {tab === 'confirm' && checks.length > 0 && (
                <section aria-label="Checks">
                    <h2>{checks.length === 1 ? 'One check to look at' : `${checks.length} checks to look at`}</h2>
                    <ul className="flow-2 mt-4">
                        {checks.map((p) => (
                            <CheckCard key={p.id} p={p} />
                        ))}
                    </ul>
                </section>
            )}

            {tab === 'done' &&
                (confirmed.length ? (
                    <DataTable
                        caption="Payments you confirmed"
                        minWidth={820}
                        columns={[
                            { label: 'Order', width: 15 },
                            { label: 'Store', width: 27 },
                            { label: 'Paid with', width: 24 },
                            { label: 'Date', width: 18 },
                            { label: 'Amount', width: 16, right: true },
                        ]}
                        rows={confirmed.map((p) => ({
                            key: p.id,
                            cells: [
                                orderLink(p.number),
                                p.who,
                                <span key="m">
                                    {p.method}
                                    {p.reference && (
                                        <span className="block text-sm text-mute">Number {p.reference}</span>
                                    )}
                                    {p.photo && (
                                        <a
                                            href={apiUrl(p.photo)}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex min-h-11 items-center text-link underline"
                                        >
                                            See the photo<span className="sr-only"> of the check for {p.number}</span>
                                        </a>
                                    )}
                                </span>,
                                p.when,
                                <b key="a" className="tabular-nums">
                                    {p.amount}
                                </b>,
                            ],
                        }))}
                    />
                ) : (
                    <Note>
                        <b>Nothing here yet</b>
                        <p>Zelle payments and checks that you confirm are listed here.</p>
                    </Note>
                ))}

            {tab === 'card' && (
                <>
                    <p>
                        <b className="tabular-nums">{stats.cardWeek}</b> came in by card in the last 7 days, from{' '}
                        {plural(stats.cardWeekCount, 'payment')}.
                    </p>
                    {card.length ? (
                        <DataTable
                            caption="Card payments"
                            minWidth={820}
                            columns={[
                                { label: 'Order', width: 15 },
                                { label: 'Store', width: 27 },
                                { label: 'Card', width: 20 },
                                { label: 'Date', width: 10 },
                                { label: 'State', width: 14 },
                                { label: 'Amount', width: 14, right: true },
                            ]}
                            rows={card.map((p) => ({
                                key: p.id,
                                cells: [
                                    orderLink(p.number),
                                    p.who,
                                    p.card,
                                    p.when,
                                    <CardState key="s" state={p.state} label={p.status} />,
                                    <span key="a" className="tabular-nums">
                                        <b>{p.amount}</b>
                                        {p.refunded && (
                                            <span className="block text-sm text-mute">{p.refunded} given back</span>
                                        )}
                                    </span>,
                                ],
                            }))}
                        />
                    ) : (
                        <Note>
                            <b>No card payments yet</b>
                            <p>They show up here by themselves.</p>
                        </Note>
                    )}
                    <HowTo
                        title="How do I give money back to a card?"
                        steps={[
                            'Open your Stripe account and look for the payment.',
                            'Give back the whole amount or part of it. The card gets it in 5 to 10 days.',
                            'Cancel the order here if it was not sent yet, so the products go back on sale.',
                        ]}
                    />
                </>
            )}
        </>
    );
}

const CARD_TONE: Record<string, Tone> = { paid: 'ok', failed: 'bad', refunded: 'off' };

const CardState = ({ state, label }: { state: string; label: string }) => (
    <Status tone={CARD_TONE[state] ?? 'wait'}>{label}</Status>
);

/** When it was placed, how long the products are held, and what the store told us. */
function Facts({ p }: { p: Open }) {
    return (
        <>
            <p className="mt-2">
                Placed on {p.placed}.{' '}
                {p.late
                    ? 'It was not paid in time, so the products are back on sale.'
                    : p.heldUntil && `We hold the products until ${p.lastDay ? 'today' : p.heldUntil}.`}
            </p>
            {(p.sentOn || p.lastDay || p.late) && (
                <div className="row mt-2 gap-2">
                    {p.sentOn && <Status tone="ok">Store says it is sent, {p.sentOn}</Status>}
                    {p.lastDay && <Status tone="bad">Last day</Status>}
                    {p.late && <Status tone="bad">Not paid in time</Status>}
                </div>
            )}
        </>
    );
}

function useWork() {
    const [busy, setBusy] = useState(false);

    return {
        busy,
        run: (change: Promise<unknown>) => {
            setBusy(true);
            void change.finally(() => setBusy(false));
        },
    };
}

function Zelle({ p }: { p: Open }) {
    const dispatch = useAppDispatch();
    const { busy, run } = useWork();
    const [number, setNumber] = useState('');

    return (
        <li className="card flex flex-col justify-between gap-4">
            <div className="row spread top">
                <div className="min-w-0 flex-[1_1_260px]">
                    <h3 className="text-[1.3125rem]">
                        {orderLink(p.number)} · {p.who}
                    </h3>
                    <Facts p={p} />
                </div>
                <div>
                    <p className="text-sm text-mute">Look for this amount</p>
                    <b className="block text-[1.875rem] leading-[1.15] tabular-nums">{p.amount}</b>
                    <p className="text-sm text-mute">Memo: {p.number}</p>
                </div>
            </div>
            <div className="stack gap-4">
                <TextField
                    label="Number of the payment in the bank"
                    optional
                    value={number}
                    maxLength={80}
                    autoComplete="off"
                    onChange={(e) => setNumber(e.target.value)}
                />
                <div className="row top gap-3">
                    <Confirm
                        icon={Check}
                        full="phone"
                        disabled={busy}
                        aria-label={`The money for ${p.number} arrived`}
                        question={`Did you see ${p.amount} in the bank? The order moves to packing.`}
                        yes="Yes, it arrived"
                        no="Not yet"
                        onYes={() =>
                            run(
                                dispatch(
                                    advancePayment({ id: p.id, expected_status: p.status, reference: number.trim() }),
                                ),
                            )
                        }
                    >
                        The money arrived
                    </Confirm>
                    <Button
                        kind="secondary"
                        icon={Mail}
                        full="phone"
                        disabled={busy}
                        aria-label={`The money for ${p.number} is not there yet, remind the store`}
                        onClick={() => run(dispatch(remindPayment({ id: p.id, about: 'money' })))}
                    >
                        Not there yet, remind the store
                    </Button>
                </div>
            </div>
        </li>
    );
}

function CheckCard({ p }: { p: Open }) {
    const dispatch = useAppDispatch();
    const { busy, run } = useWork();
    const [number, setNumber] = useState(p.reference ?? '');
    const [missing, setMissing] = useState(false);
    const deposited = p.status === 'received';
    const next = () => run(dispatch(advancePayment({ id: p.id, expected_status: p.status, reference: number.trim() })));

    return (
        <li className="card">
            <div className="row top gap-6">
                {p.photo ? (
                    <a href={apiUrl(p.photo)} target="_blank" rel="noreferrer" className="block w-[260px] max-w-full">
                        <img
                            src={apiUrl(p.photo)}
                            alt={`Check for ${p.number}`}
                            className="aspect-[2.2/1] w-full rounded-[10px] border border-control bg-surface object-contain"
                        />
                        <span className="mt-1 inline-flex min-h-11 items-center text-link underline">
                            See it bigger
                        </span>
                    </a>
                ) : (
                    <div className="own-picture aspect-[2.2/1]! min-h-0! w-[260px] max-w-full p-3!">
                        <Camera size={34} aria-hidden />
                        <b>No photo yet</b>
                        <span>The store has to add it</span>
                    </div>
                )}
                <div className="min-w-0 flex-[1_1_260px]">
                    <div className="row spread top gap-2">
                        <h3 className="text-[1.3125rem]">
                            {orderLink(p.number)} · {p.who}
                        </h3>
                        <b className="text-[1.3125rem] tabular-nums">{p.amount}</b>
                    </div>
                    {deposited ? (
                        <p className="mt-2">
                            You deposited check number {p.reference}
                            {p.depositedOn && ` on ${p.depositedOn}`}. It takes 3 to 5 business days to clear.
                        </p>
                    ) : (
                        <>
                            <Facts p={p} />
                            {p.photo && (
                                <p className="mt-2">
                                    Deposit the photo in the bank app, then write the number of the check here.
                                </p>
                            )}
                        </>
                    )}
                    {!deposited && p.photo && (
                        <TextField
                            box="mt-4"
                            label="Check number"
                            hint="At the top right of the check"
                            value={number}
                            maxLength={80}
                            inputMode="numeric"
                            autoComplete="off"
                            error={missing && !number.trim() ? 'Write the check number first.' : undefined}
                            onChange={(e) => setNumber(e.target.value)}
                        />
                    )}
                    <div className="row top mt-4 gap-3">
                        {deposited ? (
                            <Confirm
                                icon={Check}
                                full="phone"
                                disabled={busy}
                                question={`Is ${p.amount} in the bank for good? The order moves to packing.`}
                                yes="Yes, it cleared"
                                no="Not yet"
                                onYes={next}
                            >
                                The check cleared
                            </Confirm>
                        ) : p.photo ? (
                            <Button
                                icon={Check}
                                full="phone"
                                disabled={busy}
                                onClick={() => (number.trim() ? next() : setMissing(true))}
                            >
                                I deposited it
                            </Button>
                        ) : null}
                        {!deposited && (
                            <Button
                                kind="secondary"
                                icon={Mail}
                                full="phone"
                                disabled={busy}
                                onClick={() =>
                                    run(dispatch(remindPayment({ id: p.id, about: p.photo ? 'photo' : 'money' })))
                                }
                            >
                                {p.photo ? 'The photo is not clear' : 'Remind the store'}
                            </Button>
                        )}
                    </div>
                    {!deposited && p.photo && (
                        <p className="mt-2 text-sm text-mute">
                            “The photo is not clear” sends the store an email and asks for a new one.
                        </p>
                    )}
                </div>
            </div>
        </li>
    );
}
