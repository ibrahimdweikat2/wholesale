import { Upload } from 'lucide-react';
import { useRef } from 'react';
import { ErrorText } from '@/components/lw/kit';

/** Pick a certificate: a photo or a PDF. Same list as the API (Account\DocumentController). */
export function CertificateFile({
    file,
    onPick,
    error,
}: {
    file: File | null;
    onPick: (file: File | null) => void;
    error?: string;
}) {
    const input = useRef<HTMLInputElement>(null);

    return (
        <div>
            <button type="button" className="btn secondary drop-btn" onClick={() => input.current?.click()}>
                <Upload size={28} aria-hidden />
                <span className="max-w-full break-words">
                    {file ? file.name : 'Choose a photo or PDF'}
                    <span className="hint">{file ? 'Press to choose another file' : 'Up to 10 MB'}</span>
                </span>
            </button>
            <input
                ref={input}
                type="file"
                accept=".pdf,.jpg,.jpeg,.png,.heic"
                className="hidden"
                aria-label="Photo or PDF of your resale certificate"
                onChange={(e) => {
                    const picked = e.target.files?.[0];
                    e.target.value = '';
                    if (picked) {
                        onPick(picked);
                    }
                }}
            />
            <div className="mt-1.5" role="alert">
                <ErrorText>{error}</ErrorText>
            </div>
        </div>
    );
}
