import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { addAddress } from '@/features/account/accountThunks';
import { placeOrder } from '@/features/checkout/checkoutThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { useMemo, useRef, useState } from 'react';
import { CheckPhotoField } from '@/components/lw/check-photo-field';
import { Btn, ErrorText } from '@/components/lw/ui';
import { money } from '@/lib/money';
import { cn } from '@/lib/utils';
import type { CartLineView } from '@/pages/cart/show';
import { LineThumb } from '@/pages/cart/show';

type Props = {
    addresses: { id: number; name: string; recipient: string; l1: string; l2: string }[];
    delivery: { id: string; name: string; sub: string; cents: number; price: string }[];
    payments: { id: string; name: string; sub: string }[];
    payee: { zelle: string; zelleName: string; checkPayable: string; holdDays: number };
    review: CartLineView[];
    totals: { subtotal: number; discount: number; tax: Record<string, number>; taxMissing: Record<string, string>; exempt: boolean };
    states: string[];
};

const Step = ({ n, color, title, children }: { n: number; color: string; title: string; children: React.ReactNode }) => (
    <section className="rounded-[22px] border border-line p-5 md:p-[22px]">
        <h2 className="flex items-center text-lg font-semibold">
            <span className="mr-2.5 inline-flex size-7 items-center justify-center rounded-full text-sm text-[#111]" style={{ background: color }}>
                {n}
            </span>
            {title}
        </h2>
        {children}
    </section>
);

