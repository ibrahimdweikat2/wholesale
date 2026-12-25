import { Eye, Pencil, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Head } from '@/components/head';
import { LazyImage } from '@/components/lazy-image';
import { AdminTitle, MoveButtons, OfficeHelp } from '@/components/lw/admin';
import { FormProblem } from '@/components/lw/admin-forms';
import { Button, ButtonLink, Status, SwitchRow } from '@/components/lw/kit';
import { saveHomePage } from '@/features/admin/adminThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { cn } from '@/lib/utils';
import { lookImage, LookPictureSection } from './look-picture';
import type { LookPicture } from './look-picture';
import { PictureForm } from './picture-form';
import type { CategoryChoice, Picture, PictureDraft } from './picture-form';
import type { PosterData } from '@/types';

type PosterRow = Pick<PosterData, 'big' | 'name' | 'look' | 'kind' | 'image'> & {
    id: number;
    title: string;
    /** "Offer runs Dec 1 to Dec 31". */
    dates: string;
    on: boolean;
    /** Today is one of the days of its offer. */
    live: boolean;
    state: string;
};
type Props = {
    posters: PosterRow[];
    pictures: Picture[];
    maxPictures: number;
    postersAuto: boolean;
    picturesAuto: boolean;
    look: LookPicture;
    categories: CategoryChoice[];
};
type Form = {
    posters: { id: number; on: boolean }[];
    pictures: Picture[];
    postersAuto: boolean;
    picturesAuto: boolean;
    look: LookPicture;
};

const saved = (p: Props): Form => ({
    posters: p.posters.map(({ id, on }) => ({ id, on })),
    pictures: p.pictures,
    postersAuto: p.postersAuto,
    picturesAuto: p.picturesAuto,
    look: p.look,
});

const newPicture = (): PictureDraft => ({
    key: `new-${Date.now()}`,
    category_id: null,
    path: null,
    path_phone: null,
    image: null,
    image_phone: null,
    alt: '',
    on: true,
});

/** Changes that are not saved yet stay here while the owner makes a poster or looks at another page. */
let unsaved: Form | null = null;
/** What is being saved. The page starts over with the saved data before the answer is here, so it is not "unsaved" any more. */
let sent: Form | null = null;

function unsavedChanges(p: Props): Form | undefined {
    if (!unsaved) {
        return undefined;
    }
    const { posters, ...rest } = unsaved;
    const known = posters.map((x) => x.id);

    // A poster that was made or deleted meanwhile.
    return {
        ...rest,
        posters: [
            ...posters.filter((x) => p.posters.some((row) => row.id === x.id)),
            ...saved(p).posters.filter((x) => !known.includes(x.id)),
        ],
    };
}

function moved<T>(list: T[], at: number, by: -1 | 1): T[] {
    const next = [...list];
    [next[at], next[at + by]] = [next[at + by], next[at]];

    return next;
}

