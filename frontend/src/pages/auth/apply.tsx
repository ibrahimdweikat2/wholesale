import type { FormEvent } from 'react';
import { useRef } from 'react';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { useContact } from '@/components/lw/contact';
import { EinHelp } from '@/components/lw/explain';
import { Button, CheckRow, ErrorText, HowSteps, Note, SelectField, ShowPassword, TextField } from '@/components/lw/kit';
import { apply } from '@/features/auth/authThunks';
import { useSession } from '@/hooks/use-session';
import { useThunkForm } from '@/hooks/use-thunk-form';

type Reapply = {
    store_name: string;
    business_type: string;
    website: string | null;
    ein_last4: string | null;
    line1: string | null;
    city: string | null;
    state: string | null;
    zip: string | null;
    phone: string | null;
    note: string | null;
};
type Props = {
    businessTypes: { value: string; label: string }[];
    states: string[];
    approvalSla: string;
    reapply: Reapply | null;
};
type Fields = {
    store_name: string;
    business_type: string;
    website: string;
    ein: string;
    line1: string;
    city: string;
    state: string;
    zip: string;
    name: string;
    email: string;
    phone: string;
    password: string;
    attest: boolean;
};

/** Wholesale registration on one page. A declined store gets it filled in, without the account fields. No file upload here (ADR-028). */
export default function Apply({ businessTypes, states, approvalSla, reapply }: Props) {
    const { passwordRules } = useSession();
    const { words } = useContact();
    const box = useRef<HTMLFormElement>(null);
    const form = useThunkForm<Fields>({
        store_name: reapply?.store_name ?? '',
        business_type: reapply?.business_type ?? '',
        website: reapply?.website ?? '',
        ein: '',
        line1: reapply?.line1 ?? '',
        city: reapply?.city ?? '',
        state: reapply?.state ?? '',
        zip: reapply?.zip ?? '',
        name: '',
        email: '',
        phone: reapply?.phone ?? '',
        password: '',
        attest: false,
    });
    const text = (key: Exclude<keyof Fields, 'attest'>) => ({
        name: key,
        value: form.data[key],
        error: form.errors[key],
        onChange: (e: { target: { value: string } }) => form.setData(key, e.target.value),
    });
    const wrong = Object.keys(form.errors).length;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        void form.submit(apply, {
            // To the first box that needs a correction.
            onError: () =>
                window.setTimeout(() => box.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus()),
        });
    };

    const number = (n: number, title: string) => (
        <h2 className="text-[1.4375rem]">
            {n}. {title}
        </h2>
    );

    return (
        <div className="page-wrap pb-[60px]">
            <Head title="Wholesale registration" />
            <h1 className="mt-8">{reapply ? 'Apply again' : 'Wholesale registration'}</h1>
            <p className="lead mt-2">
                {reapply
                    ? 'Correct what changed and send it again. You keep your email and password.'
                    : `Open your store account here. It is free and takes about 3 minutes. We answer within ${approvalSla}.`}
            </p>
            {reapply?.note && (
                <Note tone="bad" className="mt-6">
                    <b>Why we could not approve it</b>
                    <p>{reapply.note}</p>
                </Note>
            )}
            <div className="split mt-6">
                <form ref={box} onSubmit={submit} className="flow-2 align-top">
                    <section className="card">
                        {number(1, 'Your store')}
                        <div className="form-grid mt-4">
                            <TextField
                                box="span-all"
                                label="Store name"
                                hint="As it is on your sign or website"
                                autoComplete="organization"
                                required
                                {...text('store_name')}
                            />
                            <TextField
                                label="Tax number (EIN)"
                                hint={
                                    reapply?.ein_last4
                                        ? `We have one that ends in ${reapply.ein_last4}. Type it only to change it.`
                                        : '9 digits, like 12-3456789'
                                }
                                inputMode="numeric"
                                autoComplete="off"
                                required={!reapply}
                                {...text('ein')}
                            />
                            <SelectField
                                label="What kind of store is it?"
                                hint="Choose the closest one"
                                required
                                {...text('business_type')}
                            >
                                <option value="">Choose one</option>
                                {businessTypes.map((b) => (
                                    <option key={b.value} value={b.value}>
                                        {b.label}
                                    </option>
                                ))}
                            </SelectField>
                            <TextField
                                box="span-all"
                                label="Website or Instagram"
                                hint="It helps us check your store faster"
                                optional
                                {...text('website')}
                            />
                            <div className="span-all">
                                <EinHelp />
                            </div>
                        </div>
                    </section>

                    <section className="card">
                        {number(2, 'Where is it?')}
                        <div className="form-grid mt-4">
                            <TextField
                                box="span-all"
                                label="Street address"
                                autoComplete="street-address"
                                required
                                {...text('line1')}
                            />
                            <TextField
                                box="span-all"
                                label="City"
                                autoComplete="address-level2"
                                required
                                {...text('city')}
                            />
                            <SelectField label="State" autoComplete="address-level1" required {...text('state')}>
                                <option value="">Choose a state</option>
                                {states.map((s) => (
                                    <option key={s}>{s}</option>
                                ))}
                            </SelectField>
                            <TextField
                                label="ZIP code"
                                inputMode="numeric"
                                autoComplete="postal-code"
                                required
                                {...text('zip')}
                            />
                        </div>
                    </section>

                    <section className="card">
                        {number(3, reapply ? 'Your phone' : 'You')}
                        <div className="form-grid mt-4">
                            {!reapply && (
                                <TextField
                                    label="First and last name"
                                    autoComplete="name"
                                    required
                                    box="at-top"
                                    {...text('name')}
                                />
                            )}
                            <TextField
                                label="Phone"
                                hint="In case we have a question"
                                type="tel"
                                optional
                                autoComplete="tel"
                                {...text('phone')}
                            />
                            {!reapply && (
                                <>
                                    <TextField
                                        box="span-all"
                                        label="Email"
                                        hint="You sign in with this email"
                                        type="email"
                                        autoComplete="email"
                                        required
                                        {...text('email')}
                                    />
                                    <div className="span-all stack gap-2">
                                        <ShowPassword>
                                            {(type) => (
                                                <TextField
                                                    label="Make a password"
                                                    hint="8 letters or numbers, or more"
                                                    type={type}
                                                    autoComplete="new-password"
                                                    passwordrules={passwordRules}
                                                    required
                                                    {...text('password')}
                                                />
                                            )}
                                        </ShowPassword>
                                    </div>
                                </>
                            )}
                        </div>
                    </section>

                    <section className="card stack gap-3">
                        <h2 className="text-[1.4375rem]">
                            4. Resale certificate <span className="font-normal text-mute">(optional)</span>
                        </h2>
                        <p>
                            It is a paper from your state that says you buy products to sell them. With it, you do not
                            pay sales tax.
                        </p>
                        <p>
                            You do not need it now. After you send this form, you can add it in your account under{' '}
                            <b>Business documents</b>.
                        </p>
                    </section>

                    <div className="all">
                        <CheckRow
                            checked={form.data.attest}
                            aria-invalid={form.errors.attest ? true : undefined}
                            onChange={(e) => form.setData('attest', e.target.checked)}
                        >
                            I buy these products to sell them in my store or salon, and what I wrote here is correct.
                        </CheckRow>
                        <ErrorText>{form.errors.attest && 'Please check this box to go on.'}</ErrorText>
                        <div role="alert">
                            {wrong > 0 && (
                                <Note tone="bad" className="mt-4">
                                    Please correct the {wrong === 1 ? 'box' : `${wrong} boxes`} marked in red above.
                                </Note>
                            )}
                        </div>
                        <Button type="submit" big full="phone" className="mt-4" disabled={form.processing}>
                            {form.processing ? 'Sending…' : 'Send my application'}
                        </Button>
                    </div>
                </form>

                <aside className="card tinted stack">
                    <h2 className="text-[1.3125rem]">What happens next</h2>
                    <HowSteps
                        steps={[
                            'You send this form.',
                            'We check your store and tax number.',
                            `We email you within ${approvalSla}.`,
                            'You sign in, see every price and order.',
                        ]}
                    />
                    {reapply ? (
                        <p className="mt-2">
                            <Link href="/account" className="font-bold text-link underline">
                                Back to my account
                            </Link>
                        </p>
                    ) : (
                        <p className="mt-2">
                            Already have an account?{' '}
                            <Link href="/login" className="font-bold text-link underline">
                                Sign in
                            </Link>
                        </p>
                    )}
                    {words && <p>Do you need help with the form? You can {words}.</p>}
                </aside>
            </div>
        </div>
    );
}
