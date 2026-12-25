import { Save, UserPlus } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { AdminTitle, TwoLines } from '@/components/lw/admin';
import { focusFirstError, FormProblem } from '@/components/lw/admin-forms';
import { Confirm } from '@/components/lw/confirm';
import { Button, DataTable, ErrorText, Note, SelectField, SwitchRow, TextField } from '@/components/lw/kit';
import { cancelStaffInvitation, inviteStaff, saveSettings, updateStaff } from '@/features/admin/adminThunks';
import { useSession } from '@/hooks/use-session';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { parseMoney } from '@/lib/money';

type Role = 'super_admin' | 'admin' | 'packing';
type Member = { id: number; name: string; email: string; role: Role; you: boolean; canManage: boolean };
type Invite = { id: number; email: string; role: Role; canCancel: boolean };
type Settings = {
    store: {
        legal_name: string;
        site_name: string;
        support_email: string;
        support_phone: string | null;
        warehouse_location: string;
        warehouse_state: string;
        timezone: string;
        approval_sla: string;
    };
    order_rules: {
        minimum_enabled: boolean;
        minimum_cents: number;
        free_shipping_enabled: boolean;
        free_shipping_cents: number;
        ground_cents: number;
        express_cents: number;
        hold_business_days: number;
        pickup_enabled: boolean;
        handling_text: string;
    };
    payments: {
        card_enabled: boolean;
        payout_account: string | null;
        zelle_enabled: boolean;
        zelle_handle: string | null;
        zelle_name: string | null;
        check_enabled: boolean;
        check_payable_to: string | null;
    };
    tax: { require_certificate_to_approve: boolean; charge_tax_without_certificate: boolean };
    alerts: { new_order: boolean; new_application: boolean; money_sent: boolean; offline_payment_paid: boolean };
};
type Props = {
    settings: Settings;
    stripeConnected: boolean;
    stripeTestMode: boolean;
    stripeWebhook: boolean;
    team: Member[];
    invites: Invite[];
    canGrantSuperAdmin: boolean;
    /** State → sales tax in percent ("6.25"). Null: no rate yet. */
    taxRates: Record<string, string | null>;
    timezones: string[];
};

const dollars = (cents: number) => (cents / 100).toFixed(2);

const OPENS: Record<Role, string> = {
    super_admin: 'Everything, also colors, visitors, server and backups',
    admin: 'Orders, payments, stores, products, offers and settings',
    packing: 'Orders to pack only',
};
const TIMES: Record<string, string> = {
    'America/New_York': 'Eastern (New York)',
    'America/Chicago': 'Central (Chicago)',
    'America/Denver': 'Mountain (Denver)',
    'America/Phoenix': 'Arizona (Phoenix)',
    'America/Los_Angeles': 'Pacific (Los Angeles)',
};