export default function HomePageEditor(props: Props) {
    const { maxPictures, categories } = props;
    const form = useThunkForm<Form>(saved(props), () => unsavedChanges(props));
    const { posters, pictures, postersAuto, picturesAuto, look } = form.data;
    /** The picture that is being added or changed, in the form under the list. */
    const [draft, setDraft] = useState<PictureDraft | null>(null);
    const err = form.errors as Record<string, string | undefined>;
    const row = (id: number) => props.posters.find((p) => p.id === id);
    const category = (id: number) => categories.find((c) => c.id === id);

    // After every change, not only on the way out: coming back shows the last data first and mounts again with the new one.
    useEffect(() => {
        unsaved = form.isDirty && form.data !== sent ? form.data : null;
    });

    const save = () => {
        const now = form.data;
        sent = now;
        void form.submit(saveHomePage, {
            keep: true,
            onError: () => {
                sent = null;
                unsaved = now;
            },
            transform: (d) => ({
                ...d,
                look: d.look.path,
                pictures: d.pictures.map(({ category_id, path, path_phone, alt, on }) => ({
                    category_id,
                    path,
                    path_phone,
                    alt,
                    on,
                })),
            }),
        });
    };
    const setPictures = (next: Picture[]) => form.setData('pictures', next);

    const on = posters.filter((p) => p.on && row(p.id)?.live).length;
    const top = posters.map((p) => ({ ...p, row: row(p.id) })).find((p) => p.on && p.row?.live)?.row;
    const showing = pictures.filter((p) => p.on && category(p.category_id)?.inStore);
    const without = categories.filter((c) => c.inStore && !pictures.some((p) => p.category_id === c.id));
    const isNew = draft !== null && !pictures.some((p) => p.key === draft.key);

    return (
        <>
            <Head title="Home page" />
            <AdminTitle
                title="Home page"
                sub="Choose what people see first: the offer posters, the category pictures and the picture of all products."
                action={
                    <ButtonLink href="/" kind="secondary" icon={Eye} full="phone">
                        See the home page
                    </ButtonLink>
                }
            />
            <FormProblem show={Object.keys(err).length > 0}>{Object.values(err)[0]}</FormProblem>
            <div className="master-detail">
                <div className="stack gap-6">
                    <section className="card">
                        <div className="row spread top">
                            <div className="min-w-0 flex-[1_1_320px]">
                                <h2>1. Offer posters</h2>
                                <p className="mt-2 text-mute">
                                    A poster shows only on the days of its offer. When no offer is on, this area goes
                                    away by itself.
                                </p>
                            </div>
                            <ButtonLink href="/admin/home-page/poster" icon={Plus} full="phone">
                                Make a poster
                            </ButtonLink>
                        </div>
                        {posters.length > 0 && (
                            <ul className="move-list mt-4">
                                {posters.map(({ id, on: shows }, i) => {
                                    const p = row(id);

                                    return p ? (
                                        <li key={id}>
                                            <span className="number-badge">{i + 1}</span>
                                            {p.image ? (
                                                <LazyImage src={p.image} alt="" className="photo" />
                                            ) : (
                                                <span className="photo" />
                                            )}
                                            <div className="move-text">
                                                <b>{p.title}</b>
                                                <span className="text-sm text-mute">{p.dates}</span>
                                                <Status tone={shows ? (p.live ? 'ok' : 'wait') : 'off'}>
                                                    {shows ? p.state : 'Off'}
                                                </Status>
                                            </div>
                                            <label className="inline-switch">
                                                <input
                                                    type="checkbox"
                                                    role="switch"
                                                    aria-label={`Show ${p.title}`}
                                                    checked={shows}
                                                    onChange={(e) =>
                                                        form.setData(
                                                            'posters',
                                                            posters.map((x) =>
                                                                x.id === id ? { ...x, on: e.target.checked } : x,
                                                            ),
                                                        )
                                                    }
                                                />
                                                <span aria-hidden>{shows ? 'On' : 'Off'}</span>
                                            </label>
                                            <div className="row nowrap gap-2">
                                                <MoveButtons
                                                    what={p.title}
                                                    first={i === 0}
                                                    last={i === posters.length - 1}
                                                    onMove={(by) => form.setData('posters', moved(posters, i, by))}
                                                />
                                                <ButtonLink
                                                    href={`/admin/home-page/poster/${id}`}
                                                    kind="secondary"
                                                    icon={Pencil}
                                                    className="ed"
                                                    aria-label={`Change ${p.title}`}
                                                >
                                                    Change
                                                </ButtonLink>
                                            </div>
                                        </li>
                                    ) : null;
                                })}
                            </ul>
                        )}
                        <p className="mt-4 font-bold" role="status">
                            {on === 0
                                ? 'No poster shows today. The home page starts with the category pictures.'
                                : on === 1
                                  ? '1 poster is on the home page.'
                                  : `${on} posters are on the home page.`}
                        </p>
                        <div className="plain mt-3">
                            <SwitchRow
                                label="Move to the next poster by itself"
                                hint="Every 6 seconds. Stores can also press the circles or swipe."
                                checked={postersAuto}
                                onChange={(auto) => form.setData('postersAuto', auto)}
                            />
                        </div>
                    </section>

                    <section className="card">
                        <div className="row spread top">
                            <div className="min-w-0 flex-[1_1_320px]">
                                <h2>2. Category pictures</h2>
                                <p className="mt-2 text-mute">
                                    They stand under the offers. When no offer is on, they come first. A press on a
                                    picture opens the products of its category.
                                </p>
                            </div>
                            <Button
                                icon={Plus}
                                full="phone"
                                disabled={pictures.length >= maxPictures}
                                onClick={() => setDraft(newPicture())}
                            >
                                Add a picture
                            </Button>
                        </div>
                        {pictures.length > 0 && (
                            <ul className="move-list wide-photos mt-4">
                                {pictures.map((p, i) => {
                                    const c = category(p.category_id);
                                    const name = c?.name ?? 'Category';

                                    return (
                                        <li key={p.key}>
                                            <span className="number-badge">{i + 1}</span>
                                            <LazyImage src={p.image} alt="" className="photo" />
                                            <div className="move-text">
                                                <b>{name}</b>
                                                <Status tone={p.on ? (c?.inStore ? 'ok' : 'wait') : 'off'}>
                                                    {!p.on
                                                        ? 'Off'
                                                        : c?.inStore
                                                          ? 'Shows now'
                                                          : 'This category is hidden now'}
                                                </Status>
                                            </div>
                                            <label className="inline-switch">
                                                <input
                                                    type="checkbox"
                                                    role="switch"
                                                    aria-label={`Show the picture of ${name}`}
                                                    checked={p.on}
                                                    onChange={(e) =>
                                                        setPictures(
                                                            pictures.map((x) =>
                                                                x === p ? { ...x, on: e.target.checked } : x,
                                                            ),
                                                        )
                                                    }
                                                />
                                                <span aria-hidden>{p.on ? 'On' : 'Off'}</span>
                                            </label>
                                            <div className="row nowrap gap-2">
                                                <MoveButtons
                                                    what={`the picture of ${name}`}
                                                    first={i === 0}
                                                    last={i === pictures.length - 1}
                                                    onMove={(by) => setPictures(moved(pictures, i, by))}
                                                />
                                                <Button
                                                    kind="secondary"
                                                    icon={Pencil}
                                                    className="ed"
                                                    aria-label={`Change the picture of ${name}`}
                                                    onClick={() => setDraft(p)}
                                                >
                                                    Change
                                                </Button>
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                        <p className="mt-4 font-bold" role="status">
                            {showing.length === 0
                                ? 'No category picture shows now.'
                                : showing.length === 1
                                  ? '1 category picture is on the home page.'
                                  : `${showing.length} category pictures are on the home page.`}
                        </p>
                        {without.length > 0 && (
                            <p className="mt-1 text-mute">
                                No picture yet: {without.map((c) => c.name).join(', ')}. People still find them under
                                “What are you looking for?”.
                            </p>
                        )}
                        {pictures.length >= maxPictures && (
                            <p className="mt-1 text-mute">
                                You have {maxPictures} pictures. Take one off first, then you can add another.
                            </p>
                        )}
                        <div className="plain mt-3">
                            <SwitchRow
                                label="Move to the next picture by itself"
                                hint="Every 6 seconds, the same as the posters"
                                checked={picturesAuto}
                                onChange={(auto) => form.setData('picturesAuto', auto)}
                            />
                        </div>
                    </section>

                    {draft && (
                        <PictureForm
                            key={draft.key}
                            start={draft}
                            isNew={isNew}
                            categories={categories}
                            onCancel={() => setDraft(null)}
                            onRemove={() => {
                                setPictures(pictures.filter((x) => x.key !== draft.key));
                                setDraft(null);
                            }}
                            onDone={(picture) => {
                                setPictures(
                                    isNew
                                        ? [picture, ...pictures]
                                        : pictures.map((x) => (x.key === picture.key ? { ...picture, on: x.on } : x)),
                                );
                                setDraft(null);
                            }}
                        />
                    )}

                    <LookPictureSection look={look} onChange={(next) => form.setData('look', next)} />

                    <div className="row gap-3">
                        <Button
                            big
                            full="phone"
                            disabled={form.processing || !form.isDirty || draft !== null}
                            onClick={save}
                        >
                            Save and show in the store
                        </Button>
                        {form.isDirty && !draft && (
                            <Button kind="quiet" full="phone" onClick={() => form.reset()}>
                                Undo my changes
                            </Button>
                        )}
                        <p className="min-w-0 flex-[1_1_240px] text-mute" role="status">
                            {draft
                                ? 'Finish the category picture above first, or press Cancel there.'
                                : form.recentlySuccessful
                                  ? 'Saved. Stores see it now.'
                                  : form.isDirty
                                    ? 'Stores do not see your changes until you press this button.'
                                    : 'You have no changes to save.'}
                        </p>
                    </div>
                </div>

                <aside className="stack gap-6">
                    <section className="card tinted">
                        <h2 className="text-[1.3125rem]!">This is how it looks</h2>
                        <p className="mt-2 text-sm text-mute">It changes while you work.</p>
                        <div className="mini-page mt-4" aria-hidden>
                            <div className="mini-header">
                                <i />
                                <i />
                                <i />
                            </div>
                            {top && (
                                <div
                                    className={cn(
                                        'mini-poster',
                                        top.look !== 'purple' && top.kind !== 'own' && top.look,
                                    )}
                                >
                                    {top.kind === 'own' ? (
                                        <span
                                            className="photo col-span-2 p-0!"
                                            style={{ backgroundImage: `url("${top.image}")` }}
                                        />
                                    ) : (
                                        <>
                                            <span>
                                                {top.big}
                                                <small>{top.name}</small>
                                            </span>
                                            <i className="photo" style={{ backgroundImage: `url("${top.image}")` }} />
                                        </>
                                    )}
                                    <em>1</em>
                                </div>
                            )}
                            {showing[0] && (
                                <div className="mini-picture">
                                    <img src={showing[0].image} alt="" />
                                    <em>2</em>
                                </div>
                            )}
                            <div className="mini-doors">
                                <span>
                                    <img src={lookImage(look)} alt="" />
                                    <em>3</em>
                                </span>
                                <i />
                                <i />
                            </div>
                            <div className="mini-tiles">
                                <i />
                                <i />
                                <i />
                                <i />
                            </div>
                        </div>
                    </section>
                    <OfficeHelp title="Which posters should I put first?">
                        <p>
                            Put the offer you want to sell most at number 1. Many people see only the first one. Three
                            or four posters are enough.
                        </p>
                    </OfficeHelp>
                    <OfficeHelp title="Why two sizes for one picture?">
                        <p>
                            A wide picture is too small to read on a phone. So phones get their own, taller picture. Put
                            all the words in the picture itself, and keep them away from the edges.
                        </p>
                    </OfficeHelp>
                    <OfficeHelp title="Why can’t I see my poster in the store?">
                        <p>
                            Check three things. The poster is On. Today is one of the days of its offer. You pressed
                            “Save and show in the store”.
                        </p>
                    </OfficeHelp>
                </aside>
            </div>
        </>
    );
}
