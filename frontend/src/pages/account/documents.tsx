import { Head } from '@/components/head';
import { uploadDocument } from '@/features/account/accountThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { FileText } from 'lucide-react';
import { useRef } from 'react';
import { Btn, ErrorText, Pill } from '@/components/lw/ui';

type Doc = { id: number; name: string; status: string; current: boolean; expires: string | null; uploaded: string; url: string };

export default function Documents({ documents, states }: { documents: Doc[]; states: string[] }) {
    const file = useRef<HTMLInputElement>(null);
    const form = useThunkForm<{ certificate: File | null; issuing_state: string; expires_at: string }>({ certificate: null, issuing_state: '', expires_at: '' });

    return (
        <>
            <Head title="Business documents" />
            <h1 className="font-display text-[44px] leading-none tracking-tight md:text-[52px]">Business documents</h1>
            <p className="mt-2 max-w-[600px] text-[15px] text-mute">Optional. With a state resale certificate on file your orders are tax-exempt. Upload a new one before it expires.</p>

            <div className="mt-6 flex flex-col gap-2.5">
                {documents.map((d) => (
                    <div key={d.id} className="flex flex-wrap items-center gap-3.5 rounded-[18px] border border-line p-4">
                        <FileText className="size-8 shrink-0" aria-hidden />
                        <div className="min-w-0 flex-1">
                            <div className="text-[15px] font-semibold">{d.name}</div>
                            <div className="text-[13px] text-mute">
                                Uploaded {d.uploaded}
                                {d.expires ? ` · expires ${d.expires}` : ''}
                            </div>
                        </div>
                        <Pill color={d.current ? '#CDEFE3' : d.status === 'Waiting for review' ? '#F6EBB5' : '#E6E6E2'}>{d.current ? 'Current' : d.status}</Pill>
                        <a href={d.url} target="_blank" rel="noreferrer" className="text-sm font-semibold underline">
                            Open file
                        </a>
                    </div>
                ))}
                {documents.length === 0 && <div className="rounded-[18px] bg-surface p-6 text-mute">No documents yet.</div>}
            </div>

            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    void form.submit(uploadDocument, { onSuccess: () => form.reset() });
                }}
                className="mt-6 grid max-w-[640px] gap-3 rounded-[22px] bg-surface p-5 sm:grid-cols-2"
            >
                <h2 className="text-lg font-semibold sm:col-span-2">Upload a resale certificate</h2>
                <div className="sm:col-span-2">
                    <button type="button" onClick={() => file.current?.click()} className="btn flex h-24 w-full flex-col items-center justify-center rounded-[14px] border-[1.5px] border-dashed border-[#D9D8D3] bg-white text-sm">
                        <b>{form.data.certificate?.name ?? 'Choose a PDF or photo'}</b>
                        <span className="text-mute">Up to 10 MB</span>
                    </button>
                    <input ref={file} type="file" className="hidden" accept=".pdf,.jpg,.jpeg,.png,.heic" aria-label="Certificate file" onChange={(e) => form.setData('certificate', e.target.files?.[0] ?? null)} />
                    <ErrorText message={form.errors.certificate} />
                </div>
                <label className="label">
                    Issuing state
                    <select className="field" value={form.data.issuing_state} onChange={(e) => form.setData('issuing_state', e.target.value)}>
                        <option value="">Choose</option>
                        {states.map((s) => (
                            <option key={s}>{s}</option>
                        ))}
                    </select>
                </label>
                <label className="label">
                    Expires on
                    <input className="field" type="date" value={form.data.expires_at} onChange={(e) => form.setData('expires_at', e.target.value)} />
                    <ErrorText message={form.errors.expires_at} />
                </label>
                <div>
                    <Btn type="submit" disabled={!form.data.certificate || form.processing}>
                        Upload
                    </Btn>
                </div>
            </form>
        </>
    );
}