export default function SettingsPage({
    settings,
    stripeConnected,
    stripeTestMode,
    stripeWebhook,
    team,
    invites,
    canGrantSuperAdmin,
    taxRates,
    timezones,
}: Props) {
    const box = useRef<HTMLFormElement>(null);
    const { order_rules: rules } = settings;
    const form = useThunkForm({
        store: settings.store,
        order_rules: {
            minimum_enabled: rules.minimum_enabled,
            minimum: dollars(rules.minimum_cents),
            free_shipping_enabled: rules.free_shipping_enabled,
            free: dollars(rules.free_shipping_cents),
            ground: dollars(rules.ground_cents),
            express: dollars(rules.express_cents),
            hold_business_days: String(rules.hold_business_days),
            pickup_enabled: rules.pickup_enabled,
            handling_text: rules.handling_text,
        },
        payments: settings.payments,
        tax: settings.tax,
        tax_rates: Object.fromEntries(Object.entries(taxRates).map(([state, rate]) => [state, rate ?? ''])) as Record<
            string,
            string
        >,
        alerts: settings.alerts,
    });
    const d = form.data;
    const err = form.errors as Record<string, string | undefined>;
    type Data = typeof d;
    const set = <G extends keyof Data>(group: G, patch: Partial<Data[G]>) =>
        form.setData((prev) => ({ ...prev, [group]: { ...prev[group], ...patch } }));

    const save = () =>
        void form.submit(saveSettings, {
            keep: true,
            onError: () => focusFirstError(box),
            transform: (data) => {
                const { minimum, free, ground, express, ...rest } = data.order_rules;

                return {
                    ...data,
                    order_rules: {
                        ...rest,
                        minimum_cents: parseMoney(minimum),
                        free_shipping_cents: parseMoney(free),
                        ground_cents: parseMoney(ground),
                        express_cents: parseMoney(express),
                        hold_business_days: Number(rest.hold_business_days),
                    },
                };
            },
        });

    const words = <G extends 'store' | 'payments'>(
        group: G,
        key: keyof Data[G] & string,
        label: string,
        hint?: string,
        more = {},
    ) => (
        <TextField
            label={label}
            hint={hint}
            value={String(d[group][key] ?? '')}
            error={err[`${group}.${key}`]}
            onChange={(e) => set(group, { [key]: e.target.value } as Partial<Data[G]>)}
            {...more}
        />
    );
    const amount = (key: 'minimum' | 'free' | 'ground' | 'express', label: string, hint?: string) => (
        <TextField
            label={label}
            hint={hint}
            inputMode="decimal"
            autoComplete="off"
            value={d.order_rules[key]}
            error={err[`order_rules.${key === 'free' ? 'free_shipping' : key}_cents`]}
            onChange={(e) => set('order_rules', { [key]: e.target.value.replace('$', '') })}
        />
    );
    const missing = Object.values(d.tax_rates).filter((rate) => rate === '').length;

    return (
        <>
            <Head title="Settings" />
            <AdminTitle
                title="Settings"
                sub="The rules of your store. Each box says what stores see when you change it."
            />
            <FormProblem show={Object.keys(err).length > 0}>
                Nothing was saved yet. Look at the boxes with a red text.
            </FormProblem>

            <form
                ref={box}
                className="stack gap-6"
                noValidate
                onSubmit={(e) => {
                    e.preventDefault();
                    save();
                }}
            >
                <div className="flow-2 settings">
                    <Part title="Orders" all>
                        <div className="checks-2">
                            <div>
                                <SwitchRow
                                    label="Smallest order"
                                    hint={
                                        d.order_rules.minimum_enabled
                                            ? 'Under this amount the checkout stays closed'
                                            : 'Stores can order for any amount'
                                    }
                                    checked={d.order_rules.minimum_enabled}
                                    onChange={(on) => set('order_rules', { minimum_enabled: on })}
                                />
                                {d.order_rules.minimum_enabled && (
                                    <div className="pb-4">{amount('minimum', 'Smallest order, in dollars')}</div>
                                )}
                                {!d.order_rules.minimum_enabled && (
                                    <StillSays words={/minimum|min\.|smallest order/i} />
                                )}
                            </div>
                            <div>
                                <SwitchRow
                                    label="Free shipping for big orders"
                                    hint={
                                        d.order_rules.free_shipping_enabled
                                            ? 'From this amount on, ground shipping is free'
                                            : 'Every order pays for its shipping'
                                    }
                                    checked={d.order_rules.free_shipping_enabled}
                                    onChange={(on) => set('order_rules', { free_shipping_enabled: on })}
                                />
                                {d.order_rules.free_shipping_enabled && (
                                    <div className="pb-4">{amount('free', 'Free shipping from, in dollars')}</div>
                                )}
                                {!d.order_rules.free_shipping_enabled && (
                                    <StillSays words={/free shipping|ships? free/i} />
                                )}
                            </div>
                        </div>
                        <div className="form-grid mt-4 border-t border-line pt-4">
                            <TextField
                                label="Hold unpaid products for how many business days?"
                                hint="Then they go back on sale"
                                type="number"
                                min={1}
                                max={30}
                                value={d.order_rules.hold_business_days}
                                error={err['order_rules.hold_business_days']}
                                onChange={(e) => set('order_rules', { hold_business_days: e.target.value })}
                            />
                            {words(
                                'store',
                                'approval_sla',
                                'Answer new stores within',
                                'We promise this on the home page',
                            )}
                        </div>
                    </Part>

                    <Part title="Delivery">
                        <div className="form-grid mt-4">
                            {amount('ground', 'Ground shipping, in dollars', '3 to 5 business days')}
                            {amount('express', 'Express shipping, in dollars', '1 to 2 business days, not for perfume')}
                            <TextField
                                box="span-all"
                                label="How fast do you send an order?"
                                hint="Stores read it at the checkout"
                                maxLength={60}
                                value={d.order_rules.handling_text}
                                error={err['order_rules.handling_text']}
                                onChange={(e) => set('order_rules', { handling_text: e.target.value })}
                            />
                        </div>
                        <div className="mt-4 border-t border-line">
                            <SwitchRow
                                label="Pick up at the warehouse"
                                hint="Free, ready the next business day"
                                checked={d.order_rules.pickup_enabled}
                                onChange={(on) => set('order_rules', { pickup_enabled: on })}
                            />
                        </div>
                        <div className="form-grid">
                            {words(
                                'store',
                                'warehouse_location',
                                'Where is the warehouse?',
                                'City or district, no street',
                            )}
                            {words('store', 'warehouse_state', 'State', 'Two letters, like NY', { maxLength: 2 })}
                        </div>
                    </Part>

                    <Part title="Ways to pay">
                        <SwitchRow
                            label="Card"
                            hint={
                                stripeConnected
                                    ? 'Through Stripe. You get the money in your bank account'
                                    : 'Not connected yet. Your developer has to add the Stripe keys first'
                            }
                            checked={d.payments.card_enabled}
                            onChange={(on) => set('payments', { card_enabled: on })}
                        />
                        {stripeConnected && (stripeTestMode || !stripeWebhook) && (
                            <Note tone="wait">
                                <b>{stripeTestMode ? 'Stripe is in test mode' : 'One Stripe key is missing'}</b>
                                <p>
                                    {stripeTestMode
                                        ? 'No real money moves. Your developer turns the real mode on.'
                                        : 'Ask your developer to add STRIPE_WEBHOOK_SECRET before you take real payments.'}
                                </p>
                            </Note>
                        )}
                        <div className="border-t border-line">
                            <SwitchRow
                                label="Zelle"
                                hint="Stores send the money themselves, and you check your bank"
                                checked={d.payments.zelle_enabled}
                                onChange={(on) => set('payments', { zelle_enabled: on })}
                            />
                        </div>
                        {d.payments.zelle_enabled && (
                            <div className="form-grid pb-4">
                                {words(
                                    'payments',
                                    'zelle_handle',
                                    'Your Zelle email or phone',
                                    'Stores send the money here',
                                )}
                                {words('payments', 'zelle_name', 'Name they see in Zelle', 'So they know it is you')}
                            </div>
                        )}
                        <div className="border-t border-line">
                            <SwitchRow
                                label="Check"
                                hint="Stores add a photo of the check"
                                checked={d.payments.check_enabled}
                                onChange={(on) => set('payments', { check_enabled: on })}
                            />
                        </div>
                        {d.payments.check_enabled &&
                            words(
                                'payments',
                                'check_payable_to',
                                'Who do they write the check to?',
                                'The name on your bank account',
                            )}
                    </Part>

                    <Part title="Sales tax">
                        <SwitchRow
                            label="Add sales tax for stores with no resale certificate"
                            hint="Ask your accountant before you change this"
                            checked={d.tax.charge_tax_without_certificate}
                            onChange={(on) => set('tax', { charge_tax_without_certificate: on })}
                        />
                        {d.tax.charge_tax_without_certificate && (
                            <div className="pb-4">
                                <h3>Sales tax of each state, in percent</h3>
                                <p className="mt-1 text-mute">
                                    Write 0 where you add no tax.{' '}
                                    {missing > 0
                                        ? `${missing} ${missing === 1 ? 'state has' : 'states have'} no number yet: a store there with no certificate can’t check out.`
                                        : 'Every state has a number.'}
                                </p>
                                <div className="mt-3 grid grid-cols-[repeat(auto-fill,minmax(112px,1fr))] gap-2">
                                    {Object.entries(d.tax_rates).map(([state, rate]) => (
                                        <label key={state} className="flex items-center gap-2">
                                            <b className="w-8">{state}</b>
                                            <input
                                                className={`input min-w-0 px-2.5! ${err[`tax_rates.${state}`] ? 'has-error' : ''}`}
                                                inputMode="decimal"
                                                aria-invalid={err[`tax_rates.${state}`] ? true : undefined}
                                                value={rate}
                                                onChange={(e) => set('tax_rates', { [state]: e.target.value })}
                                            />
                                        </label>
                                    ))}
                                </div>
                                <div className="mt-2" role="alert">
                                    <ErrorText>
                                        {Object.entries(err).find(([field]) => field.startsWith('tax_rates'))?.[1]}
                                    </ErrorText>
                                </div>
                            </div>
                        )}
                        <SwitchRow
                            label="Ask every new store for a resale certificate"
                            hint="When it is on, you can’t approve a store without one"
                            checked={d.tax.require_certificate_to_approve}
                            onChange={(on) => set('tax', { require_certificate_to_approve: on })}
                        />
                    </Part>

                    <Part title="How stores reach you">
                        <div className="form-grid mt-4">
                            {words('store', 'support_phone', 'Phone', 'Shows at the bottom of every page', {
                                type: 'tel',
                            })}
                            {words('store', 'support_email', 'Email', 'Questions of stores come here', {
                                type: 'email',
                            })}
                        </div>
                    </Part>

                    <Part title="Your company">
                        <div className="form-grid mt-4">
                            {words('store', 'site_name', 'Name of the store', 'In emails and on papers')}
                            {words('store', 'legal_name', 'Legal name of the company', 'On the packing lists')}
                            <SelectField
                                box="span-all"
                                label="Your time zone"
                                hint="Offers and days start at midnight here"
                                value={d.store.timezone}
                                error={err['store.timezone']}
                                onChange={(e) => set('store', { timezone: e.target.value })}
                            >
                                {[...new Set([...timezones, d.store.timezone])].map((t) => (
                                    <option key={t} value={t}>
                                        {TIMES[t] ?? t}
                                    </option>
                                ))}
                            </SelectField>
                        </div>
                    </Part>

                    <Part title="Emails to your team" all>
                        <div className="checks-2">
                            <SwitchRow
                                label="A new order"
                                checked={d.alerts.new_order}
                                onChange={(on) => set('alerts', { new_order: on })}
                            />
                            <SwitchRow
                                label="A new store asks for an account"
                                checked={d.alerts.new_application}
                                onChange={(on) => set('alerts', { new_application: on })}
                            />
                            <SwitchRow
                                label="A store says it sent the money"
                                checked={d.alerts.money_sent}
                                onChange={(on) => set('alerts', { money_sent: on })}
                            />
                            <SwitchRow
                                label="A Zelle or check payment is confirmed, ready to pack"
                                checked={d.alerts.offline_payment_paid}
                                onChange={(on) => set('alerts', { offline_payment_paid: on })}
                            />
                        </div>
                    </Part>
                </div>
                <div className="row gap-4">
                    <Button type="submit" big full="phone" icon={Save} disabled={form.processing}>
                        Save the settings
                    </Button>
                    <span role="status">
                        {form.recentlySuccessful ? 'Saved' : form.isDirty ? 'Your changes are not saved yet' : ''}
                    </span>
                </div>
            </form>

            <Staff team={team} invites={invites} canGrantSuperAdmin={canGrantSuperAdmin} />
        </>
    );
}

