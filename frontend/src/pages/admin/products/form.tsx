import { Camera, Check, Plus, X } from 'lucide-react';
import { useRef } from 'react';
import type { ReactNode } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { LazyImage } from '@/components/lazy-image';
import { AdminTitle, BackLink } from '@/components/lw/admin';
import { FilePhoto, focusFirstError, FormProblem, PhotoButton, useFileUrl } from '@/components/lw/admin-forms';
import { Confirm } from '@/components/lw/confirm';
import {
    Button,
    CheckRow,
    ErrorText,
    Help,
    Note,
    SelectField,
    SwitchRow,
    TextArea,
    TextField,
} from '@/components/lw/kit';
import { archiveProduct, createProduct, updateProduct } from '@/features/admin/adminThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { money, parseMoney } from '@/lib/money';
import { upper } from '@/lib/store-text';

type Unit = {
    type: 'single' | 'display' | 'carton';
    enabled: boolean;
    label: string;
    base_qty: number;
    price: string;
    order_step: number;
    min_qty: number;
    one_variant_per_unit: boolean;
};
type Variant = {
    id?: number;
    name: string;
    hex: string | null;
    stock: number;
    stock_was?: number;
    reserved?: number;
    active: boolean;
};
type Pair = { k: string; v: string };
type Product = {
    id: number;
    name: string;
    item_number: string;
    brand_id: number;
    category_id: number;
    description: string | null;
    base_unit: string;
    status: 'active' | 'draft' | 'archived';
    ground_only: boolean;
    show_new: boolean;
    low_stock_threshold: number;
    variant_label: string | null;
    specs: Pair[];
    packaging: Pair[];
    media: { id: number; url: string }[];
    variants: Variant[];
};
type Props = {
    product: Product | null;
    units: Unit[];
    brands: { id: number; name: string }[];
    categories: { id: number; name: string; dozenMode: 'off' | 'whole' | 'each' }[];
    baseUnits: string[];
};

const COLORS: [string, string][] = [
    ['Clear', '#EEF2F5'],
    ['White', '#FFFFFF'],
    ['Black', '#1B1B1B'],
    ['Pink', '#F7A8C4'],
    ['Hot pink', '#F2477E'],
    ['Red', '#C81E2B'],
    ['Orange', '#F28C28'],
    ['Yellow', '#F6C445'],
    ['Lime', '#A8D94B'],
    ['Green', '#2E9E5B'],
    ['Turquoise', '#3CC6C0'],
    ['Blue', '#2F6FD6'],
    ['Purple', '#8E3DB8'],
    ['Gold', '#C9A13B'],
    ['Silver', '#B9BEC4'],
];
const knownColor = (name: string) => COLORS.find(([n]) => n.toLowerCase() === name.trim().toLowerCase())?.[1];

/** A product without colors keeps its stock under this name. */
const ONE_COLOR = 'Default';

const many = (word: string) => (word === 'dozen' ? 'dozen' : `${word}s`);
const whole = (text: string) => Math.max(0, Math.floor(Number(text) || 0));

