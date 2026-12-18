import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { uploadDocument } from '@/features/account/accountThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { useRef } from 'react';
import { Btn, ErrorText } from '@/components/lw/ui';
import { cn } from '@/lib/utils';

type Props = {
    status: 'pending' | 'info_requested' | 'declined';
    statusLabel: string;
    submittedAt: string | null;
    note: string | null;
    certificate: { name: string; status: string } | null;
    emailVerified: boolean;
    canReapply: boolean;
};

/** Application status (Apply artboard, "Application received" state). */
export default function Pending({ status, submittedAt, note, certificate, emailVerified, canReapply }: Props) {
    const file = useRef<HTMLInputElement>(null);
    const upload = useThunkForm<{ certificate: File | null }>({ certificate: null });

    const steps = [
        { name: 'Submitted', state: 'Done', color: '#CDEFE3' },
        {
            name: status === 'info_requested' ? 'We need a document' : status === 'declined' ? 'Not approved' : 'Verifying your store',
            state: status === 'declined' ? 'Declined' : status === 'info_requested' ? 'Action needed' : 'In progress',
            color: status === 'declined' ? '#E6E6E2' : status === 'info_requested' ? '#FCDCC5' : '#F6EBB5',
        },
        { name: 'Account approved', state: 'Next', color: '' },
    ];

    return (
        <>
            <Head title="Your application" />
            <h1 className="font-display text-[44px] leading-none tracking-tight md:text-[52px]">
                {status === 'declined' ? 'About your application' : 'Application received'}
            </h1>
            <p className="mt-3 max-w-[560px] text-[17px] text-mute">
                {status === 'declined'
                    ? `We could not approve your wholesale account this time.${canReapply ? ' You can correct your details and apply again.' : ''}`
                    : 'We are checking your store. You will get an email once it is approved, and prices and ordering open on your account.'}
                {submittedAt && ` Sent ${submittedAt}.`}
            </p>

            {!emailVerified && (
                <div className="mt-5 rounded-2xl bg-butter px-4 py-3 text-sm text-[#111]">
                    Please confirm your email address. <Link href="/email/verify" className="font-semibold underline">Resend the link</Link>
                </div>
            )}

            <div className="mt-7 flex max-w-[480px] flex-col gap-2.5">
                {steps.map((s) => (
                    <div key={s.name} className={cn('flex items-center gap-3.5 rounded-2xl px-4 py-3.5 text-[15px]', s.color ? 'text-[#111]' : 'border border-dashed border-[#D9D8D3] text-mute')} style={s.color ? { background: s.color } : undefined}>
                        <b className="font-semibold">{s.name}</b>
                        <span className="ml-auto">{s.state}</span>
                    </div>
                ))}
            </div>

            {note && (
                <div className="mt-6 max-w-[560px] rounded-2xl bg-surface p-4 text-[15px]">
                    <b>Note from our team:</b> {note}
                </div>
            )}

            {status === 'info_requested' && (
                <form
                    className="mt-6 flex max-w-[560px] flex-col gap-3 rounded-[22px] border border-line p-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void upload.submit(uploadDocument);
                    }}
                >
                    <h2 className="text-lg font-semibold">Upload your resale certificate</h2>
                    <button type="button" onClick={() => file.current?.click()} className="btn flex h-24 flex-col items-center justify-center rounded-[14px] border-[1.5px] border-dashed border-[#D9D8D3] text-sm">
                        <b>{upload.data.certificate?.name ?? 'Choose a PDF or photo'}</b>
                        <span className="text-mute">Up to 10 MB</span>
                    </button>
                    <input ref={file} type="file" className="hidden" accept=".pdf,.jpg,.jpeg,.png,.heic" aria-label="Certificate file" onChange={(e) => upload.setData('certificate', e.target.files?.[0] ?? null)} />
                    <ErrorText message={upload.errors.certificate} />
                    <div>
                        <Btn type="submit" disabled={!upload.data.certificate || upload.processing}>
                            Send document
                        </Btn>
                    </div>
                </form>
            )}

            {certificate && status !== 'info_requested' && (
                <p className="mt-6 text-sm text-mute">
                    Certificate on file: {certificate.name} · {certificate.status}
                </p>
            )}

            <div className="mt-8 flex flex-wrap gap-3">
                {canReapply && (
                    <Link href="/apply" className="btn inline-flex h-[50px] items-center rounded-full bg-ink px-6 text-[15px] font-semibold text-canvas">
                        Apply again
                    </Link>
                )}
                <Link href="/catalog" className={cn('btn inline-flex h-[50px] items-center rounded-full px-6 text-[15px]', canReapply ? 'border border-ink font-medium' : 'bg-ink font-semibold text-canvas')}>
                    Browse the catalog
                </Link>
            </div>
        </>
    );
}