/** The top message is the owner's own text: a switch cannot change it, so say when it promises what is off. */
function StillSays({ words }: { words: RegExp }) {
    const { topBar } = useSession();
    const text = [topBar?.text, topBar?.mobile].find((t) => t && words.test(t));

    return text ? (
        <Note tone="wait">
            <b>Your top message still says it</b>
            <p>
                “{text}”.{' '}
                <Link className="font-bold text-link underline" href="/admin/top-bar">
                    Change the top message
                </Link>
            </p>
        </Note>
    ) : null;
}

const Part = ({ title, all, children }: { title: string; all?: boolean; children: ReactNode }) => (
    <section className={all ? 'card all' : 'card'}>
        <h2>{title}</h2>
        {children}
    </section>
);

const RoleOptions = ({ all }: { all: boolean }) => (
    <>
        <option value="admin">Daily work: orders, stores, products and settings</option>
        <option value="packing">Orders to pack only</option>
        {all && <option value="super_admin">Everything</option>}
    </>
);

function Staff({ team, invites, canGrantSuperAdmin }: Pick<Props, 'team' | 'invites' | 'canGrantSuperAdmin'>) {
    const dispatch = useAppDispatch();
    const [inviting, setInviting] = useState(false);
    const [changing, setChanging] = useState<number | null>(null);

    return (
        <section className="card">
            <div className="row spread">
                <h2>People who work here</h2>
                {!inviting && (
                    <Button kind="secondary" icon={UserPlus} full="phone" onClick={() => setInviting(true)}>
                        Invite a person
                    </Button>
                )}
            </div>
            {inviting && <InviteForm canGrantSuperAdmin={canGrantSuperAdmin} onClose={() => setInviting(false)} />}
            <div className="mt-4">
                <DataTable
                    caption="People who work here"
                    minWidth={760}
                    columns={[
                        { label: 'Name', width: 32 },
                        { label: 'What they can open', width: 44 },
                        { label: '', width: 24, right: true },
                    ]}
                    rows={[
                        ...team.map((m) => ({
                            key: m.id,
                            cells: [
                                <TwoLines key="n" second={m.email}>
                                    {m.name}
                                    {m.you && ' (you)'}
                                </TwoLines>,
                                changing === m.id ? (
                                    <select
                                        key="r"
                                        className="input"
                                        aria-label={`What ${m.name} can open`}
                                        autoFocus
                                        value={m.role}
                                        onChange={(e) =>
                                            void dispatch(updateStaff({ id: m.id, role: e.target.value })).finally(() =>
                                                setChanging(null),
                                            )
                                        }
                                    >
                                        <RoleOptions all={canGrantSuperAdmin} />
                                    </select>
                                ) : (
                                    OPENS[m.role]
                                ),
                                m.canManage ? (
                                    changing === m.id ? (
                                        <span key="b" className="row justify-end gap-2">
                                            <Button
                                                kind="secondary"
                                                className="small"
                                                onClick={() => setChanging(null)}
                                            >
                                                Leave it
                                            </Button>
                                            <Confirm
                                                kind="danger"
                                                className="small"
                                                question={`${m.name} can’t open the back office any more. Old work stays.`}
                                                yes="Remove"
                                                onYes={() => void dispatch(updateStaff({ id: m.id, role: 'remove' }))}
                                            >
                                                Remove
                                            </Confirm>
                                        </span>
                                    ) : (
                                        <Button
                                            key="b"
                                            kind="secondary"
                                            aria-label={`Change ${m.name}`}
                                            onClick={() => setChanging(m.id)}
                                        >
                                            Change
                                        </Button>
                                    )
                                ) : null,
                            ],
                        })),
                        ...invites.map((i) => ({
                            key: `invite-${i.id}`,
                            cells: [
                                <TwoLines key="n" second="Invited, did not answer yet">
                                    {i.email}
                                </TwoLines>,
                                OPENS[i.role],
                                i.canCancel ? (
                                    <Confirm
                                        key="b"
                                        kind="secondary"
                                        question="The link in the email stops working."
                                        yes="Take it back"
                                        onYes={() => void dispatch(cancelStaffInvitation(i.id))}
                                    >
                                        Take it back
                                    </Confirm>
                                ) : null,
                            ],
                        })),
                    ]}
                />
            </div>
        </section>
    );
}

