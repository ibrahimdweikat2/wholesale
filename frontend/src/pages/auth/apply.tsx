import { Head } from '@/components/head';
import { LazyImage } from '@/components/lazy-image';
import { Link } from '@/components/link';
import { apply } from '@/features/auth/authThunks';
import { useSession } from '@/hooks/use-session';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { apiUrl } from '@/lib/http';
import type { CSSProperties } from 'react';
import { useRef } from 'react';
import { Logo } from '@/components/lw/logo';
import { Btn, ErrorText } from '@/components/lw/ui';
import { cn } from '@/lib/utils';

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
type Props = { businessTypes: { value: string; label: string }[]; states: string[]; approvalSla: string; reapply: Reapply | null };

/** Apply artboard: three fieldsets, certificate upload, attestation. A declined store gets it filled in, without the account fields. */
export default function Apply({ businessTypes, states, approvalSla, reapply }: Props) {
    const { theme } = useSession();
    const fileInput = useRef<HTMLInputElement>(null);
    const form = useThunkForm<{
        store_name: string;
        business_type: string;
        website: string;
        ein: string;
        certificate: File | null;
        line1: string;
        city: string;
        state: string;
        zip: string;
        name: string;
        email: string;
        phone: string;
        password: string;
        attest: boolean;
    }>({
        store_name: reapply?.store_name ?? '',
        business_type: reapply?.business_type ?? businessTypes[0]?.value ?? 'beauty_supply',
        website: reapply?.website ?? '',
        ein: '',
        certificate: null,
        line1: reapply?.line1 ?? '',
        city: reapply?.city ?? '',
        state: reapply?.state ?? 'LA',
        zip: reapply?.zip ?? '',
        name: '',
        email: '',
        phone: reapply?.phone ?? '',
        password: '',
        attest: true,
    });
    const e = form.errors;

    const submit = (ev: React.FormEvent) => {
        ev.preventDefault();
        // The certificate makes this a multipart request (src/lib/http.ts send()).
        void form.submit(apply);
    };

    const field = (key: keyof typeof form.data, label: string, props: React.InputHTMLAttributes<HTMLInputElement> = {}, className = 'flex-[1_1_240px]') => (
        <label className={cn('label', className)}>
            {label}
            <input className="field h-12" value={String(form.data[key] ?? '')} onChange={(ev) => form.setData(key, ev.target.value as never)} {...props} />
            <ErrorText message={e[key]} />
        </label>
    );

    return (
        <div className="min-h-screen bg-canvas text-ink" style={(theme?.vars ?? {}) as CSSProperties}>
            <Head title="Apply for a wholesale account" />
            <header className="border-b border-line">
                <div className="mx-auto flex max-w-[1180px] flex-wrap items-center justify-between gap-4 px-4 py-4 md:px-8">
                    <Link href="/">
                        <Logo className="h-11 md:h-[52px]" />
                    </Link>
                    {reapply ? (
                        <Link href="/account" className="text-sm font-semibold text-ink">
                            Back to your account
                        </Link>
                    ) : (
                        <span className="text-sm text-mute">
                            Already have an account?{' '}
                            <Link href="/login" className="font-semibold text-ink">
                                Sign in
                            </Link>
                        </span>
                    )}
                </div>
            </header>

            <main className="mx-auto flex max-w-[1180px] flex-wrap items-start gap-12 px-4 pt-14 pb-20 md:px-8">
                <form onSubmit={submit} className="min-w-0 flex-[999_1_560px]" noValidate>
                    <p className="mb-3 text-[13px] font-semibold tracking-[1.5px] text-mute uppercase">For stores and salons only</p>
                    <h1 className="font-display text-[48px] leading-none tracking-tight md:text-[60px]">{reapply ? 'Apply again' : 'Apply for a wholesale account'}</h1>
                    <p className="mt-4 mb-9 max-w-[560px] text-lg text-mute">
                        {reapply ? 'Check your details, correct what changed and upload a current certificate. You keep your account and password.' : 'Takes about five minutes. Keep your EIN and state resale certificate at hand.'}
                    </p>
                    {reapply?.note && (
                        <div className="-mt-4 mb-7 max-w-[560px] rounded-2xl bg-surface p-4 text-[15px]">
                            <b>Why it was declined:</b> {reapply.note}
                        </div>
                    )}

                    <div className="flex flex-col gap-7">
                        <fieldset className="rounded-[22px] border border-line p-6">
                            <legend className="px-2 text-lg font-semibold">1 · Your store</legend>
                            <div className="flex flex-wrap gap-4">
                                {field('store_name', 'Store name', { placeholder: 'Rose Beauty Supply', required: true })}
                                <label className="label flex-[1_1_240px]">
                                    Business type
                                    <select className="field h-12" value={form.data.business_type} onChange={(ev) => form.setData('business_type', ev.target.value)}>
                                        {businessTypes.map((b) => (
                                            <option key={b.value} value={b.value}>
                                                {b.label}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                {field('website', 'Website or Instagram (optional)', { placeholder: 'instagram.com/yourstore' })}
                            </div>
                        </fieldset>

                        <fieldset className="rounded-[22px] border border-line p-6">
                            <legend className="px-2 text-lg font-semibold">2 · Business documents</legend>
                            <div className="flex flex-wrap gap-4">
                                {field('ein', 'EIN (federal tax ID)', { placeholder: reapply?.ein_last4 ? `On file, ending ${reapply.ein_last4}` : '12-3456789', required: !reapply, inputMode: 'numeric' })}
                                <div className="label flex-[1_1_240px]">
                                    State resale certificate
                                    <button
                                        type="button"
                                        onClick={() => fileInput.current?.click()}
                                        className={cn(
                                            'btn flex h-24 flex-col items-center justify-center gap-1 rounded-[14px] border-[1.5px] border-dashed text-sm',
                                            form.data.certificate ? 'border-done bg-[#EAF8F2]' : 'border-[#D9D8D3] bg-white',
                                        )}
                                    >
                                        <b className="font-semibold">{form.data.certificate?.name ?? 'Upload a PDF or photo'}</b>
                                        <span className="font-normal text-mute">{form.data.certificate ? 'Uploaded · tap to replace' : 'Up to 10 MB'}</span>
                                    </button>
                                    <input
                                        ref={fileInput}
                                        type="file"
                                        className="hidden"
                                        accept=".pdf,.jpg,.jpeg,.png,.heic"
                                        aria-label="Resale certificate file"
                                        onChange={(ev) => form.setData('certificate', ev.target.files?.[0] ?? null)}
                                    />
                                    <ErrorText message={e.certificate} />
                                </div>
                            </div>
                        </fieldset>

                        <fieldset className="rounded-[22px] border border-line p-6">
                            <legend className="px-2 text-lg font-semibold">3 · Address and contact</legend>
                            <div className="flex flex-wrap gap-4">
                                {field('line1', 'Street address', { placeholder: 'Street and suite', required: true }, 'basis-full')}
                                {field('city', 'City', { placeholder: 'City', required: true })}
                                <label className="label flex-[0_1_160px]">
                                    State
                                    <select className="field h-12" value={form.data.state} onChange={(ev) => form.setData('state', ev.target.value)}>
                                        {states.map((s) => (
                                            <option key={s}>{s}</option>
                                        ))}
                                    </select>
                                </label>
                                {field('zip', 'ZIP code', { placeholder: 'ZIP', required: true, inputMode: 'numeric' }, 'flex-[0_1_140px]')}
                                {!reapply && field('name', 'Your name', { placeholder: 'First and last name', required: true, autoComplete: 'name' })}
                                {!reapply && field('email', 'Email', { type: 'email', placeholder: 'you@yourstore.example', required: true, autoComplete: 'email' })}
                                {field('phone', 'Phone (optional)', { type: 'tel', autoComplete: 'tel' })}
                                {!reapply && field('password', 'Password', { type: 'password', placeholder: 'At least 8 characters', required: true, autoComplete: 'new-password' })}
                            </div>
                        </fieldset>

                        <label className="flex items-start gap-3 text-[15px] leading-normal">
                            <input type="checkbox" checked={form.data.attest} onChange={(ev) => form.setData('attest', ev.target.checked)} className="mt-0.5 size-5" />
                            I buy for resale in my store or salon, and the documents above are mine.
                        </label>
                        <ErrorText message={e.attest} />
                        <div className="flex flex-wrap items-center gap-3">
                            <Btn type="submit" size="lg" disabled={form.processing}>
                                {form.processing ? 'Sending…' : 'Submit application'}
                            </Btn>
                            <span className="text-sm text-mute">We reply within {approvalSla}.</span>
                        </div>
                    </div>
                </form>

                <aside className="flex min-w-0 flex-[1_1_320px] flex-col gap-4">
                    <LazyImage priority src={apiUrl('/storage/products/design/mx488.jpg')} alt="Muxi Lumina bow lip gloss display" className="block aspect-[4/3] w-full rounded-[22px] object-cover" />
                    <div className="rounded-[22px] bg-mint p-6 text-[#111]">
                        <h2 className="mb-3.5 text-xl font-semibold">What you get</h2>
                        <ul className="flex list-disc flex-col gap-2.5 pl-5 text-[15px] leading-snug">
                            <li>Wholesale prices on lip gloss, lip oil, hair beads and perfume</li>
                            <li>Order by the dozen, the bottle or the carton</li>
                            <li>Pay by card, Zelle or check</li>
                            <li>Reorder past orders in two clicks</li>
                        </ul>
                    </div>
                    <div className="rounded-[22px] bg-surface p-6">
                        <h2 className="mb-3.5 text-xl font-semibold">What happens next</h2>
                        <ol className="flex list-decimal flex-col gap-2.5 pl-5 text-[15px] leading-snug">
                            <li>We check your resale certificate</li>
                            <li>You get an email when your account is approved</li>
                            <li>Prices and ordering open on your account</li>
                        </ol>
                    </div>
                </aside>
            </main>
        </div>
    );
}
