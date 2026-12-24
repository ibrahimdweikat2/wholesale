import { CalendarDays, ChevronLeft, ImageIcon, Monitor, Smartphone } from 'lucide-react';
import { useRef, useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { AdminTitle } from '@/components/lw/admin';
import { focusFirstError, FormProblem, PhotoButton, useFileUrl } from '@/components/lw/admin-forms';
import { Confirm } from '@/components/lw/confirm';
import { Button, ButtonLink, Choice, ErrorText, Note, SelectField, TextField } from '@/components/lw/kit';
import { Poster } from '@/components/lw/posters';
import { deletePoster, savePoster } from '@/features/admin/adminThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import type { PosterData } from '@/types';

type Words = Pick<PosterData, 'big' | 'name' | 'line' | 'button'>;
type Offer = {
    id: number;
    name: string;
    /** "Dec 1 to Dec 31". */
    dates: string;
    status: 'Active' | 'Scheduled' | 'Paused' | 'Ended';
    /** The poster we write for it. */
    draft: Words & Pick<PosterData, 'href' | 'images'>;
    buy: number | null;
};
type Props = {
    offers: Offer[];
    /** Words are null while they are the same as ours. */
    poster:
        | ({ [Word in keyof Words]: string | null } & Pick<
              PosterData,
              'kind' | 'look' | 'alt' | 'image' | 'imagePhone'
          > & {
                  id: number;
                  offer_id: number;
              })
        | null;
};

const LOOKS = [
    { id: 'purple', name: 'Main color' },
    { id: 'pink', name: 'Pink' },
    { id: 'gold', name: 'Gold' },
] as const;

/** ?offer=5 opens a new poster for that offer. */
export default function PosterForm({ offers, poster }: Props) {
    if (offers.length === 0) {
        return (
            <>
                <Head title="Make a poster" />
                <AdminTitle
                    title="Make a poster"
                    sub="A poster tells stores about an offer, so you need an offer first."
                />
                <div>
                    <ButtonLink href="/admin/offers?edit=new">Make an offer</ButtonLink>
                </div>
            </>
        );
    }

    return <PosterEditor offers={offers} poster={poster} />;
}

function PosterEditor({ offers, poster }: Props) {
    const dispatch = useAppDispatch();
    const box = useRef<HTMLFormElement>(null);
    const [deleting, setDeleting] = useState(false);
    const start = offers.find((o) => o.id === poster?.offer_id) ?? offers[0];
    const form = useThunkForm({
        id: poster?.id ?? null,
        offer_id: start.id,
        kind: poster?.kind ?? 'ready',
        look: poster?.look ?? 'purple',
        big: poster?.big ?? start.draft.big,
        name: poster?.name ?? start.draft.name,
        line: poster?.line ?? start.draft.line,
        button: poster?.button ?? start.draft.button,
        alt: poster?.alt ?? '',
        image: null as File | null,
        image_phone: null as File | null,
    });
    const d = form.data;
    const err = form.errors;
    const offer = offers.find((o) => o.id === d.offer_id)!;
    const image = useFileUrl(d.image) ?? poster?.image ?? null;
    const phone = useFileUrl(d.image_phone) ?? poster?.imagePhone ?? null;

    const preview = (picture: string | null, size: string) =>
        d.kind === 'own' && !picture ? (
            <div className="own-picture">
                <ImageIcon size={34} aria-hidden />
                <b>Your picture shows here</b>
                <span>{size}</span>
            </div>
        ) : (
            // Only to look at: its button does not work here.
            <div className="posters" inert>
                <Poster
                    first
                    poster={{
                        id: null,
                        kind: d.kind,
                        look: d.look,
                        big: d.big || offer.draft.big,
                        name: d.name || offer.draft.name,
                        line: d.line || offer.draft.line,
                        button: d.button || offer.draft.button,
                        href: offer.draft.href,
                        images: offer.draft.images,
                        buy: offer.buy,
                        image: picture,
                        imagePhone: null,
                        alt: d.alt,
                    }}
                />
            </div>
        );
    const word = (key: keyof Words, label: string, most: number, hint?: string) => (
        <TextField
            label={label}
            hint={hint}
            maxLength={most}
            placeholder={offer.draft[key]}
            value={d[key]}
            error={err[key]}
            onChange={(e) => form.setData(key, e.target.value)}
        />
    );

    return (
        <>
            <Head title={poster ? 'Change the poster' : 'Make a poster'} />
            <AdminTitle
                title={poster ? 'Change the poster' : 'Make a poster'}
                sub="Pick the offer. We write the poster for you, and you can change any part."
                action={
                    <ButtonLink href="/admin/home-page" kind="secondary" icon={ChevronLeft} full="phone">
                        Back to Home page
                    </ButtonLink>
                }
            />
            <FormProblem show={Object.keys(err).length > 0} />
            <section className="hidden desk:block">
                <h2>On a computer</h2>
                <div className="mt-4">{preview(image, '2200 × 450')}</div>
            </section>
            <div className="master-detail">
                <form
                    ref={box}
                    className="stack gap-6"
                    noValidate
                    onSubmit={(e) => {
                        e.preventDefault();
                        // The answer opens the Home page screen.
                        void form.submit(savePoster, { onError: () => focusFirstError(box) });
                    }}
                >
                    <section className="card">
                        <h2>1. Which offer is it for?</h2>
                        <div className="mt-4">
                            <SelectField
                                label="Offer"
                                value={d.offer_id}
                                error={err.offer_id}
                                onChange={(e) => {
                                    const next = offers.find((o) => o.id === Number(e.target.value))!;
                                    const { big, name, line, button } = next.draft;
                                    form.setData({ offer_id: next.id, big, name, line, button });
                                }}
                            >
                                {offers.map((o) => (
                                    <option key={o.id} value={o.id}>
                                        {o.name}
                                    </option>
                                ))}
                            </SelectField>
                        </div>
                        <div className="mt-4">
                            {offer.status === 'Paused' || offer.status === 'Ended' ? (
                                <Note tone="wait">
                                    <b>{offer.status === 'Paused' ? 'This offer is paused' : 'This offer has ended'}</b>
                                    <p>The poster shows again when you start the offer.</p>
                                </Note>
                            ) : (
                                <Note tone="ok" icon={CalendarDays}>
                                    <b>
                                        It shows {/^(until|from|with)/.test(offer.dates) ? '' : 'from '}
                                        {offer.dates}
                                    </b>
                                    <p>These are the days of the offer. The poster comes and goes by itself.</p>
                                </Note>
                            )}
                        </div>
                    </section>

                    <section className="card">
                        <h2>2. How do you want to make it?</h2>
                        <fieldset className="mt-4">
                            <legend className="sr-only">How do you want to make it?</legend>
                            <div className="grid-2 one-on-phone">
                                <Choice
                                    name="kind"
                                    title="Ready poster"
                                    hint="We use the product photos and your words"
                                    checked={d.kind === 'ready'}
                                    onChange={() => form.setData('kind', 'ready')}
                                />
                                <Choice
                                    name="kind"
                                    title="My own picture"
                                    hint="You already have a designed poster"
                                    checked={d.kind === 'own'}
                                    onChange={() => form.setData('kind', 'own')}
                                />
                            </div>
                        </fieldset>
                    </section>

                    {d.kind === 'ready' ? (
                        <section className="card">
                            <h2>3. Words and color</h2>
                            <div className="form-grid mt-4">
                                {word('big', 'Big words', 40, 'Short is better, like 20% off')}
                                {word('name', 'On what?', 80, 'The products of the offer')}
                                {word('line', 'One line under it', 140)}
                                {word('button', 'Words on the button', 40)}
                            </div>
                            <fieldset className="mt-6">
                                <legend className="mb-3 font-bold">Color</legend>
                                <div className="grid-3 color-choices">
                                    {LOOKS.map(({ id, name }) => (
                                        <label key={id} className="choice">
                                            <input
                                                type="radio"
                                                name="look"
                                                checked={d.look === id}
                                                onChange={() => form.setData('look', id)}
                                            />
                                            <b className="min-w-0 flex-1">{name}</b>
                                            <i className={`color-chip ${id}`} aria-hidden />
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                        </section>
                    ) : (
                        <section className="card">
                            <h2>3. Your picture</h2>
                            <p className="mt-2 text-mute">
                                We need two sizes, because a wide poster is too small to read on a phone.
                            </p>
                            <div className="grid-2 one-on-phone mt-4">
                                {(
                                    [
                                        ['image', 'For computers', '2200 × 450', Monitor, image],
                                        ['image_phone', 'For phones', '1080 × 1080', Smartphone, phone],
                                    ] as const
                                ).map(([key, label, size, Icon, has]) => (
                                    <div key={key}>
                                        <PhotoButton
                                            label={label}
                                            className="btn secondary drop-btn"
                                            onPick={([file]) => form.setData(key, file)}
                                        >
                                            <Icon size={30} aria-hidden />
                                            <span>
                                                {label}
                                                <span className="hint">{has ? 'Choose another picture' : size}</span>
                                            </span>
                                        </PhotoButton>
                                        <div className="mt-1.5" role="alert">
                                            <ErrorText>{err[key]}</ErrorText>
                                        </div>
                                    </div>
                                ))}
                            </div>
                            <div className="mt-4">
                                <TextField
                                    label="What does the picture say?"
                                    hint="We read this aloud to people who cannot see the picture"
                                    placeholder="20% off all hair beads until December 31"
                                    maxLength={200}
                                    value={d.alt}
                                    error={err.alt}
                                    onChange={(e) => form.setData('alt', e.target.value)}
                                />
                            </div>
                        </section>
                    )}

                    <div className="row gap-3">
                        <Button type="submit" big full="phone" disabled={form.processing}>
                            {form.processing ? 'Saving…' : 'Save the poster'}
                        </Button>
                        {poster && (
                            <Confirm
                                kind="quiet"
                                full="phone"
                                question="The poster goes away. The offer itself stays."
                                yes="Delete the poster"
                                disabled={deleting}
                                onYes={() => {
                                    setDeleting(true);
                                    void dispatch(deletePoster(poster.id)).finally(() => setDeleting(false));
                                }}
                            >
                                Delete this poster
                            </Confirm>
                        )}
                        <p className="min-w-0 flex-[1_1_240px] text-mute">
                            Then choose its place on the Home page screen.
                        </p>
                    </div>
                </form>
                <aside className="stack order-first gap-3 desk:order-none">
                    <h2 className="text-[1.3125rem]!">On a phone</h2>
                    {preview(phone, '1080 × 1080')}
                </aside>
            </div>
        </>
    );
}
