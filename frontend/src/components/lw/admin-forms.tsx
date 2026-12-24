import { Camera, CircleAlert } from 'lucide-react';
import { useEffect, useMemo, useRef } from 'react';
import type { ReactNode, RefObject } from 'react';
import { LazyImage } from '@/components/lazy-image';
import { ErrorText, Note } from '@/components/lw/kit';

/** Parts that the forms of the back office share: photos, and what to do when something is missing. */

/** An address for a photo that is not uploaded yet. */
export function useFileUrl(file: File | null | undefined): string | null {
    const url = useMemo(() => (file ? URL.createObjectURL(file) : null), [file]);
    useEffect(() => () => void (url && URL.revokeObjectURL(url)), [url]);

    return url;
}

export function FilePhoto({ file, className }: { file: File; className?: string }) {
    const url = useFileUrl(file);

    return url && <img src={url} alt="" className={className} />;
}

/** A button that opens the photos of the phone or computer. */
export function PhotoButton({
    label,
    many,
    onPick,
    children,
    className = 'btn secondary',
}: {
    /** Read aloud, for example "Photos of the product". */
    label: string;
    many?: boolean;
    onPick: (files: File[]) => void;
    children: ReactNode;
    className?: string;
}) {
    const input = useRef<HTMLInputElement>(null);

    return (
        <>
            <button type="button" className={className} onClick={() => input.current?.click()}>
                {children}
            </button>
            <input
                ref={input}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                multiple={many}
                className="hidden"
                aria-label={label}
                onChange={(e) => {
                    const files = Array.from(e.target.files ?? []);
                    e.target.value = '';
                    if (files.length) {
                        onPick(files);
                    }
                }}
            />
        </>
    );
}

/** One photo: what it is now, and a button to choose another. */
export function PhotoField({
    label,
    hint,
    current,
    file,
    onPick,
    error,
    wide,
}: {
    label: string;
    hint?: ReactNode;
    current: string | null;
    file: File | null;
    onPick: (file: File) => void;
    error?: string;
    wide?: boolean;
}) {
    const url = useFileUrl(file) ?? current;
    const size = wide ? 'w-[260px] max-w-full aspect-[2.2/1]' : 'size-[120px]';

    return (
        <div role="group" aria-label={label}>
            <p className="font-bold">{label}</p>
            {hint && <p className="text-sm text-mute">{hint}</p>}
            <div className="row mt-2 gap-4">
                {url ? (
                    <LazyImage src={url} alt="" className={`${size} rounded-xl border border-line object-contain`} />
                ) : (
                    <span
                        className={`${size} grid place-items-center rounded-xl border-2 border-dashed border-control text-mute`}
                    >
                        <Camera size={28} aria-hidden />
                    </span>
                )}
                <PhotoButton label={label} onPick={([first]) => onPick(first)}>
                    <Camera size={22} aria-hidden />
                    <span>{url ? 'Choose another photo' : 'Choose a photo'}</span>
                </PhotoButton>
            </div>
            <div className="mt-1.5" role="alert">
                <ErrorText>{error}</ErrorText>
            </div>
        </div>
    );
}

/** At the top of a long form after "Save": something is missing further down. */
export function FormProblem({ show, children }: { show: boolean; children?: ReactNode }) {
    return show ? (
        <div role="alert">
            <Note tone="bad" icon={CircleAlert}>
                <b>Something is missing</b>
                <p>{children ?? 'Look at the boxes with a red text.'}</p>
            </Note>
        </div>
    ) : null;
}

/** Go to the first box that is not right. */
export function focusFirstError(box: RefObject<HTMLElement | null>): void {
    window.setTimeout(() => box.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus());
}
