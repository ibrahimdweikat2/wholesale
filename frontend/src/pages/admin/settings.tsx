import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { cancelStaffInvitation, inviteStaff, saveSettings, updateStaff } from '@/features/admin/adminThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { useState } from 'react';
import { Btn, ErrorText, Initial, Switch, tint } from '@/components/lw/ui';
import { AdminTitle, Card } from '@/layouts/admin-layout';
import { parseMoney, plural } from '@/lib/money';

type Settings = {
    store: Record<string, string>;
    order_rules: { minimum_cents: number; free_shipping_cents: number; ground_cents: number; express_cents: number; hold_business_days: number; pickup_enabled: boolean; handling_text: string };
    payments: Record<string, string | boolean>;
    tax: { require_certificate_to_approve: boolean; charge_tax_without_certificate: boolean };
    alerts: { new_order: boolean; new_application: boolean; offline_payment_paid: boolean };
};

type Props = {
    settings: Settings;
    stripeConnected: boolean;
    stripeTestMode: boolean;
    stripeWebhook: boolean;
    team: { id: number; initial: string; name: string; email: string; role: string; you: boolean; canManage: boolean }[];
    invites: { id: number; email: string; role: string; canCancel: boolean }[];
    canGrantSuperAdmin: boolean;
    /** State → sales tax in percent ("6.25"); null = no rate yet. */
    taxRates: Record<string, string | null>;
    timezones: string[];
};

const dollars = (c: number) => (c / 100).toFixed(2);