function InviteForm({ canGrantSuperAdmin, onClose }: { canGrantSuperAdmin: boolean; onClose: () => void }) {
    const box = useRef<HTMLFormElement>(null);
    const form = useThunkForm({ name: '', email: '', role: 'admin' });

    return (
        <form
            ref={box}
            className="ask mt-4"
            noValidate
            onSubmit={(e) => {
                e.preventDefault();
                void form.submit(inviteStaff, { onSuccess: onClose, onError: () => focusFirstError(box) });
            }}
        >
            <div className="form-grid">
                <TextField
                    label="Name"
                    autoFocus
                    autoComplete="off"
                    value={form.data.name}
                    error={form.errors.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
                <TextField
                    label="Email"
                    type="email"
                    autoComplete="off"
                    value={form.data.email}
                    error={form.errors.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                />
                <SelectField
                    box="span-all"
                    label="What can this person open?"
                    value={form.data.role}
                    error={form.errors.role}
                    onChange={(e) => form.setData('role', e.target.value)}
                >
                    <RoleOptions all={canGrantSuperAdmin} />
                </SelectField>
            </div>
            <p className="text-mute">We send an email with a link. The person chooses a password there.</p>
            <div className="row gap-2">
                <Button type="submit" className="small" disabled={form.processing}>
                    Send the invitation
                </Button>
                <Button kind="secondary" className="small" onClick={onClose}>
                    Go back
                </Button>
            </div>
        </form>
    );
}