export default function ProductForm({ product, units, brands, categories, baseUnits }: Props) {
    const dispatch = useAppDispatch();
    const box = useRef<HTMLFormElement>(null);
    const form = useThunkForm({
        name: product?.name ?? '',
        item_number: product?.item_number ?? '',
        brand_id: product?.brand_id ?? brands[0]?.id,
        category_id: product?.category_id ?? categories[0]?.id,
        description: product?.description ?? '',
        base_unit: product?.base_unit ?? 'piece',
        ground_only: product?.ground_only ?? false,
        show_new: product?.show_new ?? true,
        low_stock_threshold: product?.low_stock_threshold ?? 0,
        variant_label: product?.variant_label ?? '',
        specs: product?.specs ?? ([] as Pair[]),
        packaging: product?.packaging ?? ([] as Pair[]),
        units,
        // stock_was: the stock when the form opened. The API applies the difference, so units that ship meanwhile stay shipped.
        variants:
            product?.variants.map((v) => ({ ...v, stock_was: v.stock })) ??
            ([{ name: ONE_COLOR, hex: null, stock: 0, active: true }] as Variant[]),
        media_order: product?.media.map((m) => m.id) ?? [],
        photos: [] as File[],
    });
    const d = form.data;
    const err = form.errors as Record<string, string | undefined>;
    const photos = d.media_order.flatMap((id) => product?.media.find((m) => m.id === id) ?? []);
    const newCover = useFileUrl(photos.length ? null : d.photos[0]);

    // Sold by the dozen: "whole" is one price for 12 (lip gloss), "each" is a price per pack, 12 at a time (hair beads).
    const mode = categories.find((c) => c.id === d.category_id)?.dozenMode ?? 'off';
    const byDozen = mode !== 'off';
    const one = d.base_unit;
    // Stock is written and shown in dozens here, and kept in pieces, so nothing is lost or rounded.
    const lot = byDozen ? 12 : 1;
    const counted = byDozen ? 'dozen' : many(one);
    const loose = (n: number) => (n % lot ? ` and ${n % lot} ${n % lot === 1 ? one : many(one)}` : '');
    const inLots = (n: number) => `${Math.floor(n / lot)} ${counted}${loose(n)}`;
    // Twelve are one dozen already in those categories, so "dozen" is not a choice there.
    const oneChoices = (m: string) => baseUnits.filter((u) => m === 'off' || u !== 'dozen');

    const setUnit = (i: number, patch: Partial<Unit>) =>
        form.setData((prev) => ({ ...prev, units: prev.units.map((u, j) => (j === i ? { ...u, ...patch } : u)) }));
    const setVariant = (i: number, patch: Partial<Variant>) =>
        form.setData((prev) => ({
            ...prev,
            variants: prev.variants.map((v, j) => (j === i ? { ...v, ...patch } : v)),
        }));
    const setOne = (next: string) =>
        form.setData((prev) => ({
            ...prev,
            base_unit: next,
            // The name on the order follows the word while nobody typed another one ("Pack" → "Bottle").
            units: prev.units.map((u) =>
                u.type === 'single' && u.label === upper(prev.base_unit) ? { ...u, label: upper(next) } : u,
            ),
        }));
    const setCategory = (id: number) => {
        const next = categories.find((c) => c.id === id)?.dozenMode ?? 'off';
        form.setData('category_id', id);
        if (!oneChoices(next).includes(one)) {
            setOne('pack');
        }
    };

    // One row without a dot, like "100 ml", is just the product.
    const hasColors = d.variants.length > 1 || (d.variants[0].name !== ONE_COLOR && d.variants[0].hex !== null);
    const addColor = () => {
        const next = COLORS.find(([n]) => !d.variants.some((v) => v.name.toLowerCase() === n.toLowerCase())) ?? [
            '',
            '#FFFFFF',
        ];
        const row = { name: next[0], hex: next[1], stock: 0, active: true };
        // The first color takes over the stock that the product already has.
        form.setData(
            'variants',
            hasColors ? [...d.variants, row] : [{ ...d.variants[0], name: next[0], hex: next[1] }],
        );
    };

    const single = d.units.findIndex((u) => u.type === 'single');
    const singlePrice = parseMoney(d.units[single]?.price ?? '');
    const live = product?.status === 'active';

    const submit = (status: 'active' | 'draft') => {
        const options = { onError: () => focusFirstError(box) };
        // New photos make this a multipart request (src/lib/http.ts send()).
        if (product) {
            void form.submit(updateProduct, { ...options, transform: (data) => ({ ...data, status, id: product.id }) });
        } else {
            void form.submit(createProduct, { ...options, transform: (data) => ({ ...data, status }) });
        }
    };

    const stockProblem = Object.entries(err).find(([k]) => k.startsWith('variants'))?.[1];
    const photoProblem = Object.entries(err).find(([k]) => k === 'photos' || k.startsWith('photos.'))?.[1];

    return (
        <>
            <Head title={product ? product.name : 'Add a product'} />
            <div>
                <BackLink href="/admin/products">Back to the products</BackLink>
                <AdminTitle
                    title={product ? product.name : 'Add a product'}
                    sub={
                        live
                            ? 'This product is in the store. Stores see your changes right after you save.'
                            : product
                              ? 'Stores do not see this product now.'
                              : 'Four short parts. Nothing shows in the store until you press the last button.'
                    }
                />
            </div>
            <FormProblem show={Object.keys(err).length > 0}>{err.units ?? stockProblem ?? photoProblem}</FormProblem>

            <div className="master-detail">
                <form ref={box} className="stack gap-6" noValidate onSubmit={(e) => e.preventDefault()}>
                    <section className="card">
                        <h2>1. What is it?</h2>
                        <div className="form-grid mt-4">
                            <TextField
                                box="span-all"
                                label="Name"
                                hint="What stores read"
                                value={d.name}
                                maxLength={160}
                                error={err.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                            />
                            <TextField
                                label="Item number"
                                hint="Printed on the box"
                                value={d.item_number}
                                maxLength={60}
                                autoComplete="off"
                                error={err.item_number}
                                onChange={(e) => form.setData('item_number', e.target.value)}
                            />
                            <SelectField
                                label="Brand"
                                hint="Who makes it"
                                value={d.brand_id}
                                error={err.brand_id}
                                onChange={(e) => form.setData('brand_id', Number(e.target.value))}
                            >
                                {brands.map((b) => (
                                    <option key={b.id} value={b.id}>
                                        {b.name}
                                    </option>
                                ))}
                            </SelectField>
                            <SelectField
                                label="Category"
                                hint="Where people find it"
                                value={d.category_id}
                                error={err.category_id}
                                onChange={(e) => setCategory(Number(e.target.value))}
                            >
                                {categories.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </SelectField>
                            <SelectField
                                label="What do you call one of it?"
                                hint="Stores read it next to the price"
                                value={one}
                                error={err.base_unit}
                                onChange={(e) => setOne(e.target.value)}
                            >
                                {oneChoices(mode).map((u) => (
                                    <option key={u} value={u}>
                                        One {u}
                                    </option>
                                ))}
                            </SelectField>
                            <TextArea
                                box="span-all"
                                label="Description"
                                hint="Two or three short sentences"
                                optional
                                rows={4}
                                maxLength={3000}
                                value={d.description}
                                error={err.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                            />
                        </div>
                    </section>

                    <section className="card">
                        <h2>2. Photos</h2>
                        <p className="text-mute">The first photo is the main one. Square photos look best.</p>
                        <ul className="row top mt-4 gap-3">
                            {photos.map((m, i) => (
                                <PhotoTile
                                    key={m.id}
                                    main={i === 0}
                                    n={i + 1}
                                    onRemove={() =>
                                        form.setData(
                                            'media_order',
                                            d.media_order.filter((id) => id !== m.id),
                                        )
                                    }
                                    onMain={() =>
                                        form.setData('media_order', [
                                            m.id,
                                            ...d.media_order.filter((id) => id !== m.id),
                                        ])
                                    }
                                >
                                    <LazyImage
                                        src={m.url}
                                        alt={`Photo ${i + 1}`}
                                        className="size-full object-contain"
                                    />
                                </PhotoTile>
                            ))}
                            {d.photos.map((f, i) => (
                                <PhotoTile
                                    key={`${f.name}-${f.lastModified}-${i}`}
                                    main={photos.length === 0 && i === 0}
                                    n={photos.length + i + 1}
                                    note="Not saved yet"
                                    onRemove={() =>
                                        form.setData(
                                            'photos',
                                            d.photos.filter((_, j) => j !== i),
                                        )
                                    }
                                >
                                    <FilePhoto file={f} className="size-full object-contain" />
                                </PhotoTile>
                            ))}
                            <li>
                                <PhotoButton
                                    label="Photos of the product"
                                    many
                                    className="btn secondary h-[120px] w-[150px] flex-col"
                                    onPick={(files) => form.setData('photos', [...d.photos, ...files])}
                                >
                                    <Camera size={28} aria-hidden />
                                    <span>Add photos</span>
                                </PhotoButton>
                            </li>
                        </ul>
                        <div className="mt-2" role="alert">
                            <ErrorText>{photoProblem}</ErrorText>
                        </div>
                    </section>

                    <section className="card">
                        <h2>3. How do you sell it, and for how much?</h2>
                        {byDozen ? (
                            <>
                                <p className="text-mute">
                                    {mode === 'whole'
                                        ? `This category is sold by the dozen only. One price covers the 12 ${many(one)}.`
                                        : `This category is sold by the dozen only: stores take 12 ${many(one)} of a color at a time.`}
                                </p>
                                <div className="mt-4 max-w-[320px]">
                                    <PriceField
                                        label={mode === 'whole' ? 'Price of 1 dozen' : `Price of 1 ${one}`}
                                        value={d.units[single].price}
                                        error={err[`units.${single}.price`]}
                                        onChange={(price) => setUnit(single, { price })}
                                    />
                                </div>
                                {!!singlePrice && (
                                    <p className="mt-3">
                                        {mode === 'whole' ? (
                                            <>
                                                That is <b>{money(Math.round(singlePrice / 12))}</b> for each {one}.
                                            </>
                                        ) : (
                                            <>
                                                Stores see <b>{money(singlePrice * 12)} a dozen</b>.
                                            </>
                                        )}
                                    </p>
                                )}
                            </>
                        ) : (
                            <>
                                <p className="text-mute">Turn on every way you sell it. Prices are in US dollars.</p>
                                <div className="mt-2">
                                    {d.units.map((u, i) => {
                                        const word =
                                            u.type === 'single' ? one : u.type === 'display' ? 'display' : 'carton';

                                        return (
                                            <div key={u.type} className="border-t border-line pb-3 first:border-t-0">
                                                <SwitchRow
                                                    label={`By the ${word}`}
                                                    hint={
                                                        u.type === 'single'
                                                            ? `The smallest a store can buy: ${u.base_qty} ${u.base_qty === 1 ? one : many(one)}`
                                                            : `${u.type === 'display' ? 'A box that is ready for the shelf' : 'A full carton from the warehouse'}, ${u.base_qty} ${many(one)}`
                                                    }
                                                    checked={u.enabled}
                                                    onChange={(enabled) => setUnit(i, { enabled })}
                                                />
                                                {u.enabled && (
                                                    <div className="form-grid">
                                                        <PriceField
                                                            label={`Price of 1 ${word}`}
                                                            value={u.price}
                                                            error={err[`units.${i}.price`]}
                                                            onChange={(price) => setUnit(i, { price })}
                                                        />
                                                        {u.type !== 'single' && (
                                                            <TextField
                                                                label={`${upper(many(one))} inside`}
                                                                type="number"
                                                                min={1}
                                                                value={u.base_qty}
                                                                error={err[`units.${i}.base_qty`]}
                                                                onChange={(e) => {
                                                                    const base_qty = Math.max(1, whole(e.target.value));
                                                                    setUnit(i, {
                                                                        base_qty,
                                                                        // "Display of 12" follows the number.
                                                                        label: u.label.replace(
                                                                            /(Display of )\d+$/,
                                                                            `$1${base_qty}`,
                                                                        ),
                                                                    });
                                                                }}
                                                            />
                                                        )}
                                                    </div>
                                                )}
                                                {u.enabled && u.type !== 'single' && d.units[single].enabled && (
                                                    <Compare
                                                        word={word}
                                                        one={one}
                                                        price={parseMoney(u.price)}
                                                        pieces={u.base_qty}
                                                        single={singlePrice && singlePrice / d.units[single].base_qty}
                                                    />
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                                <div role="alert">
                                    <ErrorText>{err.units}</ErrorText>
                                </div>
                            </>
                        )}
                    </section>

                    <section className="card">
                        <h2>4. How many do you have?</h2>
                        {!hasColors ? (
                            <div className="form-grid mt-4">
                                <TextField
                                    label={`How many ${counted} are in the warehouse?`}
                                    hint={
                                        d.variants[0].reserved
                                            ? `${inLots(d.variants[0].reserved)} are in open orders`
                                            : 'Count what is on the shelf'
                                    }
                                    type="number"
                                    min={0}
                                    value={Math.floor(d.variants[0].stock / lot)}
                                    error={err['variants.0.stock']}
                                    onChange={(e) => setVariant(0, { stock: whole(e.target.value) * lot })}
                                />
                                <LowStock
                                    counted={counted}
                                    lot={lot}
                                    value={d.low_stock_threshold}
                                    onChange={(n) => form.setData('low_stock_threshold', n)}
                                />
                            </div>
                        ) : (
                            <>
                                <p className="text-mute">Stores choose how many {counted} they want of each color.</p>
                                <ul className="mt-2">
                                    {d.variants.map((v, i) => (
                                        <li
                                            key={v.id ?? `new-${i}`}
                                            className="border-t border-line py-3 first:border-t-0"
                                        >
                                            <div className="row gap-3">
                                                <input
                                                    type="color"
                                                    className="size-12 cursor-pointer rounded-lg border border-control bg-canvas p-1"
                                                    aria-label={`Color of the dot for ${v.name || 'this color'}`}
                                                    value={v.hex ?? '#ffffff'}
                                                    onChange={(e) =>
                                                        setVariant(i, { hex: e.target.value.toUpperCase() })
                                                    }
                                                />
                                                <input
                                                    className={`input min-w-0 flex-[1_1_150px] ${err[`variants.${i}.name`] ? 'has-error' : ''}`}
                                                    aria-label={`Name of color ${i + 1}`}
                                                    aria-invalid={err[`variants.${i}.name`] ? true : undefined}
                                                    list="color-names"
                                                    maxLength={60}
                                                    value={v.name}
                                                    onChange={(e) =>
                                                        setVariant(i, {
                                                            name: e.target.value,
                                                            ...(knownColor(e.target.value)
                                                                ? { hex: knownColor(e.target.value) }
                                                                : {}),
                                                        })
                                                    }
                                                />
                                                <label className="row nowrap gap-2">
                                                    <input
                                                        className="input w-[110px]"
                                                        type="number"
                                                        min={0}
                                                        aria-label={`${upper(counted)} of ${v.name} in the warehouse`}
                                                        value={Math.floor(v.stock / lot)}
                                                        onChange={(e) =>
                                                            setVariant(i, { stock: whole(e.target.value) * lot })
                                                        }
                                                    />
                                                    <span aria-hidden>{counted}</span>
                                                </label>
                                                {v.id ? (
                                                    <CheckRow
                                                        checked={v.active}
                                                        onChange={(e) => setVariant(i, { active: e.target.checked })}
                                                    >
                                                        In the store
                                                    </CheckRow>
                                                ) : (
                                                    <button
                                                        type="button"
                                                        className="icon-btn"
                                                        aria-label={`Remove ${v.name || 'this color'}`}
                                                        onClick={() =>
                                                            form.setData(
                                                                'variants',
                                                                d.variants.filter((_, j) => j !== i),
                                                            )
                                                        }
                                                    >
                                                        <X size={22} aria-hidden />
                                                    </button>
                                                )}
                                            </div>
                                            {(!!v.reserved || !!loose(v.stock)) && (
                                                <p className="mt-1 text-sm text-mute">
                                                    {!!loose(v.stock) && `${inLots(v.stock)} in the warehouse. `}
                                                    {!!v.reserved && `${inLots(v.reserved)} are in open orders.`}
                                                </p>
                                            )}
                                            <div role="alert">
                                                <ErrorText>
                                                    {err[`variants.${i}.name`] ?? err[`variants.${i}.stock`]}
                                                </ErrorText>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                                <datalist id="color-names">
                                    {COLORS.map(([n]) => (
                                        <option key={n} value={n} />
                                    ))}
                                </datalist>
                            </>
                        )}
                        <div className="mt-4">
                            <Button kind="secondary" icon={Plus} full="phone" onClick={addColor}>
                                {hasColors ? 'Add a color' : 'It comes in colors'}
                            </Button>
                        </div>
                        {hasColors && (
                            <div className="mt-4 max-w-[380px]">
                                <LowStock
                                    counted={counted}
                                    lot={lot}
                                    value={d.low_stock_threshold}
                                    onChange={(n) => form.setData('low_stock_threshold', n)}
                                />
                            </div>
                        )}
                        <div className="mt-4 border-t border-line">
                            <SwitchRow
                                label="Ground shipping only"
                                hint="Turn it on for perfume and other liquids that burn"
                                checked={d.ground_only}
                                onChange={(on) => form.setData('ground_only', on)}
                            />
                        </div>
                    </section>

                    <Help title="More details, if you want" white>
                        <div className="stack gap-6">
                            <SwitchRow
                                label="Show it under New products"
                                hint="For 30 days"
                                checked={d.show_new}
                                onChange={(on) => form.setData('show_new', on)}
                            />
                            <TextField
                                box="max-w-[420px]"
                                label="Short words on the card"
                                hint="For example “15 colors”"
                                optional
                                value={d.variant_label}
                                maxLength={80}
                                error={err.variant_label}
                                onChange={(e) => form.setData('variant_label', e.target.value)}
                            />
                            <Pairs
                                title="About the product"
                                example={['Size', '9 mm']}
                                rows={d.specs}
                                onChange={(rows) => form.setData('specs', rows)}
                            />
                            <Pairs
                                title="How it is packed"
                                example={['Barcode', 'On every piece']}
                                rows={d.packaging}
                                onChange={(rows) => form.setData('packaging', rows)}
                            />
                            {!byDozen && (
                                <div>
                                    <h3>Rules for each way to sell</h3>
                                    <p className="text-sm text-mute">Most products do not need them.</p>
                                    {d.units.map((u, i) =>
                                        u.enabled ? (
                                            <div key={u.type} className="form-grid mt-3">
                                                <TextField
                                                    label={`Name of the ${u.type === 'single' ? one : u.type === 'display' ? 'display' : 'carton'} on the order`}
                                                    value={u.label}
                                                    maxLength={80}
                                                    error={err[`units.${i}.label`]}
                                                    onChange={(e) => setUnit(i, { label: e.target.value })}
                                                />
                                                <TextField
                                                    label="Stores add how many at a time?"
                                                    type="number"
                                                    min={1}
                                                    value={u.order_step}
                                                    error={err[`units.${i}.order_step`]}
                                                    onChange={(e) =>
                                                        setUnit(i, { order_step: Math.max(1, whole(e.target.value)) })
                                                    }
                                                />
                                            </div>
                                        ) : null,
                                    )}
                                </div>
                            )}
                        </div>
                    </Help>

                    <div className="row top gap-3">
                        <Button
                            big
                            full="phone"
                            icon={Check}
                            disabled={form.processing}
                            onClick={() => submit('active')}
                        >
                            {live
                                ? 'Save'
                                : product?.status === 'archived'
                                  ? 'Put it back in the store'
                                  : 'Put it in the store'}
                        </Button>
                        <Button
                            big
                            kind="secondary"
                            full="phone"
                            disabled={form.processing}
                            onClick={() => submit('draft')}
                        >
                            {live ? 'Save, and hide it from the store' : 'Save, but keep it hidden'}
                        </Button>
                        {product && product.status !== 'archived' && (
                            <Confirm
                                kind="danger"
                                big
                                full="phone"
                                question="It leaves the store and this list. Old orders keep it, and you can bring it back from “Taken out”."
                                yes="Take it out"
                                onYes={() => void dispatch(archiveProduct(product.id))}
                            >
                                Take it out
                            </Confirm>
                        )}
                    </div>
                </form>

                <aside className="stack">
                    <h2>What stores see</h2>
                    <div className="product-card max-w-[340px]">
                        <span className="photo aspect-square">
                            {(photos[0]?.url ?? newCover) && <img src={photos[0]?.url ?? newCover ?? ''} alt="" />}
                        </span>
                        <div className="body">
                            <p className="text-sm text-mute">
                                {[brands.find((b) => b.id === d.brand_id)?.name, d.item_number]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                            <b className="name">{d.name || 'The name'}</b>
                            <PreviewPrice units={d.units} mode={mode} one={one} />
                        </div>
                    </div>
                    <p className="text-sm text-mute">Prices show only to stores that you approved.</p>
                </aside>
            </div>
        </>
    );
}

function PriceField({
    label,
    value,
    error,
    onChange,
}: {
    label: string;
    value: string;
    error?: string;
    onChange: (text: string) => void;
}) {
    return (
        <TextField
            label={label}
            inputMode="decimal"
            autoComplete="off"
            placeholder="0.00"
            value={value}
            error={error}
            onChange={(e) => onChange(e.target.value.replace('$', ''))}
        />
    );
}

function LowStock({
    counted,
    lot,
    value,
    onChange,
}: {
    counted: string;
    lot: number;
    value: number;
    onChange: (n: number) => void;
}) {
    return (
        <TextField
            label="Tell me when fewer than"
            hint={`In ${counted}. It then shows on your Today page`}
            type="number"
            min={0}
            value={Math.floor(value / lot)}
            onChange={(e) => onChange(whole(e.target.value) * lot)}
        />
    );
}

/** A box or a carton should be cheaper for each piece than the pieces one by one. */
function Compare({
    word,
    one,
    price,
    pieces,
    single,
}: {
    word: string;
    one: string;
    price: number | null;
    pieces: number;
    single: number | null;
}) {
    if (!price || !single || pieces < 2) {
        return null;
    }
    const each = price / pieces;

    return (
        <div className="mt-3" role="status">
            {each > single ? (
                <Note tone="bad">
                    <b>
                        A {word} costs more than the same {many(one)} one by one
                    </b>
                    <p>
                        {money(Math.round(each))} for each {one} in place of {money(Math.round(single))}. Check the
                        price or the number inside.
                    </p>
                </Note>
            ) : each < single ? (
                <Note tone="ok">
                    <b>
                        A {word} is cheaper: {money(Math.round(each))} for each {one} in place of{' '}
                        {money(Math.round(single))}
                    </b>
                </Note>
            ) : (
                <Note>
                    <p>
                        A {word} costs the same as {pieces} {many(one)} one by one.
                    </p>
                </Note>
            )}
        </div>
    );
}

function PreviewPrice({ units, mode, one }: { units: Unit[]; mode: 'off' | 'whole' | 'each'; one: string }) {
    const sold = units.filter((u) => (mode === 'off' ? u.enabled : u.type === 'single') && parseMoney(u.price));
    if (sold.length === 0) {
        return <p className="text-mute">No price yet</p>;
    }
    const word = (u: Unit) =>
        mode !== 'off' ? 'dozen' : u.type === 'single' ? one : u.type === 'display' ? 'display' : 'carton';
    const price = (u: Unit) => money(parseMoney(u.price)! * (mode === 'each' ? 12 : 1));

    return (
        <>
            <p className="price tabular-nums">
                {price(sold[0])} <small>a {word(sold[0])}</small>
            </p>
            {sold.slice(1).map((u) => (
                <p key={u.type} className="text-sm text-mute">
                    or {price(u)} a {word(u)} of {u.base_qty}
                </p>
            ))}
        </>
    );
}

function PhotoTile({
    main,
    n,
    note,
    onRemove,
    onMain,
    children,
}: {
    main: boolean;
    n: number;
    note?: string;
    onRemove: () => void;
    onMain?: () => void;
    children: ReactNode;
}) {
    return (
        <li className="w-[150px]">
            <div
                className={`h-[120px] overflow-hidden rounded-xl bg-canvas ${main ? 'border-[3px] border-acc' : 'border border-line'}`}
            >
                {children}
            </div>
            <div className="row spread nowrap mt-1 gap-1">
                {main ? (
                    <b className="text-sm">Main photo</b>
                ) : onMain ? (
                    <button
                        type="button"
                        className="min-h-11 text-left text-sm font-bold text-link underline"
                        onClick={onMain}
                    >
                        Make it the main photo
                    </button>
                ) : (
                    <span className="text-sm text-mute">{note}</span>
                )}
                <button type="button" className="icon-btn shrink-0" aria-label={`Remove photo ${n}`} onClick={onRemove}>
                    <X size={20} aria-hidden />
                </button>
            </div>
        </li>
    );
}

/** "Size: 9 mm" rows of the product page. */
function Pairs({
    title,
    example,
    rows,
    onChange,
}: {
    title: string;
    example: [string, string];
    rows: Pair[];
    onChange: (rows: Pair[]) => void;
}) {
    const set = (i: number, patch: Partial<Pair>) => onChange(rows.map((r, j) => (j === i ? { ...r, ...patch } : r)));

    return (
        <div>
            <h3>{title}</h3>
            {rows.map((r, i) => (
                <div key={i} className="row nowrap mt-2 gap-2">
                    <input
                        className="input min-w-0 flex-1"
                        aria-label={`${title}: name ${i + 1}`}
                        placeholder={example[0]}
                        maxLength={60}
                        value={r.k}
                        onChange={(e) => set(i, { k: e.target.value })}
                    />
                    <input
                        className="input min-w-0 flex-[1.6]"
                        aria-label={`${title}: text ${i + 1}`}
                        placeholder={example[1]}
                        maxLength={200}
                        value={r.v}
                        onChange={(e) => set(i, { v: e.target.value })}
                    />
                    <button
                        type="button"
                        className="icon-btn shrink-0"
                        aria-label={`Remove ${r.k || `row ${i + 1}`}`}
                        onClick={() => onChange(rows.filter((_, j) => j !== i))}
                    >
                        <X size={20} aria-hidden />
                    </button>
                </div>
            ))}
            <Button kind="quiet" icon={Plus} className="mt-2" onClick={() => onChange([...rows, { k: '', v: '' }])}>
                Add a row
            </Button>
        </div>
    );
}
