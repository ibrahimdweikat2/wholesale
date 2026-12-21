import { useAppDispatch } from '@/app/hooks';
import { LazyImage } from '@/components/lazy-image';
import { Head } from '@/components/head';
import { deleteCategory, saveCategory } from '@/features/admin/adminThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { useRef, useState } from 'react';
import { Btn, ErrorText, Pill, PillGroup, Switch } from '@/components/lw/ui';
import { AdminTitle, Card } from '@/layouts/admin-layout';
import { cn } from '@/lib/utils';

type Category = { id: number; name: string; parentId: number | null; parent: string | null; count: number; color: string; hex: string; cover: string | null; summary: string | null; showOnHome: boolean; dozenMode: string; active: boolean };

const DOZEN_HINT: Record<string, string> = {
    off: 'Each product has its own selling units.',
    whole: 'One price covers the 12 pieces, and + adds 1 dozen. Displays and cartons are off.',
    each: 'The price is for one piece or pack, and + adds 12 of a color. Displays and cartons are off.',
};

/** SuperCategories artboard. */
export default function Categories({ categories, tileColors, dozenModes }: { categories: Category[]; tileColors: { value: string; label: string; hex: string }[]; dozenModes: { id: string; name: string }[] }) {
    const [editing, setEditing] = useState<Category | null>(null);
    const file = useRef<HTMLInputElement>(null);
    const blank = { name: '', parent_id: '' as string | number, tile_color: 'blush', summary: '', show_on_home: true, dozen_mode: 'off', cover: null as File | null };
    const form = useThunkForm<typeof blank>(blank);
    const dispatch = useAppDispatch();
    const d = form.data;

    const edit = (c: Category | null) => {
        setEditing(c);
        form.clearErrors();
        form.setData(c ? { name: c.name, parent_id: c.parentId ?? '', tile_color: c.color, summary: c.summary ?? '', show_on_home: c.showOnHome, dozen_mode: c.dozenMode, cover: null } : blank);
    };

    const submit = () => void form.submit(saveCategory, { transform: (data) => ({ ...data, id: editing?.id }), onSuccess: () => edit(null) });

    const preview = d.cover ? URL.createObjectURL(d.cover) : editing?.cover ?? null;
    const tiles = [...categories.filter((c) => c.showOnHome && c.id !== editing?.id && !c.parentId), ...(d.show_on_home ? [{ id: -1, name: d.name || 'New category', hex: tileColors.find((t) => t.value === d.tile_color)?.hex ?? '#eee', cover: preview, draft: true }] : [])];

    return (
        <>
            <Head title="Categories" />
            <AdminTitle title="Categories" sub="Categories group the catalog and make the tiles on the home page." />
            <div className="mt-5 flex flex-col items-start gap-[18px] xl:flex-row">
                <Card className="w-full xl:w-[360px]">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold">All categories</h2>
                        <Btn size="sm" variant="outline" onClick={() => edit(null)}>New</Btn>
                    </div>
                    <div className="mt-2.5">
                        {categories.map((c) => (
                            <button key={c.id} type="button" onClick={() => edit(c)} className={cn('flex w-full items-center gap-3 border-t border-line py-2.5 text-left', editing?.id === c.id && 'bg-surface')}>
                                <span className="size-[52px] shrink-0 rounded-[14px] p-1" style={{ background: c.hex }}>
                                    {c.cover && <LazyImage src={c.cover} alt="" className="size-full rounded-[10px] object-cover" />}
                                </span>
                                <span className="min-w-0 flex-1">
                                    <b className="block text-[15px] font-semibold">{c.name}</b>
                                    <span className="text-[13px] text-mute">
                                        {c.count} products{c.parent ? ` · in ${c.parent}` : ''}
                                        {c.showOnHome ? ' · tile on home' : ''}
                                    </span>
                                </span>
                                <Pill color={c.active ? '#CDEFE3' : '#E6E6E2'}>{c.active ? 'Live' : 'Hidden'}</Pill>
                            </button>
                        ))}
                    </div>
                </Card>

                <div className="flex w-full min-w-0 flex-1 flex-col gap-4">
                    <Card>
                        <h2 className="text-lg font-semibold">{editing ? `Edit ${editing.name}` : 'Add a category'}</h2>
                        <div className="mt-3.5 grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3.5">
                            <label className="label">Name<input className="field" value={d.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="e.g. Body mist" /><ErrorText message={form.errors.name} /></label>
                            <label className="label">
                                Inside another category
                                <select className="field" value={d.parent_id} onChange={(e) => form.setData('parent_id', e.target.value)}>
                                    <option value="">None, top level</option>
                                    {categories.filter((c) => c.id !== editing?.id && !c.parentId).map((c) => (
                                        <option key={c.id} value={c.id}>{c.name}</option>
                                    ))}
                                </select>
                            </label>
                            <label className="label">Tile summary <span className="hint">optional</span><input className="field" value={d.summary} onChange={(e) => form.setData('summary', e.target.value)} placeholder="9, 12 and 18 mm" /></label>
                        </div>
                        <div className="mt-[18px] text-[13px] font-semibold">Tile color</div>
                        <div className="mt-2 flex flex-wrap gap-2.5">
                            {tileColors.map((t) => (
                                <button key={t.value} type="button" aria-label={t.label} aria-pressed={d.tile_color === t.value} onClick={() => form.setData('tile_color', t.value)} className="btn size-11 rounded-full border-[3px]" style={{ background: t.hex, borderColor: d.tile_color === t.value ? '#111' : '#fff' }} />
                            ))}
                        </div>
                        <div className="mt-[18px] text-[13px] font-semibold">Cover photo</div>
                        <div className="mt-2 flex items-center gap-3">
                            {preview && <LazyImage src={preview} alt="" className="size-16 rounded-[14px] object-cover" />}
                            <Btn size="sm" variant="outline" onClick={() => file.current?.click()}>{preview ? 'Replace photo' : 'Upload photo'}</Btn>
                            <input ref={file} type="file" accept="image/*" className="hidden" aria-label="Cover photo" onChange={(e) => form.setData('cover', e.target.files?.[0] ?? null)} />
                        </div>
                        <ErrorText message={form.errors.cover} />
                        <div className="mt-3">
                            <Switch checked={d.show_on_home} onChange={(v) => form.setData('show_on_home', v)} label="Show as a tile on the home page" />
                        </div>
                        <div className="border-t border-line">
                            <div className="pt-3 pb-2 text-sm font-semibold">How its products are sold</div>
                            <PillGroup options={dozenModes} value={d.dozen_mode} onChange={(v) => form.setData('dozen_mode', v)} />
                            <p className="mt-2 text-xs text-mute">
                                {DOZEN_HINT[d.dozen_mode]}
                                {editing && d.dozen_mode !== editing.dozenMode && d.dozen_mode !== 'off' && ' Prices and open carts of its products are converted when you save.'}
                            </p>
                            <ErrorText message={form.errors.dozen_mode} />
                        </div>
                        <div className="mt-4 flex flex-wrap gap-2">
                            <Btn size="lg" onClick={submit} disabled={form.processing}>{editing ? 'Save category' : 'Add category'}</Btn>
                            {editing && editing.count === 0 && (
                                <button type="button" className="text-sm font-semibold text-danger underline" onClick={() => void dispatch(deleteCategory(editing.id)).unwrap().then(() => edit(null)).catch(() => undefined)}>
                                    Delete
                                </button>
                            )}
                        </div>
                    </Card>
                    <Card>
                        <div className="text-xs font-semibold tracking-[1.2px] text-mute">ON THE HOME PAGE</div>
                        <div className="mt-3 grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-3">
                            {tiles.map((t) => (
                                <div key={t.id} className="relative h-[220px] overflow-hidden rounded-[20px]" style={{ background: t.hex, boxShadow: 'draft' in t ? 'inset 0 0 0 3px #111' : undefined }}>
                                    {t.cover && <LazyImage src={t.cover} alt="" className="absolute inset-3 bottom-[58px] h-[calc(100%-70px)] w-[calc(100%-24px)] rounded-[14px] object-cover" />}
                                    <span className="absolute right-3 bottom-3 left-3 rounded-xl bg-white px-3 py-2 text-sm font-semibold">{t.name}</span>
                                </div>
                            ))}
                        </div>
                    </Card>
                </div>
            </div>
        </>
    );
}
