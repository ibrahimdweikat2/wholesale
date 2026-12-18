import { Camera } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ErrorText } from '@/components/lw/ui';
import { apiUrl } from '@/lib/http';

/** No HEIC, which browsers cannot show: asked for these types, an iPhone sends a JPEG. Same list as App\Services\CheckPhotos. */
const TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const MAX_MB = 10;

type Props = {
    /** The photo picked on this screen, not uploaded yet. */
    file?: File | null;
    /** URL of the photo we already have. */
    current?: string | null;
    onPick: (file: File) => void;
    error?: string;
    busy?: boolean;
};

/** Photo of a business check: pick or take it, see it, replace it. */
export function CheckPhotoField({ file = null, current = null, onPick, error, busy = false }: Props) {
    const input = useRef<HTMLInputElement>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const [problem, setProblem] = useState<string | null>(null);

    useEffect(() => {
        if (!file) {
            setPreview(null);
            return;
        }
        const url = URL.createObjectURL(file);
        setPreview(url);

        return () => URL.revokeObjectURL(url);
    }, [file]);

    const pick = (picked: File | undefined) => {
        if (!picked) {
            return;
        }
        if (!TYPES.includes(picked.type)) {
            setProblem('The check photo must be a JPG, PNG or WebP image.');
        } else if (picked.size > MAX_MB * 1024 * 1024) {
            setProblem(`The check photo must be ${MAX_MB} MB or smaller.`);
        } else {
            setProblem(null);
            onPick(picked);
        }
    };

    const shown = preview ?? (current ? apiUrl(current) : null);

    return (
        <div>
            {shown ? (
                <div className="flex flex-wrap items-center gap-4 rounded-2xl border-[1.5px] border-[#D9D8D3] bg-white p-3 text-[#111]">
                    <a href={shown} target="_blank" rel="noreferrer" className="shrink-0" aria-label="Open the check photo">
                        <img src={shown} alt="Your check" className="h-[110px] w-[200px] rounded-xl bg-[#F4F3EF] object-contain" />
                    </a>
                    <div className="min-w-[150px] flex-1 text-sm">
                        <div className="font-semibold break-all">{file?.name ?? 'Check photo received'}</div>
                        <button type="button" disabled={busy} onClick={() => input.current?.click()} className="mt-1.5 text-left font-semibold underline">
                            {busy ? 'Uploading…' : 'Use another photo'}
                        </button>
                    </div>
                </div>
            ) : (
                <button
                    type="button"
                    disabled={busy}
                    onClick={() => input.current?.click()}
                    className="btn flex min-h-[110px] w-full flex-col items-center justify-center gap-1 rounded-2xl border-[1.5px] border-dashed border-[#B9B8B2] bg-white px-4 py-4 text-center text-sm text-[#111]"
                >
                    <Camera className="size-6" aria-hidden />
                    <b className="text-[15px] font-semibold">{busy ? 'Uploading…' : 'Add a photo of your check'}</b>
                    <span className="text-[#5E5E5A]">The front, with all four corners visible. JPG or PNG, up to {MAX_MB} MB</span>
                </button>
            )}
            <input
                ref={input}
                type="file"
                accept={TYPES.join(',')}
                className="hidden"
                aria-label="Photo of your check"
                onChange={(e) => {
                    pick(e.target.files?.[0]);
                    e.target.value = ''; // picking the same file again still counts
                }}
            />
            <div className="mt-1.5" role="alert">
                <ErrorText message={problem ?? error} />
            </div>
        </div>
    );
}