/** AdminSettings artboard. */
export default function SettingsPage({ settings, stripeConnected, stripeTestMode, stripeWebhook, team, invites, canGrantSuperAdmin, taxRates, timezones }: Props) {
    const dispatch = useAppDispatch();
    const form = useThunkForm({
        store: settings.store,
        order_rules: {
            ...settings.order_rules,
            minimum: dollars(settings.order_rules.minimum_cents),
            free: dollars(settings.order_rules.free_shipping_cents),
            ground: dollars(settings.order_rules.ground_cents),
            express: dollars(settings.order_rules.express_cents),
        },
        payments: settings.payments,
        tax: settings.tax,
        tax_rates: Object.fromEntries(Object.entries(taxRates).map(([state, rate]) => [state, rate ?? ''])) as Record<string, string>,
        alerts: settings.alerts,
    });
    const d = form.data;
    const err = form.errors as Record<string, string>;
    const setGroup = (g: keyof typeof d, k: string, v: unknown) => form.setData((prev) => ({ ...prev, [g]: { ...(prev[g] as object), [k]: v } }) as typeof d);

    const save = () => {
        void form.submit(saveSettings, {
            keep: true,
            transform: (data) => {
                const { minimum, free, ground, express, ...rules } = data.order_rules;
                return {
                    ...data,
                    order_rules: { ...rules, minimum_cents: parseMoney(minimum), free_shipping_cents: parseMoney(free), ground_cents: parseMoney(ground), express_cents: parseMoney(express), hold_business_days: Number(rules.hold_business_days) },
                };
            },
        });
    };

    const text = (g: 'store' | 'payments', k: string, label: string, hint?: string) => (
        <label className="label">
            <span>
                {label} {hint && <span className="hint">{hint}</span>}
            </span>
            <input className="field" value={String(d[g][k] ?? '')} onChange={(e) => setGroup(g, k, e.target.value)} />
            <ErrorText message={err[`${g}.${k}`]} />
        </label>
    );

    const rule = (k: 'minimum' | 'free' | 'ground' | 'express', label: string, hint?: string) => (
        <label className="label">
            <span>
                {label} {hint && <span className="hint">{hint}</span>}
            </span>
            <span className="relative">
                <span className="absolute top-1/2 left-3 -translate-y-1/2 text-sm text-mute">$</span>
                <input className="field pl-6" inputMode="decimal" value={d.order_rules[k]} onChange={(e) => setGroup('order_rules', k, e.target.value)} />
            </span>
            <ErrorText message={err[`order_rules.${k === 'free' ? 'free_shipping' : k}_cents`]} />
        </label>
    );

    const missingRates = Object.values(d.tax_rates).filter((rate) => rate === '').length;

    return (
        <>
            <Head title="Settings" />
            <AdminTitle
                title="Settings"
                action={
                    <div className="flex items-center gap-3">
                        <span className="text-[13px] text-mute">{form.isDirty ? 'Unsaved changes stay on this page' : form.recentlySuccessful ? 'Saved just now' : ''}</span>
                        <Btn size="lg" onClick={save} disabled={form.processing}>
                            Save changes
                        </Btn>
                    </div>
                }
            />
            {Object.keys(err).length > 0 && (
                <div className="mt-4 rounded-2xl bg-blush px-4 py-3 text-sm text-[#111]" role="alert">
                    Nothing was saved yet. Please fix the fields marked in red.
                </div>
            )}
            <nav aria-label="Settings sections" className="mt-4 flex flex-wrap gap-2 text-sm font-semibold">
                {[['store', 'Store'], ['orders', 'Order rules'], ['payments', 'Payments'], ['tax', 'Tax'], ['notify', 'Emails'], ['team', 'Team']].map(([id, n]) => (
                    <a key={id} href={`#${id}`} className="rounded-full bg-white px-4 py-2.5">
                        {n}
                    </a>
                ))}
            </nav>

            <div className="mt-4 flex max-w-[980px] flex-col gap-4">
                <Card>
                    <h2 id="store" className="scroll-mt-6 text-lg font-semibold">Store</h2>
                    <div className="mt-3.5 grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3.5">
                        {text('store', 'legal_name', 'Legal business name')}
                        {text('store', 'site_name', 'Name on the site')}
                        {text('store', 'support_email', 'Support email')}
                        {text('store', 'support_phone', 'Support phone')}
                        {text('store', 'warehouse_location', 'Warehouse', 'district only')}
                        {text('store', 'warehouse_state', 'Warehouse state', 'for pickup tax')}
                        <label className="label">
                            Time zone
                            <select className="field" value={d.store.timezone} onChange={(e) => setGroup('store', 'timezone', e.target.value)}>
                                {timezones.map((t) => (
                                    <option key={t}>{t}</option>
                                ))}
                            </select>
                        </label>
                        {text('store', 'approval_sla', 'Approval time promise')}
                    </div>
                </Card>

                <Card>
                    <h2 id="orders" className="scroll-mt-6 text-lg font-semibold">Order rules</h2>
                    <p className="mt-1 text-[13px] text-mute">Used on the cart, checkout and the home top bar.</p>
                    <div className="mt-3.5 grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3.5">
                        {rule('minimum', 'Minimum order')}
                        {rule('free', 'Free shipping over')}
                        {rule('ground', 'Ground rate', '3–5 business days')}
                        {rule('express', 'Express rate', '1–2 business days')}
                        <label className="label">
                            Hold stock for unpaid Zelle and check orders (business days)
                            <input className="field" type="number" min={1} max={30} value={d.order_rules.hold_business_days} onChange={(e) => setGroup('order_rules', 'hold_business_days', e.target.value)} />
                            <ErrorText message={err['order_rules.hold_business_days']} />
                        </label>
                        <label className="label">
                            Handling time text
                            <input className="field" value={d.order_rules.handling_text} onChange={(e) => setGroup('order_rules', 'handling_text', e.target.value)} />
                            <ErrorText message={err['order_rules.handling_text']} />
                        </label>
                    </div>
                    <Switch className="mt-2" checked={!!d.order_rules.pickup_enabled} onChange={(v) => setGroup('order_rules', 'pickup_enabled', v)} label="Pickup at the warehouse" hint="Free, ready the next business day" />
                </Card>

                <Card>
                    <h2 id="payments" className="scroll-mt-6 text-lg font-semibold">Payments</h2>
                    <div className="mt-2 border-t border-line">
                        <Switch
                            checked={!!d.payments.card_enabled}
                            onChange={(v) => setGroup('payments', 'card_enabled', v)}
                            label="Card through Stripe"
                            hint={
                                !stripeConnected
                                    ? 'Add STRIPE_KEY and STRIPE_SECRET to .env to turn on card payments'
                                    : [
                                          stripeTestMode ? 'Test mode: no real money moves' : `Connected · payouts to ${d.payments.payout_account}`,
                                          !stripeWebhook && 'STRIPE_WEBHOOK_SECRET is missing: add it before you take real payments',
                                      ]
                                          .filter(Boolean)
                                          .join(' · ')
                            }
                        />
                    </div>
                    <div className="border-t border-line">
                        <Switch checked={!!d.payments.zelle_enabled} onChange={(v) => setGroup('payments', 'zelle_enabled', v)} label="Zelle" />
                    </div>
                    {d.payments.zelle_enabled && (
                        <div className="mt-2 grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3.5 pb-3">
                            {text('payments', 'zelle_handle', 'Zelle email or phone')}
                            {text('payments', 'zelle_name', 'Name buyers will see')}
                        </div>
                    )}
                    <div className="border-t border-line">
                        <Switch checked={!!d.payments.check_enabled} onChange={(v) => setGroup('payments', 'check_enabled', v)} label="Business check" />
                    </div>
                    {d.payments.check_enabled && (
                        <div className="mt-2 grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3.5 pb-3">
                            {text('payments', 'check_payable_to', 'Make checks payable to')}
                        </div>
                    )}
                    <div className="flex min-h-[52px] items-center justify-between gap-4 border-t border-line opacity-60">
                        <span className="text-sm font-semibold">
                            Net 30 terms
                            <span className="block text-xs font-normal text-mute">Pay 30 days after the invoice, for trusted accounts</span>
                        </span>
                        <span className="rounded-full bg-butter px-3 py-1.5 text-xs font-semibold">Phase 2</span>
                    </div>
                </Card>

                <Card>
                    <h2 id="tax" className="scroll-mt-6 text-lg font-semibold">Tax</h2>
                    <Switch checked={d.tax.require_certificate_to_approve} onChange={(v) => setGroup('tax', 'require_certificate_to_approve', v)} label="Require a resale certificate to approve an account" />
                    <div className="border-t border-line">
                        <Switch checked={d.tax.charge_tax_without_certificate} onChange={(v) => setGroup('tax', 'charge_tax_without_certificate', v)} label="Charge sales tax when a certificate is missing or expired" hint="Uses the rates below" />
                    </div>
                    {d.tax.charge_tax_without_certificate && (
                        <div className="border-t border-line pt-3.5">
                            <h3 className="text-sm font-semibold">Sales tax by state (%)</h3>
                            <p className="mt-1 text-[13px] text-mute">
                                Write 0 where you do not charge tax. {missingRates > 0 ? `${plural(missingRates, 'state has', 'states have')} no rate: stores there without a current certificate cannot check out.` : 'Every state has a rate.'}
                            </p>
                            <div className="mt-3 grid grid-cols-[repeat(auto-fill,minmax(96px,1fr))] gap-2">
                                {Object.entries(d.tax_rates).map(([state, rate]) => (
                                    <label key={state} className="flex items-center gap-2 text-[13px] font-semibold">
                                        <span className="w-6">{state}</span>
                                        <input
                                            className="field h-9 min-w-0 px-2"
                                            inputMode="decimal"
                                            placeholder="—"
                                            value={rate}
                                            aria-invalid={!!err[`tax_rates.${state}`]}
                                            style={err[`tax_rates.${state}`] ? { borderColor: '#C81E2B' } : undefined}
                                            onChange={(e) => setGroup('tax_rates', state, e.target.value)}
                                        />
                                    </label>
                                ))}
                            </div>
                            <ErrorText message={Object.entries(err).find(([field]) => field.startsWith('tax_rates'))?.[1]} />
                        </div>
                    )}
                </Card>

                <Card>
                    <h2 id="notify" className="scroll-mt-6 text-lg font-semibold">Emails to the team</h2>
                    <Switch checked={d.alerts.new_order} onChange={(v) => setGroup('alerts', 'new_order', v)} label="New order" />
                    <div className="border-t border-line">
                        <Switch checked={d.alerts.new_application} onChange={(v) => setGroup('alerts', 'new_application', v)} label="New account application" />
                    </div>
                    <div className="border-t border-line">
                        <Switch checked={d.alerts.offline_payment_paid} onChange={(v) => setGroup('alerts', 'offline_payment_paid', v)} label="Zelle or check payment marked as paid" />
                    </div>
                </Card>

                <Card>
                    <h2 id="team" className="scroll-mt-6 text-lg font-semibold">Team</h2>
                    <div className="mt-2.5">
                        {team.map((m) => (
                            <TeamRow key={m.id} member={m} canGrantSuperAdmin={canGrantSuperAdmin} />
                        ))}
                        {invites.map((i) => (
                            <div key={i.id} className="flex items-center justify-between gap-3 border-t border-line py-3 text-sm text-mute">
                                Invitation sent to {i.email} · {i.role}
                                {i.canCancel && (
                                    <button type="button" className="underline" onClick={() => void dispatch(cancelStaffInvitation(i.id))}>
                                        Cancel
                                    </button>
                                )}
                            </div>
                        ))}
                    </div>
                    <InviteForm canGrantSuperAdmin={canGrantSuperAdmin} />
                </Card>
            </div>
        </>
    );
}

