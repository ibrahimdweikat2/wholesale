import { useAppDispatch } from '@/app/hooks';
import { LazyImage } from '@/components/lazy-image';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { archiveProduct, createProduct, updateProduct } from '@/features/admin/adminThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { Plus, X } from 'lucide-react';
import { useRef } from 'react';
import { Btn, ErrorText, Pill, Switch } from '@/components/lw/ui';
import { AdminTitle, Card } from '@/layouts/admin-layout';
import { cn } from '@/lib/utils';

type Unit = { type: string; name: string; enabled: boolean; label: string; base_qty: number; price: string; order_step: number; min_qty: number; one_variant_per_unit: boolean };
type Variant = { id?: number; name: string; hex: string | null; stock: number; stock_was?: number; reserved?: number; active: boolean };
type Pair = { k: string; v: string };
type Product = {
    id: number;
    name: string;
    item_number: string;
    brand_id: number;
    category_id: number;
    description: string | null;
    base_unit: string;
    status: string;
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
    categories: { id: number; name: string; dozenMode: string }[];
    baseUnits: string[];
    recent: { id: number; img: string | null; name: string; sku: string; stock: string; status: string; color: string }[];
};

const SWATCHES: [string, string][] = [
    ['Clear', '#EEF2F5'], ['White', '#FFFFFF'], ['Black', '#1B1B1B'], ['Pink', '#F7A8C4'], ['Hot pink', '#F2477E'], ['Red', '#C81E2B'], ['Orange', '#F28C28'], ['Yellow', '#F6C445'],
    ['Lime', '#A8D94B'], ['Green', '#2E9E5B'], ['Turquoise', '#3CC6C0'], ['Blue', '#2F6FD6'], ['Purple', '#8E3DB8'], ['Gold', '#C9A13B'], ['Silver', '#B9BEC4'],
];

