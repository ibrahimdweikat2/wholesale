import { Head, useForm } from '@inertiajs/react';
import { Btn, PillGroup, Switch } from '@/components/lw/ui';
import { AdminTitle, Card } from '@/layouts/admin-layout';
import { money } from '@/lib/money';

type Props = {
    rules: { size: number; max: number; per: number; cross: boolean; mode: string; fixed: number; discount: number };
    categories: { id: number; name: string; count: number; allowed: boolean; color: string }[];
    products: { id: number; sku: string; name: string; categoryId: number; img: string | null; fits: boolean; groundOnly: boolean }[];
};

const RINGS = ['#7FCFB3', '#F2A97C', '#E5CF5E', '#88B7E0', '#F2A0B8', '#B9C98A'];

/** AdminMixRules artboard with the live "What buyers see" preview. */
export default function MixedCartons({ rules, categories, products }: Props) {
    const form = useForm({
        size: rules.size,
        max: rules.max,
        cross: rules.cross,
        mode: rules.mode,
        fixed: (rules.fixed / 100).toFixed(2),
        discount: String(rules.discount / 100),
        categories: categories.filter((c) => c.allowed).map((c) => c.id),
        products: products.filter((p) => p.fits).map((p) => p.id),
    });
    const d = form.data;
    const per = d.size / d.max;
    const eligible = products.filter((p) => d.categories.includes(p.categoryId) && d.products.includes(p.id) && !p.groundOnly);
    let pick = eligible;
    if (!d.cross && eligible.length) pick = eligible.filter((p) => p.categoryId === eligible[0].categoryId);
    const chosen = pick.slice(0, d.max).map((p, i) => ({ ...p, ring: RINGS[i] }));
    const cells = Array.from({ length: d.size }, (_, i) => chosen[Math.floor(i / per)] ?? null);

    const toggle = (key: 'categories' | 'products', id: number) => form.setData(key, d[key].includes(id) ? d[key].filter((x) => x !== id) : [...d[key], id]);

    const save = () => {
        form.transform((data) => ({
            ...data,
            fixed: Math.round(parseFloat(String(data.fixed) || '0') * 100),
            discount: Math.round(parseFloat(String(data.discount) || '0') * 100),
        }));
        form.put('/admin/mixed-cartons', { preserveScroll: true });
    };

    return (
        <>
            <Head title="Mixed carton rules" />
            <AdminTitle title="Mixed carton rules" sub="Set how buyers fill one carton with several products." action={<Btn size="lg" onClick={save} disabled={form.processing}>{form.isDirty ? 'Save rules' : 'Saved'}</Btn>} />
            <div className="mt-5 flex flex-col items-start gap-[18px] xl:flex-row">
                <div className="flex w-full min-w-0 flex-1 flex-col gap-4">
                    <Card>
                        <h2 className="text-lg font-semibold">Carton size</h2>
                        <div className="mt-3">
                            <PillGroup options={[12, 24, 36, 48].map((n) => ({ id: n, name: `${n} pcs` }))} value={d.size} onChange={(v) => form.setData('size', v)} />
                        </div>
                        <h2 className="mt-[22px] text-lg font-semibold">Products per carton</h2>
                        <div className="mt-3">
                            <PillGroup options={[2, 3, 4, 6].map((n) => ({ id: n, name: `Up to ${n}` }))} value={d.max} onChange={(v) => form.setData('max', v)} />
                        </div>
                        <div className="mt-3.5 rounded-[14px] bg-surface px-3.5 py-3 text-sm">
                            Each product fills <b>{per} pieces</b>. Buyers pick up to {d.max} products for a {d.size}-piece carton.
                        </div>
                    </Card>
                    <Card>
                        <h2 className="mb-1.5 text-lg font-semibold">What can go in</h2>
                        <Switch checked={d.cross} onChange={(v) => form.setData('cross', v)} label="Mix across categories" hint="Lip gloss and hair beads in the same carton" />
                        {categories.map((c) => (
                            <div key={c.id} className="border-t border-line">
                                <Switch
                                    checked={d.categories.includes(c.id)}
                                    onChange={() => toggle('categories', c.id)}
                                    label={
                                        <span className="flex items-center gap-2.5">
                                            <span className="size-3.5 rounded-full" style={{ background: c.color }} />
                                            {c.name}
                                            <span className="font-normal text-mute">{c.count} products</span>
                                        </span>
                                    }
                                />
                            </div>
                        ))}
                    </Card>
                    <Card>
                        <h2 className="text-lg font-semibold">Price</h2>
                        <div className="mt-3">
                            <PillGroup options={[{ id: 'sum', name: 'Sum of piece prices' }, { id: 'fixed', name: 'Fixed price per carton' }]} value={d.mode} onChange={(v) => form.setData('mode', v)} />
                        </div>
                        <div className="mt-3.5 grid gap-3 sm:grid-cols-2">
                            {d.mode === 'fixed' && (
                                <label className="label">
                                    Carton price ($)
                                    <input className="field" inputMode="decimal" value={d.fixed} onChange={(e) => form.setData('fixed', e.target.value)} />
                                </label>
                            )}
                            <label className="label">
                                Extra discount on mixed cartons (%)
                                <input className="field" inputMode="decimal" value={d.discount} onChange={(e) => form.setData('discount', e.target.value)} />
                            </label>
                        </div>
                        {d.mode === 'sum' && <p className="mt-3 text-[13px] text-mute">Each piece is charged at its carton-tier price (or display price if the product has no carton).</p>}
                    </Card>
                    <Card>
                        <h2 className="text-lg font-semibold">
                            Products that fit <span className="text-sm font-normal text-mute">{eligible.length} on</span>
                        </h2>
                        <div className="mt-3 grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-2.5">
                            {products.map((p) => (
                                <div key={p.id} className="flex items-center gap-2.5 rounded-[14px] border border-line p-2" style={{ opacity: d.categories.includes(p.categoryId) && !p.groundOnly ? 1 : 0.45 }}>
                                    {p.img && <img src={p.img} alt="" className="size-11 rounded-[10px] object-cover" />}
                                    <span className="min-w-0 flex-1 text-[13px] leading-tight">
                                        <b className="font-semibold">{p.sku}</b>
                                        <span className="block text-mute">{p.name}</span>
                                    </span>
                                    <Switch className="min-h-0" checked={d.products.includes(p.id)} onChange={() => toggle('products', p.id)} label="" />
                                </div>
                            ))}
                        </div>
                    </Card>
                </div>

                <aside className="flex w-full flex-col gap-4 rounded-3xl bg-[#111] p-[22px] text-white xl:sticky xl:top-6 xl:w-[360px]">
                    <div className="text-xs font-semibold tracking-[1.2px] text-[#D9D8D3]">WHAT BUYERS SEE</div>
                    <div className="font-display text-3xl leading-tight">Build a mixed carton of {d.size}</div>
                    <div className="grid gap-1.5 rounded-[18px] bg-white p-2.5" style={{ gridTemplateColumns: `repeat(${d.size > 24 ? 8 : 6}, minmax(0, 1fr))` }}>
                        {cells.map((c, i) => (
                            <span key={i} className="aspect-square rounded-lg bg-[#F3F1EC] bg-cover bg-center" style={{ backgroundImage: c?.img ? `url(${c.img})` : undefined, boxShadow: `inset 0 0 0 2px ${c?.ring ?? '#E6E6E2'}` }} />
                        ))}
                    </div>
                    <div className="flex flex-col gap-2">
                        {chosen.map((c) => (
                            <div key={c.id} className="flex items-center gap-2.5 text-sm">
                                <span className="size-3.5 rounded" style={{ background: c.ring }} />
                                <span className="flex-1">
                                    {c.sku} · {c.name}
                                </span>
                                <span className="text-[#D9D8D3]">{per} pcs</span>
                            </div>
                        ))}
                    </div>
                    <div className="text-[13px] leading-normal text-[#D9D8D3]">
                        {d.cross ? 'Buyers can mix any allowed category in one carton.' : 'Every product in a carton must come from the same category.'}
                        {d.mode === 'fixed' && ` Fixed price ${money(Math.round(parseFloat(d.fixed || '0') * 100))} per carton.`}
                    </div>
                </aside>
            </div>
        </>
    );
}
