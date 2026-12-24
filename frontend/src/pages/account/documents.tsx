import { Eye, Upload } from 'lucide-react';
import { useState } from 'react';
import { Head } from '@/components/head';
import { useContact } from '@/components/lw/contact';
import { CertificateHelp } from '@/components/lw/explain';
import { CertificateFile } from '@/components/lw/file-button';
import { Button, SelectField, Status, TextField } from '@/components/lw/kit';
import type { Tone } from '@/components/lw/kit';
import { uploadDocument } from '@/features/account/accountThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';

type Doc = {
    id: number;
    name: string;
    status: 'pending_review' | 'accepted' | 'rejected' | 'expired';
    statusLabel: string;
    current: boolean;
    /** "June 30, 2027" */
    expires: string | null;
    uploaded: string;
    url: string;
};
type Props = { documents: Doc[]; states: string[]; einLast4: string | null; einAccepted: boolean };

const TONE: Record<Doc['status'], Tone> = { pending_review: 'wait', accepted: 'ok', rejected: 'bad', expired: 'bad' };

export default function Documents({ documents, states, einLast4, einAccepted }: Props) {
    const { words } = useContact();
    // The certificate that counts now, else the newest one.
    const main = documents.find((d) => d.current) ?? documents[0];
    const others = documents.filter((d) => d !== main);
    const [adding, setAdding] = useState(false);
    const form = useThunkForm<{ certificate: File | null; issuing_state: string; expires_at: string }>({
        certificate: null,
        issuing_state: '',
        expires_at: '',
    });
    const label = (d: Doc) => (
        <Status tone={!d.current && d.status === 'accepted' ? 'bad' : TONE[d.status]}>
            {!d.current && d.status === 'accepted' ? 'Expired' : d.statusLabel}
        </Status>
    );

    return (
        <>
            <Head title="Business documents" />
            <h1>Business documents</h1>
            <p className="lead">Your papers stay private. Only our team can open them.</p>

            <div className="flow-2 align-top">
                <section className="card stack">
                    <div className="row spread">
                        <h2>Resale certificate</h2>
                        {main && label(main)}
                    </div>
                    {!main ? (
                        <p>We have no certificate from you. It is optional: with it, you do not pay sales tax.</p>
                    ) : main.current ? (
                        <p>
                            You do not pay sales tax.{' '}
                            {main.expires && (
                                <>
                                    This paper is good until <b>{main.expires}</b>. We email you 30 days before it ends.
                                </>
                            )}
                        </p>
                    ) : main.status === 'pending_review' ? (
                        <p>
                            You sent it on {main.uploaded}. We are checking it. Until then sales tax can be added to an
                            order.
                        </p>
                    ) : (
                        <p>
                            {main.status === 'rejected'
                                ? 'We could not accept this paper. Please send another photo or a new certificate.'
                                : 'This paper is too old. Please send a new one, so you do not pay sales tax.'}
                        </p>
                    )}
                    <div className="row gap-3">
                        {main && (
                            <a href={main.url} target="_blank" rel="noreferrer" className="btn secondary">
                                <Eye size={22} aria-hidden />
                                <span>See the file</span>
                            </a>
                        )}
                        {main && !adding && (
                            <Button kind="secondary" icon={Upload} onClick={() => setAdding(true)}>
                                Upload a new one
                            </Button>
                        )}
                    </div>
                    {(!main || adding) && (
                        <form
                            className="stack gap-6"
                            onSubmit={(e) => {
                                e.preventDefault();
                                void form.submit(uploadDocument, {
                                    onSuccess: () => {
                                        form.reset();
                                        setAdding(false);
                                    },
                                });
                            }}
                        >
                            <CertificateFile
                                file={form.data.certificate}
                                error={form.errors.certificate}
                                onPick={(file) => form.setData('certificate', file)}
                            />
                            <div className="form-grid">
                                <SelectField
                                    label="Which state is it from?"
                                    optional
                                    value={form.data.issuing_state}
                                    error={form.errors.issuing_state}
                                    onChange={(e) => form.setData('issuing_state', e.target.value)}
                                >
                                    <option value="">Choose a state</option>
                                    {states.map((s) => (
                                        <option key={s}>{s}</option>
                                    ))}
                                </SelectField>
                                <TextField
                                    label="Good until"
                                    optional
                                    type="date"
                                    value={form.data.expires_at}
                                    error={form.errors.expires_at}
                                    onChange={(e) => form.setData('expires_at', e.target.value)}
                                />
                            </div>
                            <div className="row gap-3">
                                <Button type="submit" disabled={!form.data.certificate || form.processing}>
                                    {form.processing ? 'Sending…' : 'Send the certificate'}
                                </Button>
                                {adding && (
                                    <Button kind="quiet" onClick={() => setAdding(false)}>
                                        Cancel
                                    </Button>
                                )}
                            </div>
                        </form>
                    )}
                </section>

                <section className="card stack">
                    <div className="row spread">
                        <h2>Tax number (EIN)</h2>
                        {einLast4 && (
                            <Status tone={einAccepted ? 'ok' : 'wait'}>
                                {einAccepted ? 'Accepted' : 'We are checking it'}
                            </Status>
                        )}
                    </div>
                    <p>
                        {einLast4
                            ? `Ends in ${einLast4}. We never show the full number.`
                            : 'We have no tax number from you.'}
                    </p>
                    {words && <p className="text-mute">To change it, {words}. We check a new number again.</p>}
                </section>
            </div>

            {others.length > 0 && (
                <section>
                    <h2>Other files you sent</h2>
                    <ul className="stack mt-4 gap-3">
                        {others.map((d) => (
                            <li key={d.id} className="card row spread py-4!">
                                <div className="min-w-0">
                                    <a
                                        href={d.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="font-bold break-words underline"
                                    >
                                        {d.name}
                                    </a>
                                    <p className="text-sm text-mute">Sent on {d.uploaded}</p>
                                </div>
                                {label(d)}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <CertificateHelp open={!main} white />
        </>
    );
}