/** Checkout artboard: ship to, delivery, payment, PO/note, order review. */
export default function Checkout({ addresses, delivery, payments, payee, review, totals, states }: Props) {
    const form = useThunkForm({
        address_id: (addresses[0]?.id ?? null) as number | null,
        shipping_method: delivery[0]?.id ?? 'ground',
        payment_method: payments[0]?.id ?? 'zelle',
        po_number: '',
        warehouse_note: '',
        check_photo: null as File | null,
    });
    const checkPhoto = useRef<HTMLDivElement>(null);
    const [adding, setAdding] = useState(addresses.length === 0);
    const errors = form.errors;
    const addr = useThunkForm({ label: '', recipient: '', line1: '', line2: '', city: '', state: 'LA', zip: '', phone: '', is_default: false });

    const ship = delivery.find((d) => d.id === form.data.shipping_method) ?? delivery[0];
    const taxKey = form.data.shipping_method === 'pickup' ? 'pickup' : String(form.data.address_id);
    const tax = totals.tax[taxKey] ?? 0;
    const taxMissing = totals.taxMissing[taxKey];
    const total = totals.subtotal + (ship?.cents ?? 0) + tax;
    const isCard = form.data.payment_method === 'card';
    const isCheck = form.data.payment_method === 'check';

    // The API answers with the next screen: card payment or the order confirmation.
    const place = () => {
        if (isCheck && !form.data.check_photo) {
            form.setError('check_photo', 'Add a photo of your check.');
            checkPhoto.current?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        // The photo only goes along when the order is paid by check.
        void form.submit(placeOrder, { transform: ({ check_photo, ...data }) => (isCheck ? { ...data, check_photo } : data) });
    };

    const saveAddress = (e: React.FormEvent) => {
        e.preventDefault();
        void addr.submit(addAddress, {
            onSuccess: (result) => {
                setAdding(false);
                addr.reset();
                form.setData('address_id', result.newAddressId);
            },
        });
    };

    const payText = useMemo(() => {
        if (form.data.payment_method === 'zelle') {
            return (
                <>
                    <div className="text-[15px] font-semibold">How Zelle works here</div>
                    Place the order, then send <b>{money(total)}</b> with Zelle to <b>{payee.zelle}</b> ({payee.zelleName}). Put your order number in the memo. We confirm the payment and ship, usually the
                    same business day. We hold your stock for {payee.holdDays} business days.
                </>
            );
        }
        if (form.data.payment_method === 'check') {
            return (
                <>
                    <div className="text-[15px] font-semibold">Paying by check</div>
                    Write a check to <b>{payee.checkPayable}</b> for <b>{money(total)}</b>, take a photo of it and add it here. There is nothing to mail. Orders ship once the check clears, usually
                    3–5 business days.
                </>
            );
        }
        return <>Card details are entered on the next step and handled by Stripe. They are never stored on our servers. Your order ships as soon as payment clears.</>;
    }, [form.data.payment_method, total, payee]);

    return (
        <main className="mx-auto max-w-[1180px] px-4 pt-8 pb-20 md:px-8">
            <Head title="Checkout" />
            <Link href="/cart" className="text-sm font-semibold underline">
                Back to your order
            </Link>
            <h1 className="mt-2.5 font-display text-[44px] leading-none tracking-tight md:text-[52px]">Checkout</h1>
            {errors.checkout && <div className="mt-4 rounded-2xl bg-blush px-4 py-3 text-sm font-medium text-[#111]" role="alert">{errors.checkout}</div>}

            <div className="mt-6 flex flex-col gap-8 lg:flex-row lg:items-start">
                <div className="flex min-w-0 flex-1 flex-col gap-[18px]">
                    <Step n={1} color="#CDEFE3" title="Ship to">
                        <div className="mt-4 flex flex-wrap gap-3">
                            {addresses.map((a) => {
                                const on = form.data.address_id === a.id && form.data.shipping_method !== 'pickup';
                                return (
                                    <button
                                        key={a.id}
                                        type="button"
                                        onClick={() => form.setData('address_id', a.id)}
                                        className={cn('btn flex-[1_1_240px] rounded-2xl border-[1.5px] p-4 text-left text-sm leading-normal', on ? 'border-ink bg-surface' : 'border-[#D9D8D3]')}
                                    >
                                        <span className="block text-[15px] font-semibold">{a.name}</span>
                                        {a.l1}
                                        <br />
                                        {a.l2}
                                    </button>
                                );
                            })}
                            {!adding && (
                                <button type="button" onClick={() => setAdding(true)} className="btn flex-[1_1_240px] rounded-2xl border-[1.5px] border-dashed border-[#D9D8D3] p-4 text-left text-sm leading-normal">
                                    <span className="block text-[15px] font-semibold">Add a new address</span>
                                    Another store or a receiving warehouse
                                </button>
                            )}
                        </div>
                        {adding && (
                            <form onSubmit={saveAddress} className="mt-4 grid grid-cols-1 gap-3 rounded-2xl bg-surface p-4 sm:grid-cols-2">
                                <label className="label">Name on the address<input className="field" value={addr.data.recipient} onChange={(e) => addr.setData('recipient', e.target.value)} required /><ErrorText message={addr.errors.recipient} /></label>
                                <label className="label">Label (optional)<input className="field" value={addr.data.label} onChange={(e) => addr.setData('label', e.target.value)} placeholder="Second store" /></label>
                                <label className="label sm:col-span-2">Street address<input className="field" value={addr.data.line1} onChange={(e) => addr.setData('line1', e.target.value)} required /><ErrorText message={addr.errors.line1} /></label>
                                <label className="label">City<input className="field" value={addr.data.city} onChange={(e) => addr.setData('city', e.target.value)} required /><ErrorText message={addr.errors.city} /></label>
                                <div className="grid grid-cols-2 gap-3">
                                    <label className="label">State<select className="field" value={addr.data.state} onChange={(e) => addr.setData('state', e.target.value)}>{states.map((s) => <option key={s}>{s}</option>)}</select></label>
                                    <label className="label">ZIP<input className="field" value={addr.data.zip} onChange={(e) => addr.setData('zip', e.target.value)} required /><ErrorText message={addr.errors.zip} /></label>
                                </div>
                                <div className="flex gap-2 sm:col-span-2">
                                    <Btn type="submit" size="sm" disabled={addr.processing}>Save address</Btn>
                                    {addresses.length > 0 && <Btn variant="ghost" size="sm" onClick={() => setAdding(false)}>Cancel</Btn>}
                                </div>
                            </form>
                        )}
                    </Step>

                    <Step n={2} color="#FCDCC5" title="Delivery">
                        <div className="mt-4 flex flex-col gap-2.5">
                            {delivery.map((d) => {
                                const on = form.data.shipping_method === d.id;
                                return (
                                    <button
                                        key={d.id}
                                        type="button"
                                        role="radio"
                                        aria-checked={on}
                                        onClick={() => form.setData('shipping_method', d.id)}
                                        className={cn('btn flex items-center gap-3.5 rounded-2xl border-[1.5px] px-4 py-3.5 text-left', on ? 'border-ink bg-surface' : 'border-[#D9D8D3]')}
                                    >
                                        <span className="inline-flex size-5 items-center justify-center rounded-full border-2 border-ink">
                                            <span className={cn('size-2.5 rounded-full', on && 'bg-ink')} />
                                        </span>
                                        <span className="flex-1">
                                            <span className="block text-[15px] font-semibold">{d.name}</span>
                                            <span className="block text-[13px] text-mute">{d.sub}</span>
                                        </span>
                                        <span className="text-[15px] font-semibold">{d.price}</span>
                                    </button>
                                );
                            })}
                        </div>
                    </Step>

                    <Step n={3} color="#F6EBB5" title="Payment">
                        <div role="radiogroup" aria-label="Payment method" className="mt-4 grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                            {payments.map((p) => {
                                const on = form.data.payment_method === p.id;
                                return (
                                    <button key={p.id} type="button" role="radio" aria-checked={on} onClick={() => form.setData('payment_method', p.id)} className={cn('btn rounded-2xl border-[1.5px] px-4 py-3.5 text-left', on ? 'border-ink bg-surface' : 'border-[#D9D8D3]')}>
                                        <span className="block text-[15px] font-semibold">{p.name}</span>
                                        <span className="mt-0.5 block text-xs text-mute">{p.sub}</span>
                                    </button>
                                );
                            })}
                        </div>
                        {payments.length === 0 && <p className="mt-3 text-sm text-danger">No payment method is turned on. Contact us to complete your order.</p>}
                        <div className="mt-4 animate-fade rounded-2xl bg-surface px-[18px] py-4 text-sm leading-relaxed">{payText}</div>
                        {isCheck && (
                            <div ref={checkPhoto} className="mt-3 animate-fade">
                                <CheckPhotoField
                                    file={form.data.check_photo}
                                    error={errors.check_photo}
                                    busy={form.processing}
                                    onPick={(file) => {
                                        form.clearErrors('check_photo');
                                        form.setData('check_photo', file);
                                    }}
                                />
                            </div>
                        )}
                    </Step>

                    <section className="grid grid-cols-1 gap-3 rounded-[22px] border border-line p-5 sm:grid-cols-[1fr_2fr] md:p-[22px]">
                        <label className="label">
                            <span>PO number <span className="hint">(optional)</span></span>
                            <input className="field" placeholder="PO-0000" value={form.data.po_number} onChange={(e) => form.setData('po_number', e.target.value)} />
                        </label>
                        <label className="label">
                            <span>Note for the warehouse <span className="hint">(optional)</span></span>
                            <input className="field" maxLength={500} placeholder="Receiving hours, dock door, anything we should know" value={form.data.warehouse_note} onChange={(e) => form.setData('warehouse_note', e.target.value)} />
                        </label>
                    </section>
                </div>

                <aside className="flex w-full flex-col gap-3.5 rounded-3xl bg-surface p-6 lg:w-[400px]">
                    <h2 className="text-xl font-semibold">Order review</h2>
                    {review.map((l) => (
                        <div key={l.id} className="flex items-center gap-3">
                            <span className="relative">
                                <LineThumb line={l} size={56} />
                                <span className="absolute -top-1.5 -right-1.5 inline-flex h-[22px] min-w-[22px] items-center justify-center rounded-full bg-ink px-1.5 text-[11px] font-semibold text-canvas">{l.q}</span>
                            </span>
                            <span className="min-w-0 flex-1 text-sm leading-snug">
                                {l.name}
                                <span className="block text-xs text-mute">{l.unit}{l.deal ? ` · ${l.deal}` : ''}</span>
                            </span>
                            <span className="text-sm font-semibold">{l.total}</span>
                        </div>
                    ))}
                    <div className="flex flex-col gap-2 border-t border-[#D9D8D3] pt-3.5 text-[15px]">
                        {totals.discount > 0 && (
                            <div className="flex items-center justify-between">
                                <span className="rounded-full bg-blush px-2.5 py-0.5 text-[13px] font-semibold text-[#111]">Offers</span>
                                <span className="font-semibold">−{money(totals.discount)}</span>
                            </div>
                        )}
                        <div className="flex justify-between"><span>Subtotal</span><span>{money(totals.subtotal)}</span></div>
                        <div className="flex justify-between"><span>Shipping</span><span>{ship?.price}</span></div>
                        <div className="flex justify-between"><span>Sales tax</span><span>{taxMissing ? '—' : money(tax)}</span></div>
                        {totals.exempt && <div className="-mt-1 text-[13px] text-mute">Exempt with your resale certificate</div>}
                    </div>
                    <div className="flex items-baseline justify-between border-t border-[#D9D8D3] pt-3.5">
                        <span className="text-base font-semibold">Total</span>
                        <span className="text-[30px] font-semibold">{money(total)}</span>
                    </div>
                    {taxMissing && (
                        <div className="rounded-2xl bg-blush px-4 py-3 text-sm text-[#111]" role="alert">
                            {taxMissing}{' '}
                            <Link href="/account/documents" className="font-semibold underline">
                                Business documents
                            </Link>
                        </div>
                    )}
                    <Btn size="lg" onClick={place} disabled={form.processing || !!taxMissing || payments.length === 0 || (form.data.shipping_method !== 'pickup' && !form.data.address_id)}>
                        {form.processing ? 'Placing…' : isCard ? `Continue to pay ${money(total)}` : 'Place order'}
                    </Btn>
                    <div className="text-xs leading-normal text-mute">By placing the order you confirm these items are for resale{totals.exempt ? ' under your certificate on file' : ''}.</div>
                </aside>
            </div>
        </main>
    );
}
