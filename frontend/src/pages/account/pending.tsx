import { Upload } from 'lucide-react';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { useContact } from '@/components/lw/contact';
import { useStoreFacts } from '@/components/lw/explain';
import { CertificateFile } from '@/components/lw/file-button';
import { Button, ButtonLink, Note, Tracker } from '@/components/lw/kit';
import { uploadDocument } from '@/features/account/accountThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';

type Props = {
    status: 'pending' | 'info_requested' | 'declined';
    /** "Thursday, December 24" */
    submittedAt: string | null;
    note: string | null;
    certificate: { name: string; status: string } | null;
    emailVerified: boolean;
    canReapply: boolean;
};

/** Where the application is, and what the store can do meanwhile. */
export default function Pending({ status, submittedAt, note, certificate, emailVerified, canReapply }: Props) {
    const upload = useThunkForm<{ certificate: File | null }>({ certificate: null });
    const { words } = useContact();
    const { sla } = useStoreFacts();
    const declined = status === 'declined';
    const asks = status === 'info_requested';

    return (
        <>
            <Head title="My application" />
            <div>
                <h1>
                    {declined
                        ? 'We could not open your account'
                        : asks
                          ? 'We need one more thing'
                          : 'We are checking your store'}
                </h1>
                <p className="lead mt-2">
                    {declined
                        ? canReapply
                            ? 'You can correct your details and send the form again. You keep your email and password.'
                            : 'The owner of your store can correct the details and send the form again.'
                        : asks
                          ? 'Please send us your resale certificate, so we can finish checking your store.'
                          : `Thank you. ${submittedAt ? `We got your application on ${submittedAt}. ` : ''}You get our answer by email within ${sla}.`}
                </p>
            </div>

            {!emailVerified && (
                <Note tone="wait">
                    <b>Please confirm your email address.</b>
                    <p>
                        Open the email we sent you and press the button in it.{' '}
                        <Link href="/verify-email" className="font-bold text-link underline">
                            The email did not come
                        </Link>
                    </p>
                </Note>
            )}
            {note && (
                <Note tone={declined ? 'bad' : 'info'}>
                    <b>{declined ? 'Why' : 'A note from our team'}</b>
                    <p>{note}</p>
                </Note>
            )}

            {asks && (
                <section className="card important">
                    <h2>Send your resale certificate</h2>
                    <form
                        className="stack mt-4 items-start"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void upload.submit(uploadDocument);
                        }}
                    >
                        <div className="w-full max-w-[560px]">
                            <CertificateFile
                                file={upload.data.certificate}
                                error={upload.errors.certificate}
                                onPick={(file) => upload.setData('certificate', file)}
                            />
                        </div>
                        <Button type="submit" full="phone" disabled={!upload.data.certificate || upload.processing}>
                            {upload.processing ? 'Sending…' : 'Send the certificate'}
                        </Button>
                    </form>
                </section>
            )}

            {!declined && (
                <section className="card">
                    <Tracker
                        at={1}
                        steps={[
                            { label: 'You sent the form', note: submittedAt ?? 'Done' },
                            { label: 'We check your store', note: asks ? 'Waiting for your paper' : 'Now' },
                            { label: 'You see prices', note: 'Then you can order' },
                        ]}
                    />
                </section>
            )}

            {canReapply && (
                <div>
                    <ButtonLink href="/apply" big full="phone">
                        Correct my details and apply again
                    </ButtonLink>
                </div>
            )}

            <section>
                <h2>{declined ? 'What else you can do' : 'While you wait'}</h2>
                <div className="grid-3 mt-4">
                    <div className="card stack gap-3">
                        <h3>Look at the products</h3>
                        <p>You can see everything except prices.</p>
                        <ButtonLink href="/catalog" kind="secondary" full className="mt-auto">
                            Look at the products
                        </ButtonLink>
                    </div>
                    {!declined && !asks && (
                        <div className="card stack gap-3">
                            <h3>{certificate ? 'Your resale certificate' : 'Add your resale certificate'}</h3>
                            <p>
                                {certificate
                                    ? `We have your file “${certificate.name}”. ${certificate.status}.`
                                    : 'With it you do not pay sales tax. It is optional.'}
                            </p>
                            <ButtonLink
                                href="/account/documents"
                                kind="secondary"
                                full
                                icon={Upload}
                                className="mt-auto"
                            >
                                {certificate ? 'See my documents' : 'Add the certificate'}
                            </ButtonLink>
                        </div>
                    )}
                    {words && (
                        <div className="card tinted stack gap-3">
                            <h3>{declined ? 'Talk to a person' : 'Something wrong in your form?'}</h3>
                            <p>You can {words}. We help you.</p>
                        </div>
                    )}
                </div>
            </section>
        </>
    );
}
