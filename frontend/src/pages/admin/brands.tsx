import { useAppDispatch } from '@/app/hooks';
import { LazyImage } from '@/components/lazy-image';
import { Head } from '@/components/head';
import { deleteBrand, saveBrand } from '@/features/admin/adminThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { useRef, useState } from 'react';
import { Btn, ErrorText, Initial, Pill, Switch, tint } from '@/components/lw/ui';
import { AdminTitle, Card } from '@/layouts/admin-layout';
import { cn } from '@/lib/utils';

type Brand = { id: number; name: string; initial: string; logo: string | null; website: string | null; origin: string | null; about: string | null; inStrip: boolean; meta: string };

/** SuperBrands artboard. */
export default function Brands({ brands }: { brands: Brand[] }) {
    const [editing, setEditing] = useState<Brand | null>(null);
    const file = useRef<HTMLInputElement>(null);
    const blank = { name: '', website: '', origin_country: 'China', about: '', show_in_strip: true, logo: null as File | null };
    const form = useThunkForm<typeof blank>(blank);
    const dispatch = useAppDispatch();
    const d = form.data;

    const edit = (b: Brand | null) => {
        setEditing(b);
        form.clearErrors();
        form.setData(b ? { name: b.name, website: b.website ?? '', origin_country: b.origin ?? '', about: b.about ?? '', show_in_strip: b.inStrip, logo: null } : blank);
    };

    const logo = d.logo ? URL.createObjectURL(d.logo) : editing?.logo ?? null;
    const strip = [...brands.filter((b) => b.inStrip && b.id !== editing?.id).map((b) => ({ name: b.name, draft: false })), ...(d.show_in_strip ? [{ name: d.name || 'New brand', draft: true }] : [])];

    return (
        <>
            <Head title="Brands" />
            <AdminTitle title="Brands" sub="Brands appear on every product card and in the brand strip on the home page." />
            <div className="mt-5 flex flex-col items-start gap-[18px] xl:flex-row">
                <Card className="w-full xl:w-[360px]">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold">All brands</h2>
                        <Btn size="sm" variant="outline" onClick={() => edit(null)}>New</Btn>
                    </div>
                    <div className="mt-2.5">
                        {brands.map((b) => (
                            <button key={b.id} type="button" onClick={() => edit(b)} className={cn('flex w-full items-center gap-3 border-t border-line py-2.5 text-left', editing?.id === b.id && 'bg-surface')}>
                                {b.logo ? <LazyImage src={b.logo} alt="" className="size-11 rounded-full object-cover" /> : <Initial letter={b.initial} color={tint(b.id)} size={44} />}
                                <span className="min-w-0 flex-1">
                                    <b className="block text-[15px] font-semibold">{b.name}</b>
                                    <span className="text-[13px] text-mute">{b.meta}</span>
                                </span>
                                <Pill color={b.inStrip ? '#CDEFE3' : '#E6E6E2'}>{b.inStrip ? 'In strip' : 'Hidden'}</Pill>
                            </button>
                        ))}
                    </div>
                </Card>
                <div className="flex w-full min-w-0 flex-1 flex-col gap-4">
                    <Card>
                        <h2 className="text-lg font-semibold">{editing ? `Edit ${editing.name}` : 'Add a brand'}</h2>
                        <div className="mt-3.5 flex flex-wrap items-center gap-4">
                            {logo ? <LazyImage src={logo} alt="" className="size-24 rounded-full object-cover" /> : <Initial letter={(d.name || 'N').charAt(0).toUpperCase()} color="#F9D3DF" size={96} />}
                            <div className="flex-[1_1_220px]">
                                <Btn variant="outline" onClick={() => file.current?.click()}>Upload logo</Btn>
                                <input ref={file} type="file" accept="image/png,image/jpeg,image/webp" className="hidden" aria-label="Brand logo" onChange={(e) => form.setData('logo', e.target.files?.[0] ?? null)} />
                                <div className="mt-1.5 text-xs text-mute">PNG, JPG or WebP, square. Until you upload one, the first letter shows.</div>
                                <ErrorText message={form.errors.logo} />
                            </div>
                        </div>
                        <div className="mt-3.5 grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3.5">
                            <label className="label">Brand name<input className="field" value={d.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="e.g. Muxi Lumina" /><ErrorText message={form.errors.name} /></label>
                            <label className="label">Website<input className="field" value={d.website} onChange={(e) => form.setData('website', e.target.value)} placeholder="brandname.example" /></label>
                            <label className="label">
                                Made in
                                <select className="field" value={d.origin_country} onChange={(e) => form.setData('origin_country', e.target.value)}>
                                    {['China', 'United States', 'United Arab Emirates', 'France', 'South Korea', 'Japan', 'Other'].map((o) => (
                                        <option key={o}>{o}</option>
                                    ))}
                                </select>
                            </label>
                        </div>
                        <label className="label mt-3.5">About the brand<textarea className="field" value={d.about} onChange={(e) => form.setData('about', e.target.value)} /></label>
                        <div className="mt-2">
                            <Switch checked={d.show_in_strip} onChange={(v) => form.setData('show_in_strip', v)} label="Show in the brand strip on the home page" />
                        </div>
                        <div className="mt-3.5 flex flex-wrap gap-2">
                            <Btn size="lg" disabled={form.processing} onClick={() => void form.submit(saveBrand, { transform: (data) => ({ ...data, id: editing?.id }), onSuccess: () => edit(null) })}>
                                {editing ? 'Save brand' : 'Add brand'}
                            </Btn>
                            {editing && (
                                <button type="button" className="text-sm font-semibold text-danger underline" onClick={() => void dispatch(deleteBrand(editing.id)).unwrap().then(() => edit(null)).catch(() => undefined)}>
                                    Delete
                                </button>
                            )}
                        </div>
                    </Card>
                    <Card>
                        <div className="text-xs font-semibold tracking-[1.2px] text-mute">HOME PAGE BRAND STRIP</div>
                        <div className="mt-3 flex flex-wrap gap-2.5">
                            {strip.map((s) => (
                                <span key={s.name} className="inline-flex h-12 items-center rounded-full border-[1.5px] px-5 font-display text-[22px]" style={{ background: s.draft ? '#F9D3DF' : '#fff', borderColor: s.draft ? '#111' : '#E6E6E2' }}>
                                    {s.name}
                                </span>
                            ))}
                        </div>
                    </Card>
                </div>
            </div>
        </>
    );
}