function TeamRow({ member, canGrantSuperAdmin }: { member: Props['team'][number]; canGrantSuperAdmin: boolean }) {
    const dispatch = useAppDispatch();
    const value = member.role === 'Super admin' ? 'super_admin' : member.role.includes('packing') ? 'packing' : 'admin';

    return (
        <div className="flex flex-wrap items-center gap-3 border-t border-line py-3">
            <Initial letter={member.initial} color={tint(member.id)} />
            <span className="min-w-0 flex-1">
                <b className="block text-[15px] font-semibold">
                    {member.name}
                    {member.you && ' (you)'}
                </b>
                <span className="text-[13px] text-mute">{member.email}</span>
            </span>
            {member.canManage ? (
                <select
                    aria-label={`Role for ${member.name}`}
                    className="h-9 rounded-full border border-[#D9D8D3] bg-white px-3 text-xs font-semibold"
                    value={value}
                    onChange={(e) => void dispatch(updateStaff({ id: member.id, role: e.target.value }))}
                >
                    {canGrantSuperAdmin && <option value="super_admin">Super admin</option>}
                    <option value="admin">Admin</option>
                    <option value="packing">Admin · packing only</option>
                    <option value="remove">Remove from team</option>
                </select>
            ) : (
                <span className="rounded-full bg-surface px-3 py-1.5 text-xs font-semibold">{member.role}</span>
            )}
        </div>
    );
}

