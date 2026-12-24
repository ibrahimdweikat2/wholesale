import { Monitor, Smartphone, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { focusFirstError, PhotoButton } from '@/components/lw/admin-forms';
import { Button, ErrorText, SelectField, TextField } from '@/components/lw/kit';
import { uploadHomePicture } from '@/features/admin/adminThunks';
import type { ApiError } from '@/lib/api-error';

export type CategoryChoice = { id: number; name: string; inStore: boolean };
/** A wide picture that opens a category, as the screen and the API know it. */
export type Picture = {
    key: string;
    category_id: number;
    /** The uploaded files; the addresses to show them are in image and image_phone. */
    path: string;
    path_phone: string;
    image: string;
    image_phone: string;
    alt: string;
    on: boolean;
};
export type PictureDraft = Omit<Picture, 'category_id' | 'path' | 'path_phone' | 'image' | 'image_phone'> & {
    category_id: number | null;
    path: string | null;
    path_phone: string | null;
    image: string | null;
    image_phone: string | null;
};

const SIZES = [
    {
        size: 'computer',
        path: 'path',
        image: 'image',
        label: 'Picture for computers',
        pixels: '2576 × 880',
        Icon: Monitor,
    },
    {
        size: 'phone',
        path: 'path_phone',
        image: 'image_phone',
        label: 'Picture for phones',
        pixels: '1080 × 1350',
        Icon: Smartphone,
    },
] as const;

const complete = (d: PictureDraft): d is Picture =>
    d.category_id !== null && d.path !== null && d.path_phone !== null && d.alt.trim() !== '';

/** Add a category picture or change one. It goes to the list; the store sees it after "Save and show in the store". */
export function PictureForm({
    start,
    isNew,
    categories,
    onDone,
    onCancel,
    onRemove,
}: {
    start: PictureDraft;
    isNew: boolean;
    categories: CategoryChoice[];
    onDone: (picture: Picture) => void;
    onCancel: () => void;
    onRemove: () => void;
}) {
    const dispatch = useAppDispatch();
    const box = useRef<HTMLElement>(null);
    const title = useRef<HTMLHeadingElement>(null);
    const [draft, setDraft] = useState(start);
    const [busy, setBusy] = useState<Partial<Record<'computer' | 'phone', boolean>>>({});
    const [failed, setFailed] = useState<Partial<Record<'computer' | 'phone', string>>>({});
    const [tried, setTried] = useState(false);
    const name = categories.find((c) => c.id === start.category_id)?.name;
    const sending = Boolean(busy.computer || busy.phone);

    // It opens under the list, often below the edge of the screen.
    useEffect(() => {
        title.current?.focus({ preventScroll: true });
        const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        box.current?.scrollIntoView({ block: 'start', behavior: calm ? 'auto' : 'smooth' });
    }, []);

    // A picture can arrive while the words are being typed.
    const change = (patch: Partial<PictureDraft>) => setDraft((d) => ({ ...d, ...patch }));

    const upload = (picture: File, { size, path, image }: (typeof SIZES)[number]) => {
        setBusy((b) => ({ ...b, [size]: true }));
        setFailed((f) => ({ ...f, [size]: undefined }));
        void dispatch(uploadHomePicture({ picture, size }))
            .unwrap()
            .then(
                (file) => change({ [path]: file.path, [image]: file.url }),
                (error: ApiError) => setFailed((f) => ({ ...f, [size]: error.errors.picture ?? error.message })),
            )
            .finally(() => setBusy((b) => ({ ...b, [size]: false })));
    };

    const done = () => {
        if (complete(draft)) {
            onDone({ ...draft, alt: draft.alt.trim() });

            return;
        }
        setTried(true);
        focusFirstError(box);
    };

    return (
        <section className="card scroll-mt-6" ref={box}>
            <h2 ref={title} tabIndex={-1} className="outline-none">
                {isNew ? 'Add a category picture' : `Change the picture of ${name}`}
            </h2>
            <div className="stack mt-4 gap-6">
                <SelectField
                    label="Which category?"
                    hint="The picture opens the products of this category"
                    value={draft.category_id ?? ''}
                    error={tried && draft.category_id === null ? 'Choose a category.' : undefined}
                    onChange={(e) => change({ category_id: Number(e.target.value) || null })}
                >
                    <option value="">Choose one</option>
                    {categories.map((c) => (
                        <option key={c.id} value={c.id}>
                            {c.name}
                        </option>
                    ))}
                </SelectField>
                <div className="two-pictures">
                    {SIZES.map((s) => {
                        const src = draft[s.image];
                        const problem = failed[s.size] ?? (tried && !draft[s.path] ? 'Choose a picture.' : undefined);

                        return (
                            <div key={s.size} role="group" aria-label={s.label}>
                                <p className="font-bold">{s.label}</p>
                                <p className="text-sm text-mute" role="status">
                                    {busy[s.size] ? 'We are sending the picture…' : `${s.pixels} pixels`}
                                </p>
                                {src && <img src={src} alt="" className={s.size} />}
                                <PhotoButton
                                    label={s.label}
                                    className={src ? 'btn secondary full mt-2' : 'btn secondary drop-btn mt-2'}
                                    onPick={([file]) => upload(file, s)}
                                >
                                    <s.Icon size={src ? 22 : 30} aria-hidden />
                                    <span>{src ? 'Replace' : 'Choose a picture'}</span>
                                </PhotoButton>
                                <div className="mt-1.5" role="alert">
                                    <ErrorText>{problem}</ErrorText>
                                </div>
                            </div>
                        );
                    })}
                </div>
                <TextField
                    label="What does the picture say?"
                    hint="We read this aloud to people who cannot see the picture"
                    placeholder="Lashes. Cluster kits with bond and tools."
                    maxLength={200}
                    value={draft.alt}
                    error={tried && !draft.alt.trim() ? 'Write the words of the picture.' : undefined}
                    onChange={(e) => change({ alt: e.target.value })}
                />
                <div className="row gap-3">
                    <Button full="phone" disabled={sending} onClick={done}>
                        {isNew ? 'Put it in the list' : 'Use these changes'}
                    </Button>
                    <Button kind="secondary" full="phone" onClick={onCancel}>
                        Cancel
                    </Button>
                    {!isNew && (
                        <Button kind="quiet" icon={Trash2} full="phone" onClick={onRemove}>
                            Take this picture off
                        </Button>
                    )}
                </div>
            </div>
        </section>
    );
}
