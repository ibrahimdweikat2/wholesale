import { Plus } from 'lucide-react';
import type { ReactNode } from 'react';
import { useRef, useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { AddressForm, NO_ADDRESS } from '@/components/lw/address-form';
import { CheckPhotoField } from '@/components/lw/check-photo-field';
import { useContact } from '@/components/lw/contact';
import { Button, Choice, HowSteps, Note, TextField } from '@/components/lw/kit';
import { MiniLines, Totals } from '@/components/lw/order-summary';
import { addAddress } from '@/features/account/accountThunks';
import { placeOrder } from '@/features/checkout/checkoutThunks';
import { reloadScreen } from '@/features/screens/screenThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { money, plural } from '@/lib/money';
import type { CartLineView } from '@/pages/cart/show';

type Props = {
    addresses: { id: number; name: string; recipient: string; l1: string; l2: string }[];
    /** Empty when everything in the cart ships free: there is nothing to choose. */
    delivery: { id: string; name: string; sub: string; cents: number; price: string }[];
    shippingNote: string | null;
    payments: { id: string; name: string; sub: string }[];
    payee: { zelle: string | null; zelleName: string | null; checkPayable: string | null; holdDays: number };
    review: CartLineView[];
    totals: {
        subtotal: number;
        discount: number;
        tax: Record<string, number>;
        taxMissing: Record<string, string>;
        exempt: boolean;
    };
    states: string[];
    groundOnly: boolean;
};

function Step({ n, title, children }: { n: number; title: string; children: ReactNode }) {
    return (
        <section className="card">
            <h2 className="flex flex-nowrap items-center gap-3">
                <span className="number-badge size-[38px]! text-[1.1875rem]!" aria-hidden>
                    {n}
                </span>
                {title}
            </h2>
            <div className="stack mt-4 gap-3">{children}</div>
        </section>
    );
}

/** "5 dozen, 3 colors" */
const amount = (l: CartLineView) =>
    plural(l.count, l.word, l.words) + (l.colors.length ? `, ${plural(l.colors.length, 'color')}` : '');

export default function Checkout({
    addresses,
    delivery,
    shippingNote,
    payments,
    payee,
    review,
    totals,
    states,
    groundOnly,
}: Props) {
    const dispatch = useAppDispatch();
    const form = useThunkForm({
        address_id: (addresses[0]?.id ?? null) as number | null,
        shipping_method: delivery[0]?.id ?? 'ground',
        payment_method: payments[0]?.id ?? 'zelle',
        po_number: '',
        warehouse_note: '',
        check_photo: null as File | null,
    });
    const address = useThunkForm({ ...NO_ADDRESS });
    const [adding, setAdding] = useState(addresses.length === 0);
    const checkPhoto = useRef<HTMLDivElement>(null);
    const { words } = useContact();
    const { data, errors } = form;

    const ship = delivery.find((d) => d.id === data.shipping_method) ?? delivery[0];
    const pickup = ship?.id === 'pickup';
    const asks = delivery.length > 0;
    const place = pickup ? 'pickup' : String(data.address_id);
    const tax = totals.tax[place] ?? 0;
    const taxMissing = totals.taxMissing[place];
    const total = totals.subtotal + (ship?.cents ?? 0) + tax;
    // A choice that the store took away while this page was open falls back to the first one.
    const method = (payments.find((p) => p.id === data.payment_method) ?? payments[0])?.id;
    const isCheck = method === 'check';
    const ready = payments.length > 0 && !taxMissing && (pickup || data.address_id !== null);

    // The API answers with the next screen: card payment or the order confirmation.
    const send = () => {
        if (isCheck && !data.check_photo) {
            form.setError('check_photo', 'Add a photo of your check.');
            checkPhoto.current?.scrollIntoView({ block: 'center' });
            checkPhoto.current?.querySelector('button')?.focus({ preventScroll: true });
            return;
        }
        void form.submit(placeOrder, {
            transform: ({ check_photo, ...rest }) => ({
                ...rest,
                shipping_method: ship?.id ?? rest.shipping_method,
                payment_method: method ?? rest.payment_method,
                // The buyer agrees to this number. When a price changed meanwhile, the API asks again.
                expected_total: total,
                // The photo only goes along when the order is paid by check.
                ...(isCheck && { check_photo }),
            }),
            // The order was refused because something changed: show the cart, the prices and the choices of today.
            onError: (error) => {
                if (error.errors.checkout) {
                    void dispatch(reloadScreen());
                }
            },
        });
    };

    const how: Record<string, ReactNode> = {
        zelle: (
            <div className="card tinted p-[18px]!">
                <h3 className="mb-3">How paying with Zelle works</h3>
                <HowSteps
                    steps={[
                        'Place the order. You get an order number.',
                        <>
                            Open your bank app and send <b>{money(total)}</b> to <b>{payee.zelle}</b>
                            {payee.zelleName && ` (${payee.zelleName})`}.
                        </>,
                        'Write the order number in the memo.',
                        'We confirm the payment, usually the same business day, and ship.',
                    ]}
                />
                <p className="mt-3">We hold your products for {plural(payee.holdDays, 'business day')}.</p>
            </div>
        ),
        check: (
            <div className="card tinted p-[18px]!">
                <h3 className="mb-3">How paying by check works</h3>
                <HowSteps
                    steps={[
                        <>
                            Write a check to <b>{payee.checkPayable}</b> for <b>{money(total)}</b>.
                        </>,
                        'Take a clear photo of the front and add it here.',
                        'We ship when the check clears, usually after 3 to 5 business days.',
                    ]}
                />
                <div ref={checkPhoto} className="mt-4">
                    <CheckPhotoField
                        file={data.check_photo}
                        error={errors.check_photo}
                        busy={form.processing}
                        onPick={(file) => {
                            form.clearErrors('check_photo');
                            form.setData('check_photo', file);
                        }}
                    />
                </div>
            </div>
        ),
    };

    return (
        <div className="page-wrap pb-[60px]">
            <Head title="Checkout" />
            <p className="mt-6">
                <Link className="font-bold text-link underline" href="/cart">
                    Back to your cart
                </Link>
            </p>
            <h1 className="mt-2">Checkout</h1>
            <p className="lead mt-2">{asks ? 'Three' : 'Two'} choices, then you place the order.</p>
            <div className="split mt-6">
                <div className="stack gap-6">
                    <Step n={1} title="Where should we send it?">
                        {addresses.length > 0 && (
                            <fieldset className="stack gap-3">
                                <legend className="sr-only">Address</legend>
                                {addresses.map((a) => (
                                    <Choice
                                        key={a.id}
                                        name="address"
                                        title={a.name}
                                        hint={
                                            <>
                                                {a.recipient !== a.name && `${a.recipient}, `}
                                                {a.l1}, {a.l2}
                                            </>
                                        }
                                        checked={data.address_id === a.id}
                                        onChange={() => form.setData('address_id', a.id)}
                                    />
                                ))}
                            </fieldset>
                        )}
                        {adding ? (
                            <div className="card tinted">
                                <h3 className="mb-4">New address</h3>
                                <AddressForm
                                    form={address}
                                    states={states}
                                    onCancel={addresses.length ? () => setAdding(false) : undefined}
                                    onSubmit={() =>
                                        void address.submit(addAddress, {
                                            onSuccess: (result) => {
                                                setAdding(false);
                                                address.reset();
                                                form.setData('address_id', result.newAddressId);
                                            },
                                        })
                                    }
                                />
                            </div>
                        ) : (
                            <div>
                                <Button kind="secondary" icon={Plus} onClick={() => setAdding(true)}>
                                    Use another address
                                </Button>
                            </div>
                        )}
                    </Step>

                    {asks && (
                        <Step n={2} title="How should it get there?">
                            <fieldset className="stack gap-3">
                                <legend className="sr-only">Delivery</legend>
                                {delivery.map((d) => (
                                    <Choice
                                        key={d.id}
                                        name="delivery"
                                        title={d.name}
                                        hint={d.sub}
                                        right={d.price}
                                        checked={ship?.id === d.id}
                                        onChange={() => form.setData('shipping_method', d.id)}
                                    />
                                ))}
                            </fieldset>
                            {groundOnly && (
                                <p className="text-mute">
                                    Your cart has perfume. It travels by road, so express shipping is not available.
                                </p>
                            )}
                        </Step>
                    )}

                    <Step n={asks ? 3 : 2} title="How do you want to pay?">
                        {payments.length ? (
                            <fieldset className="stack gap-3">
                                <legend className="sr-only">Payment</legend>
                                {payments.map((p) => (
                                    <div key={p.id} className="stack gap-3">
                                        <Choice
                                            name="payment"
                                            title={p.name}
                                            hint={p.sub}
                                            checked={method === p.id}
                                            onChange={() => form.setData('payment_method', p.id)}
                                        />
                                        {method === p.id && how[p.id]}
                                    </div>
                                ))}
                            </fieldset>
                        ) : (
                            <Note tone="bad">
                                <b>You can’t pay online right now.</b>
                                <p>
                                    {words ? (
                                        <>Please {words} to finish your order.</>
                                    ) : (
                                        'Please try again later. Your cart is saved.'
                                    )}
                                </p>
                            </Note>
                        )}
                    </Step>

                    <Step n={asks ? 4 : 3} title="Anything we should know?">
                        <div className="form-grid">
                            <TextField
                                label="Your own order number"
                                hint="If your store uses purchase orders (PO)"
                                optional
                                maxLength={60}
                                value={data.po_number}
                                error={errors.po_number}
                                onChange={(e) => form.setData('po_number', e.target.value)}
                            />
                            <TextField
                                label="Note for our warehouse"
                                hint="For example, the hours you can receive boxes"
                                optional
                                maxLength={500}
                                value={data.warehouse_note}
                                error={errors.warehouse_note}
                                onChange={(e) => form.setData('warehouse_note', e.target.value)}
                            />
                        </div>
                    </Step>
                </div>

                <aside className="card" aria-label="Your order">
                    <h2 className="text-[1.3125rem]">Your order</h2>
                    <div className="mt-4">
                        <MiniLines
                            lines={review.map((l) => ({
                                key: l.id,
                                image: l.image,
                                name: l.name,
                                text: amount(l),
                                total: l.total,
                            }))}
                        />
                    </div>
                    <hr />
                    <Totals
                        products={money(totals.subtotal + totals.discount)}
                        savings={totals.discount > 0 ? money(totals.discount) : null}
                        shipping={ship?.price ?? 'Free'}
                        shippingLabel={pickup ? 'Pick up' : (ship?.name ?? 'Ground shipping')}
                        shippingNote={!asks || ship?.cents ? shippingNote : null}
                        tax={taxMissing ? '—' : money(tax)}
                        taxNote={totals.exempt ? 'None, you have a resale certificate' : undefined}
                        total={money(total)}
                    >
                        <div role="alert" className="mt-4 empty:hidden">
                            {errors.checkout && (
                                <Note tone="bad">
                                    <b>{errors.checkout}</b>
                                </Note>
                            )}
                            {taxMissing && (
                                <Note tone="wait">
                                    <p>{taxMissing}</p>
                                    <p>
                                        <Link href="/account/documents" className="font-bold text-link underline">
                                            Add your resale certificate
                                        </Link>
                                    </p>
                                </Note>
                            )}
                        </div>
                        <Button big full className="mt-4" disabled={form.processing || !ready} onClick={send}>
                            {form.processing
                                ? 'Placing your order…'
                                : method === 'card'
                                  ? `Go on and pay ${money(total)}`
                                  : 'Place the order'}
                        </Button>
                        {!ready && !taxMissing && payments.length > 0 && (
                            <p className="mt-3 font-bold">First save the address we should send it to.</p>
                        )}
                        <p className="mt-4 text-sm text-mute">
                            You pay nothing on this page. By placing the order you confirm that you buy these products
                            to sell them.
                        </p>
                    </Totals>
                </aside>
            </div>
        </div>
    );
}