/** SuperProducts artboard: add or edit a product with units, colors, stock and photos. */
export default function ProductForm({ product, units, brands, categories, baseUnits, recent }: Props) {
    const dispatch = useAppDispatch();
    const fileInput = useRef<HTMLInputElement>(null);
    const form = useThunkForm<{
        name: string;
        item_number: string;
        brand_id: number;
        category_id: number;
        description: string;
        base_unit: string;
        status: string;
        ground_only: boolean;
        show_new: boolean;
        low_stock_threshold: number;
        variant_label: string;
        specs: Pair[];
        packaging: Pair[];
        units: Unit[];
        variants: Variant[];
        media_order: number[];
        photos: File[];
    }>({
        name: product?.name ?? '',
        item_number: product?.item_number ?? '',
        brand_id: product?.brand_id ?? brands[0]?.id,
        category_id: product?.category_id ?? categories[0]?.id,
        description: product?.description ?? '',
        base_unit: product?.base_unit ?? 'pack',
        status: product?.status === 'archived' ? 'draft' : (product?.status ?? 'active'),
        ground_only: product?.ground_only ?? false,
        show_new: product?.show_new ?? true,
        low_stock_threshold: product?.low_stock_threshold ?? 0,
        variant_label: product?.variant_label ?? '',
        specs: product?.specs ?? [{ k: '', v: '' }],
        packaging: product?.packaging ?? [{ k: '', v: '' }],
        units,
        // stock_was: the stock when the form opened. The API applies the difference, so units that ship meanwhile stay shipped.
        variants: product?.variants.map((v) => ({ ...v, stock_was: v.stock })) ?? [{ name: 'Default', hex: null, stock: 0, active: true }],
        media_order: product?.media.map((m) => m.id) ?? [],
        photos: [],
    });
    const d = form.data;
    const err = form.errors as Record<string, string>;
    const media = product?.media.filter((m) => d.media_order.includes(m.id)).sort((a, b) => d.media_order.indexOf(a.id) - d.media_order.indexOf(b.id)) ?? [];

    const submit = (status: 'active' | 'draft') => {
        // New photos make this a multipart request (src/lib/http.ts send()).
        if (product) {
            void form.submit(updateProduct, { transform: (data) => ({ ...data, status, id: product.id }) });
        } else {
            void form.submit(createProduct, { transform: (data) => ({ ...data, status }) });
        }
    };

    const setUnit = (i: number, patch: Partial<Unit>) => form.setData('units', d.units.map((u, j) => (j === i ? { ...u, ...patch } : u)));
    const setVariant = (i: number, patch: Partial<Variant>) => form.setData('variants', d.variants.map((v, j) => (j === i ? { ...v, ...patch } : v)));
    const setPair = (key: 'specs' | 'packaging', i: number, patch: Partial<Pair>) => form.setData(key, d[key].map((p, j) => (j === i ? { ...p, ...patch } : p)));
    const nextSwatch = SWATCHES.find(([n]) => !d.variants.some((v) => v.name === n));
    // Sold by the dozen: "whole" is one price for 12 (lip gloss, lip oil), "each" is a price per pack, 12 at a time (hair beads).
    const mode = categories.find((c) => c.id === d.category_id)?.dozenMode ?? 'off';
    const dozenOnly = mode !== 'off';
    const whole = mode === 'whole';
    const isSold = (u: Unit) => (dozenOnly ? u.type === 'single' : u.enabled);
    // Stock is typed and shown in dozens here, and kept in pieces (d.variants[].stock) so nothing is lost or rounded.
    const lot = dozenOnly ? 12 : 1;
    const stockUnit = dozenOnly ? 'dozen' : `${d.base_unit}s`;
    const loose = (n: number) => (n % lot ? ` + ${n % lot} ${d.base_unit}${n % lot === 1 ? '' : 's'}` : '');
    const firstUnit = d.units.find(isSold);
    // A category sold by the dozen already groups 12; "Counted in" then names what is inside, so a dozen is not offered there.
    const unitChoices = (catMode: string) => baseUnits.filter((u) => catMode === 'off' || u !== 'dozen');
    const cap = (s: string) => s.charAt(0).toUpperCase() + s.slice(1);
    const setBaseUnit = (next: string) =>
        form.setData({
            base_unit: next,
            // The single unit's label follows the count word while it was never typed by hand ("Pack" → "Dozen").
            units: d.units.map((u) => (u.type === 'single' && u.label === cap(d.base_unit) ? { ...u, label: cap(next) } : u)),
        });
    const setCategory = (id: number) => {
        const catMode = categories.find((c) => c.id === id)?.dozenMode ?? 'off';
        form.setData('category_id', id);
        if (!unitChoices(catMode).includes(d.base_unit)) setBaseUnit('pack');
    };
    const photoError = Object.entries(err).find(([k]) => k === 'photos' || k.startsWith('photos.'))?.[1];
    const cover = media[0]?.url ?? (d.photos[0] ? URL.createObjectURL(d.photos[0]) : null);

    return (
        <>
            <Head title={product ? `Edit ${product.name}` : 'Add a product'} />
            <Link href="/admin/products" className="text-sm font-semibold underline">
                All products
            </Link>
            <AdminTitle title={product ? product.name : 'Add a product'} sub="New products show in the catalog and under New in the catalog on the home page." />
            {Object.keys(err).length > 0 && (
                <div className="mt-4 rounded-2xl bg-blush px-4 py-3 text-sm text-[#111]" role="alert">
                    Please fix the highlighted fields. {err.units}
                </div>
            )}

            <div className="mt-5 flex flex-col items-start gap-[18px] xl:flex-row">
                <div className="flex w-full min-w-0 flex-1 flex-col gap-4">
                    <Card>
                        <h2 className="text-lg font-semibold">Photos</h2>
                        <p className="mt-1 text-[13px] text-mute">The first photo is the one buyers see in the catalog.</p>
                        <div className="mt-3.5 flex flex-wrap gap-2.5">
                            {media.map((m, i) => (
                                <div key={m.id} className="relative size-28 overflow-hidden rounded-2xl bg-surface" style={{ boxShadow: i === 0 ? 'inset 0 0 0 2px #111' : undefined }}>
                                    <LazyImage src={m.url} alt="" className="size-full object-cover" />
                                    <button type="button" aria-label="Remove photo" onClick={() => form.setData('media_order', d.media_order.filter((id) => id !== m.id))} className="absolute top-1.5 right-1.5 flex size-7 items-center justify-center rounded-full bg-white">
                                        <X className="size-4" />
                                    </button>
                                    {i > 0 ? (
                                        <button type="button" onClick={() => form.setData('media_order', [m.id, ...d.media_order.filter((id) => id !== m.id)])} className="absolute bottom-1.5 left-1.5 rounded-full bg-white px-2 py-0.5 text-[11px] font-semibold">
                                            Make cover
                                        </button>
                                    ) : (
                                        <span className="absolute bottom-1.5 left-1.5 rounded-full bg-white px-2 py-0.5 text-[11px] font-semibold">Cover</span>
                                    )}
                                </div>
                            ))}
                            {d.photos.map((f, i) => (
                                <div key={i} className="relative size-28 overflow-hidden rounded-2xl bg-surface">
                                    <LazyImage src={URL.createObjectURL(f)} alt="" className="size-full object-cover" />
                                    <button type="button" aria-label="Remove photo" onClick={() => form.setData('photos', d.photos.filter((_, j) => j !== i))} className="absolute top-1.5 right-1.5 flex size-7 items-center justify-center rounded-full bg-white">
                                        <X className="size-4" />
                                    </button>
                                    <span className="absolute bottom-1.5 left-1.5 rounded-full bg-white px-2 py-0.5 text-[11px] font-semibold">New</span>
                                </div>
                            ))}
                            <button type="button" onClick={() => fileInput.current?.click()} className="btn flex size-28 flex-col items-center justify-center gap-1.5 rounded-2xl border-[1.5px] border-dashed border-[#D9D8D3] bg-white text-[13px] font-semibold text-mute">
                                <Plus className="size-[22px]" aria-hidden />
                                Add photo
                            </button>
                            <input ref={fileInput} type="file" accept="image/*" multiple className="hidden" aria-label="Product photos" onChange={(e) => form.setData('photos', [...d.photos, ...Array.from(e.target.files ?? [])])} />
                        </div>
                        <ErrorText message={photoError} />
                    </Card>

                    <Card>
                        <h2 className="text-lg font-semibold">Basics</h2>
                        <div className="mt-3.5 grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3.5">
                            <label className="label">Product name<input className="field" value={d.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="e.g. Hair beads 12 mm value pack" /><ErrorText message={err.name} /></label>
                            <label className="label">Item number<input className="field" value={d.item_number} onChange={(e) => form.setData('item_number', e.target.value)} placeholder="e.g. 486" /><ErrorText message={err.item_number} /></label>
                            <label className="label">Brand<select className="field" value={d.brand_id} onChange={(e) => form.setData('brand_id', Number(e.target.value))}>{brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></label>
                            <label className="label">Category<select className="field" value={d.category_id} onChange={(e) => setCategory(Number(e.target.value))}>{categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></label>
                            <label className="label">Counted in<select className="field" value={d.base_unit} onChange={(e) => setBaseUnit(e.target.value)}>{unitChoices(mode).map((u) => <option key={u} value={u}>{u}s</option>)}</select><ErrorText message={err.base_unit} /></label>
                            <label className="label">Variant summary <span className="hint">shown on cards</span><input className="field" value={d.variant_label} onChange={(e) => form.setData('variant_label', e.target.value)} placeholder="15 colors" /></label>
                        </div>
                        <label className="label mt-3.5">Description<textarea className="field" value={d.description} onChange={(e) => form.setData('description', e.target.value)} /></label>
                    </Card>

                    <Card>
                        <h2 className="text-lg font-semibold">How it is sold</h2>
                        <p className="mt-1 text-[13px] text-mute">{whole ? `This category is sold by the dozen: one price covers the 12 ${d.base_unit}s, and buyers order 1, 2, 3 dozen.` : dozenOnly ? `This category is sold 12 ${d.base_unit}s at a time, per color. Set the price of one ${d.base_unit}.` : 'Turn on every unit buyers can order. Each has its own price.'}</p>
                        {d.units.map((u, i) => dozenOnly && u.type !== 'single' ? null : (
                            <div key={u.type} className="mt-2.5 flex flex-wrap items-center gap-3.5 border-t border-line pt-3">
                                <span className="flex-[1_1_180px] text-[15px] font-semibold">
                                    {whole ? 'Dozen' : u.name}
                                    <span className="block text-xs font-normal text-mute">{whole ? `12 ${d.base_unit}s, one price` : u.type === 'single' ? 'The smallest unit a buyer can order' : u.type === 'display' ? 'A ready-to-shelve box of pieces' : 'Full case from the warehouse'}</span>
                                </span>
                                {isSold(u) && (
                                    <>
                                        {!whole && <label className="label w-[150px]">Label<input className="field" value={u.label} onChange={(e) => setUnit(i, { label: e.target.value })} /></label>}
                                        {!dozenOnly && <label className="label w-[110px]">{d.base_unit}s inside<input className="field" type="number" min={1} value={u.base_qty} onChange={(e) => setUnit(i, { base_qty: Number(e.target.value) })} /></label>}
                                        <label className={cn('label', whole ? 'w-[170px]' : 'w-[110px]')}>{whole ? 'Price of one dozen ($)' : 'Price ($)'}<input className="field" inputMode="decimal" value={u.price} onChange={(e) => setUnit(i, { price: e.target.value })} /><ErrorText message={err[`units.${i}.price`]} /></label>
                                        {!dozenOnly && <label className="label w-[90px]">Step<input className="field" type="number" min={1} value={u.order_step} onChange={(e) => setUnit(i, { order_step: Number(e.target.value) })} /></label>}
                                    </>
                                )}
                                {whole ? null : dozenOnly ? <span className="text-[13px] font-semibold">12 at a time</span> : <Switch className="min-h-0" checked={u.enabled} onChange={(v) => setUnit(i, { enabled: v })} label="" />}
                            </div>
                        ))}
                    </Card>

                    <Card>
                        <h2 className="text-lg font-semibold">Colors, variants and stock</h2>
                        <p className="mt-1 text-[13px] text-mute">Buyers order each color in its own quantity. Stock is counted in {dozenOnly ? `dozens (1 dozen = 12 ${d.base_unit}s)` : `${d.base_unit}s`}. Products without colors keep one "Default" variant.</p>
                        <div className="mt-3.5 flex flex-col gap-2">
                            {d.variants.map((v, i) => (
                                <div key={v.id ?? `n${i}`} className="flex flex-wrap items-center gap-2.5 rounded-2xl border border-line p-2.5" style={{ opacity: v.active ? 1 : 0.5 }}>
                                    <input type="color" aria-label={`Color for ${v.name}`} value={v.hex ?? '#ffffff'} onChange={(e) => setVariant(i, { hex: e.target.value.toUpperCase() })} className="size-9 rounded-full border-0 bg-transparent p-0" />
                                    <input className="field h-9 w-[118px]" value={v.name} onChange={(e) => setVariant(i, { name: e.target.value })} aria-label="Variant name" aria-invalid={!!err[`variants.${i}.name`]} />
                                    <label className="flex items-center gap-2 text-[13px]">
                                        Stock
                                        <input className="field h-9 w-[76px]" type="number" min={0} value={Math.floor(v.stock / lot)} onChange={(e) => setVariant(i, { stock: Math.max(0, Math.floor(Number(e.target.value))) * lot })} />
                                        <span className="text-mute">
                                            {stockUnit}
                                            {loose(v.stock)}
                                        </span>
                                    </label>
                                    {v.reserved ? (
                                        <span className="text-xs text-mute">
                                            {Math.floor(v.reserved / lot)} {dozenOnly && 'dozen'}
                                            {loose(v.reserved)} reserved
                                        </span>
                                    ) : null}
                                    <div className="ml-auto flex items-center gap-2.5 whitespace-nowrap">
                                        <label className="flex items-center gap-1.5 text-[13px]">
                                            <input type="checkbox" checked={v.active} onChange={(e) => setVariant(i, { active: e.target.checked })} /> Sold
                                        </label>
                                        {!v.id && (
                                            <button type="button" aria-label={`Remove ${v.name}`} onClick={() => form.setData('variants', d.variants.filter((_, j) => j !== i))} className="text-mute">
                                                <X className="size-4" />
                                            </button>
                                        )}
                                        <button type="button" className="text-xs text-mute underline" onClick={() => setVariant(i, { hex: null })}>
                                            no swatch
                                        </button>
                                    </div>
                                    {(err[`variants.${i}.name`] || err[`variants.${i}.stock`]) && (
                                        <div className="basis-full">
                                            <ErrorText message={err[`variants.${i}.name`] ?? err[`variants.${i}.stock`]} />
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                        {nextSwatch && (
                            <Btn variant="outline" size="sm" className="mt-3" onClick={() => form.setData('variants', [...d.variants, { name: nextSwatch[0], hex: nextSwatch[1], stock: 0, active: true }])}>
                                + {nextSwatch[0]}
                            </Btn>
                        )}
                        <label className="label mt-4 max-w-[280px]">
                            Warn me when stock is under ({stockUnit})
                            <input className="field" type="number" min={0} value={Math.floor(d.low_stock_threshold / lot)} onChange={(e) => form.setData('low_stock_threshold', Math.max(0, Math.floor(Number(e.target.value))) * lot)} />
                        </label>
                    </Card>

                    <Card>
                        <h2 className="text-lg font-semibold">Details and where it shows</h2>
                        {(['specs', 'packaging'] as const).map((key) => (
                            <div key={key} className="mt-3">
                                <div className="mb-1.5 text-[13px] font-semibold">{key === 'specs' ? 'Details tab' : 'Packaging tab'}</div>
                                {d[key].map((p, i) => (
                                    <div key={i} className="mb-2 grid grid-cols-[1fr_2fr_auto] gap-2">
                                        <input className="field" placeholder="Label" value={p.k} onChange={(e) => setPair(key, i, { k: e.target.value })} aria-label="Label" />
                                        <input className="field" placeholder="Value" value={p.v} onChange={(e) => setPair(key, i, { v: e.target.value })} aria-label="Value" />
                                        <button type="button" aria-label="Remove row" onClick={() => form.setData(key, d[key].filter((_, j) => j !== i))}>
                                            <X className="size-4 text-mute" />
                                        </button>
                                    </div>
                                ))}
                                <button type="button" className="text-sm font-semibold underline" onClick={() => form.setData(key, [...d[key], { k: '', v: '' }])}>
                                    Add a row
                                </button>
                            </div>
                        ))}
                        <div className="mt-3 border-t border-line">
                            <Switch checked={d.ground_only} onChange={(v) => form.setData('ground_only', v)} label="Ground shipping only" hint="For perfume and other flammable liquids" />
                        </div>
                        <div className="border-t border-line">
                            <Switch checked={d.show_new} onChange={(v) => form.setData('show_new', v)} label="Show under New in the catalog" hint="For 30 days after publishing" />
                        </div>
                    </Card>

                    <div className="flex flex-wrap gap-2.5">
                        <Btn size="lg" onClick={() => submit('active')} disabled={form.processing}>
                            {product?.status === 'active' ? 'Save and keep live' : 'Publish product'}
                        </Btn>
                        <Btn size="lg" variant="outline" onClick={() => submit('draft')} disabled={form.processing}>
                            Save as draft
                        </Btn>
                        {product && product.status !== 'archived' && (
                            <button type="button" className="ml-auto text-sm font-semibold text-danger underline" onClick={() => void dispatch(archiveProduct(product.id))}>
                                Archive product
                            </button>
                        )}
                    </div>
                </div>

                <aside className="flex w-full flex-col gap-4 xl:sticky xl:top-6 xl:w-[320px]">
                    <Card>
                        <div className="text-xs font-semibold tracking-[1.2px] text-mute">IN THE CATALOG</div>
                        <div className="mt-3 flex flex-col gap-1.5 rounded-[20px] border border-line p-3">
                            <div className="relative aspect-square overflow-hidden rounded-[14px] bg-surface">
                                {cover && <LazyImage src={cover} alt="" className="size-full object-cover" />}
                                {d.show_new && <span className="absolute top-2 left-2 rounded-full bg-peach px-2.5 py-1 text-[11px] font-semibold">New</span>}
                            </div>
                            <span className="text-[11px] font-semibold tracking-[1px] text-mute uppercase">
                                {brands.find((b) => b.id === d.brand_id)?.name} · {d.item_number || '[Item no.]'}
                            </span>
                            <span className="text-base leading-snug font-medium">{d.name || 'Product name'}</span>
                            <span className="text-[13px] text-mute">{whole ? 'By the dozen' : d.units.filter(isSold).map((u) => u.label).join(' · ') || 'Turn on a selling unit'}</span>
                            <span className="text-lg font-semibold">{firstUnit ? `$${firstUnit.price || '0.00'} / ${whole ? 'dozen' : firstUnit.label.toLowerCase()}` : '—'}</span>
                        </div>
                    </Card>
                    <Card>
                        <div className="text-xs font-semibold tracking-[1.2px] text-mute">RECENTLY ADDED</div>
                        {recent.map((r) => (
                            <Link key={r.id} href={`/admin/products/${r.id}/edit`} className="flex items-center gap-2.5 border-b border-line py-2.5 last:border-0">
                                {r.img ? <LazyImage src={r.img} alt="" className="size-10 rounded-[10px] object-cover" /> : <span className="size-10 rounded-[10px] bg-surface" />}
                                <span className="min-w-0 flex-1 text-[13px] leading-tight">
                                    <b className="font-semibold">{r.name}</b>
                                    <span className="block text-mute">
                                        {r.sku} · {r.stock}
                                    </span>
                                </span>
                                <Pill color={r.color} className="px-2.5 text-[11px]">{r.status}</Pill>
                            </Link>
                        ))}
                    </Card>
                </aside>
            </div>
        </>
    );
}