function InviteForm({ canGrantSuperAdmin }: { canGrantSuperAdmin: boolean }) {
    const [open, setOpen] = useState(false);
    const form = useThunkForm({ name: '', email: '', role: 'admin' });

    if (!open) {
        return (
            <Btn variant="outline" size="sm" className="mt-3" onClick={() => setOpen(true)}>
                Invite someone
            </Btn>
        );
    }

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                void form.submit(inviteStaff, { onSuccess: () => { form.reset(); setOpen(false); } });
            }}
            className="mt-3 grid gap-3 rounded-2xl bg-surface p-4 sm:grid-cols-3"
        >
            <label className="label">Name<input className="field" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /><ErrorText message={form.errors.name} /></label>
            <label className="label">Email<input className="field" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /><ErrorText message={form.errors.email} /></label>
            <label className="label">
                Role
                <select className="field" value={form.data.role} onChange={(e) => form.setData('role', e.target.value)}>
                    <option value="admin">Admin</option>
                    <option value="packing">Admin · packing only</option>
                    {canGrantSuperAdmin && <option value="super_admin">Super admin</option>}
                </select>
            </label>
            <div className="flex gap-2 sm:col-span-3">
                <Btn type="submit" size="sm" disabled={form.processing}>Send invitation</Btn>
                <Btn size="sm" variant="ghost" onClick={() => setOpen(false)}>Cancel</Btn>
            </div>
        </form>
    );
}
