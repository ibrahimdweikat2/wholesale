import { Camera } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button, ErrorText } from '@/components/lw/kit';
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
                <div className="card row p-4!">
                    <a href={shown} target="_blank" rel="noreferrer" aria-label="Open the photo of your check">
                        <img
                            src={shown}
                            alt="Your check"
                            className="h-[110px] w-[200px] rounded-[10px] bg-surface object-contain"
                        />
                    </a>
                    <div className="min-w-[150px] flex-1">
                        <p className="font-bold break-words">{file?.name ?? 'We have this photo'}</p>
                        <Button
                            kind="secondary"
                            className="small mt-2"
                            disabled={busy}
                            onClick={() => input.current?.click()}
                        >
                            {busy ? 'Uploading…' : 'Use another photo'}
                        </Button>
                    </div>
                </div>
            ) : (
                <button type="button" disabled={busy} onClick={() => input.current?.click()} className="drop-btn">
                    <Camera size={28} aria-hidden />
                    <b>{busy ? 'Uploading…' : 'Add a photo of your check'}</b>
                    <span>The front, with all four corners in the photo. JPG or PNG, up to {MAX_MB} MB</span>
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
                <ErrorText>{problem ?? error}</ErrorText>
            </div>
        </div>
    );
}
