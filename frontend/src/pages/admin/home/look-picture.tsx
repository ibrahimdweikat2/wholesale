import { ImageUp } from 'lucide-react';
import { useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import allProducts from '@/assets/all-products.webp';
import { PhotoButton } from '@/components/lw/admin-forms';
import { Button, ErrorText } from '@/components/lw/kit';
import { uploadHomePicture } from '@/features/admin/adminThunks';
import type { ApiError } from '@/lib/api-error';

/** The own picture of "I want to look first"; both are null while the store shows the ready one. */
export type LookPicture = { path: string | null; image: string | null };

export const lookImage = (look: LookPicture) => look.image ?? allProducts;

/** Section 3 of Admin → Home page. A new picture shows in the store after "Save and show in the store". */
export function LookPictureSection({ look, onChange }: { look: LookPicture; onChange: (look: LookPicture) => void }) {
    const dispatch = useAppDispatch();
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState<string>();

    const upload = (picture: File) => {
        setBusy(true);
        setFailed(undefined);
        void dispatch(uploadHomePicture({ picture, size: 'look' }))
            .unwrap()
            .then(
                (file) => onChange({ path: file.path, image: file.url }),
                (error: ApiError) => setFailed(error.errors.picture ?? error.message),
            )
            .finally(() => setBusy(false));
    };

    return (
        <section className="card">
            <h2>3. Picture of all products</h2>
            <p className="mt-2 text-mute">
                Visitors see it above “I want to look first”. A press on it opens all your products.
            </p>
            <div className="look-picture mt-4">
                <img src={lookImage(look)} alt="The picture that is chosen now" />
                <div className="stack items-start gap-3">
                    <div>
                        <p className="font-bold">
                            {look.path ? 'This is your own picture.' : 'This is the ready picture from AMANA.'}
                        </p>
                        <p className="mt-1 text-sm text-mute" role="status">
                            {busy
                                ? 'We are sending the picture…'
                                : '1500 × 720 pixels. Keep the products away from the edges.'}
                        </p>
                    </div>
                    <PhotoButton label="Picture of all products" onPick={([file]) => upload(file)}>
                        <ImageUp size={22} aria-hidden />
                        <span>Choose another picture</span>
                    </PhotoButton>
                    {look.path && (
                        <Button kind="quiet" onClick={() => onChange({ path: null, image: null })}>
                            Use the ready picture again
                        </Button>
                    )}
                    <div role="alert">
                        <ErrorText>{failed}</ErrorText>
                    </div>
                </div>
            </div>
        </section>
    );
}
