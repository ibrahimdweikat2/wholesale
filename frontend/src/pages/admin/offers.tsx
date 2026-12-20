import { useAppDispatch } from '@/app/hooks';
import { LazyImage } from '@/components/lazy-image';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { saveOffer, toggleOffer } from '@/features/admin/adminThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { Btn, ErrorText, PillGroup, Switch } from '@/components/lw/ui';
import { AdminTitle, Card } from '@/layouts/admin-layout';
import { money } from '@/lib/money';
import { cn } from '@/lib/utils';

type Target = { id: number; name: string; img: string | null; price?: number; unit?: string; categoryId?: number; brandId?: number; dozen?: boolean; cartonPrice?: number | null };
type Editing = {
    id: number;
    name: string;
    badge: string | null;
    type: string;
    value: string;
    min_qty: number | null;
    target_type: string;
    target_ids: number[];
    unit_scope: string;
    starts_at: string | null;
    ends_at: string | null;
    show_on_sales: boolean;
    mention_in_top_bar: boolean;
    notify_buyers: boolean;
    notified_on: string | null;
};
type Props = {
    offers: { id: number; name: string; what: string; when: string; status: string; color: string; paused: boolean; ended: boolean }[];
    types: { id: string; name: string; valueLabel: string }[];
    targetTypes: { id: string; name: string }[];
    unitScopes: { id: string; name: string }[];
    targets: { products: Target[]; category: Target[]; brand: Target[] };
    editing: Editing | null;
    today: string;
};

/** SuperOffers artboard with the live Sales-card preview. */
export default function Offers({ offers, types, targetTypes, unitScopes, targets, editing, today }: Props) {
    const form = useThunkForm({
        name: editing?.name ?? '',
        badge: editing?.badge ?? '',
        type: editing?.type ?? 'percent',
        value: editing?.value ?? '20',
        min_qty: editing?.min_qty ? String(editing.min_qty) : '',
        target_type: editing?.target_type ?? 'category',
        target_ids: editing?.target_ids ?? [],
        unit_scope: editing?.unit_scope ?? 'any',
        starts_at: editing?.starts_at ?? today,
        ends_at: editing?.ends_at ?? '',
        show_on_sales: editing?.show_on_sales ?? true,
        mention_in_top_bar: editing?.mention_in_top_bar ?? false,
        notify_buyers: editing?.notify_buyers ?? false,
    });
    const d = form.data;
    const type = types.find((t) => t.id === d.type)!;
    const n = parseFloat(d.value || '0') || 0;

    const products = targets.products;
    const hit = products.filter((p) => (d.target_type === 'products' ? d.target_ids.includes(p.id) : d.target_type === 'category' ? d.target_ids.includes(p.categoryId!) : d.target_ids.includes(p.brandId!)));
    // A carton price only works on products that are sold by the carton.
    const usable = d.type === 'carton_price' ? hit.filter((x) => x.cartonPrice) : hit;
    const p = usable[0] ?? hit[0] ?? products[0];
    const noCarton = d.type === 'carton_price' && hit.length > 0 && usable.length === 0;
    const dozen = p?.dozen ? ' dozen' : '';
    const autoBadge = d.type === 'percent' ? `${n}% off` : d.type === 'amount' ? `$${n} off` : d.type === 'buy_x_get_one' ? `Buy ${n}${dozen}, get 1 free` : 'Carton deal';
    let now = p?.price ?? 0;
    let was = p?.price ?? 0;
    let unitTxt = `per ${p?.unit ?? 'unit'}`;
    if (d.type === 'percent') now = Math.round((was * (10000 - n * 100)) / 10000);
    if (d.type === 'amount') now = Math.max(0, was - Math.round(n * 100));
    if (d.type === 'buy_x_get_one') {
        now = n > 0 ? Math.round((was * n) / (n + 1)) : was;
        unitTxt = `per ${p?.unit} when you buy ${n + 1}${dozen}`;
    }
    if (d.type === 'carton_price') {
        was = p?.cartonPrice ?? 0;
        now = Math.round(n * 100);
        unitTxt = 'per carton';
    }

    const chips = targets[d.target_type as keyof typeof targets] ?? [];
    const dispatch = useAppDispatch();
    // The API answers with redirect: /admin/offers (a fresh list).
    const submit = () => void form.submit(saveOffer, { transform: (data) => ({ ...data, id: editing?.id }) });

    return (
        <>
            <Head title="Offers" />
            <AdminTitle
                title="Offers"
                sub="Offers show on the Sales page, on product cards and in the cart. Offers never combine: the best one for the buyer wins."
                action={editing ? <Link href="/admin/offers" className="text-sm font-semibold underline">New offer instead</Link> : undefined}
            />
            <div className="mt-5 flex flex-col items-start gap-[18px] xl:flex-row">
                <div className="flex w-full min-w-0 flex-1 flex-col gap-4">
                    <Card>
                        <h2 className="text-lg font-semibold">{editing ? `Edit ${editing.name}` : 'New offer'}</h2>
                        <div className="mt-3.5 grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3.5">
                            <label className="label"><span>Offer name <span className="hint">only admins see it</span></span><input className="field" value={d.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="e.g. Holiday hair beads" /><ErrorText message={form.errors.name} /></label>
                            <label className="label"><span>Badge on the card <span className="hint">leave empty for automatic</span></span><input className="field" value={d.badge} onChange={(e) => form.setData('badge', e.target.value)} placeholder={autoBadge} /></label>
                        </div>
                        <div className="mt-[18px] text-[13px] font-semibold">Type of offer</div>
                        <div className="mt-2">
                            <PillGroup options={types} value={d.type} onChange={(v) => form.setData('type', v)} />
                        </div>
                        <div className="mt-3.5 grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3.5">
                            <label className="label">{type.valueLabel}<input className="field" inputMode="decimal" value={d.value} onChange={(e) => form.setData('value', e.target.value)} /><ErrorText message={form.errors.value} /></label>
                            <label className="label"><span>Minimum quantity <span className="hint">optional</span></span><input className="field" inputMode="numeric" value={d.min_qty} onChange={(e) => form.setData('min_qty', e.target.value)} placeholder="No minimum" /></label>
                        </div>
                    </Card>
                    <Card>
                        <h2 className="text-lg font-semibold">Applies to</h2>
                        <div className="mt-3">
                            <PillGroup options={targetTypes} value={d.target_type} onChange={(v) => form.setData((prev) => ({ ...prev, target_type: v, target_ids: [] }))} />
                        </div>
                        <div className="mt-3.5 flex max-h-[260px] flex-wrap gap-2 overflow-y-auto">
                            {chips.map((c) => {
                                const on = d.target_ids.includes(c.id);
                                return (
                                    <button
                                        key={c.id}
                                        type="button"
                                        aria-pressed={on}
                                        onClick={() => form.setData('target_ids', on ? d.target_ids.filter((x) => x !== c.id) : [...d.target_ids, c.id])}
                                        className={cn('btn inline-flex h-11 items-center gap-2 rounded-full border-[1.5px] py-0 pr-3.5 pl-1.5 text-sm font-semibold', on ? 'border-[#111] bg-surface' : 'border-[#D9D8D3] bg-white')}
                                    >
                                        {c.img ? <LazyImage src={c.img} alt="" className="size-8 rounded-full object-cover" /> : <span className="w-2" />}
                                        {c.name}
                                    </button>
                                );
                            })}
                        </div>
                        <ErrorText message={form.errors.target_ids} />
                        {noCarton && <ErrorText message="None of these products are sold by the carton, so this offer would not show anywhere." />}
                        {d.type !== 'carton_price' && (
                            <>
                                <div className="mt-[18px] text-[13px] font-semibold">Selling unit</div>
                                <div className="mt-2">
                                    <PillGroup options={unitScopes} value={d.unit_scope} onChange={(v) => form.setData('unit_scope', v)} />
                                </div>
                            </>
                        )}
                    </Card>
                    <Card>
                        <h2 className="text-lg font-semibold">When and where</h2>
                        <div className="mt-3.5 grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3.5">
                            <label className="label">Starts<input className="field" type="date" value={d.starts_at ?? ''} onChange={(e) => form.setData('starts_at', e.target.value)} /></label>
                            <label className="label">Ends<input className="field" type="date" value={d.ends_at ?? ''} onChange={(e) => form.setData('ends_at', e.target.value)} /><ErrorText message={form.errors.ends_at} /></label>
                        </div>
                        <div className="mt-2.5">
                            <Switch checked={d.show_on_sales} onChange={(v) => form.setData('show_on_sales', v)} label="Show on the Sales page" />
                        </div>
                        <div className="border-t border-line">
                            <Switch checked={d.mention_in_top_bar} onChange={(v) => form.setData('mention_in_top_bar', v)} label="Mention it in the home page top bar" hint="Write the message in Home top bar" />
                        </div>
                        <div className="border-t border-line">
                            {editing?.notified_on ? (
                                <p className="pt-3.5 text-sm">
                                    <span className="font-semibold">Buyers were notified on {editing.notified_on}.</span> An offer sends one notification only.
                                </p>
                            ) : (
                                <Switch
                                    checked={d.notify_buyers}
                                    onChange={(v) => form.setData('notify_buyers', v)}
                                    label="Notify buyers"
                                    className="pt-2.5"
                                    hint={`Sends one notification, ${(d.starts_at ?? '') > today ? 'at 9 AM on the first day' : 'as soon as you save'}, to approved buyers who turned them on. It shows the badge and what the offer is on, not the offer name.`}
                                />
                            )}
                        </div>
                    </Card>
                    <div>
                        <Btn size="lg" onClick={submit} disabled={form.processing}>{editing ? 'Save offer' : 'Create offer'}</Btn>
                    </div>
                </div>

                <aside className="flex w-full flex-col gap-4 xl:w-[340px]">
                    <Card>
                        <div className="text-xs font-semibold tracking-[1.2px] text-mute">ON THE SALES PAGE</div>
                        {p && (
                            <div className="mt-3 flex flex-col gap-1.5 rounded-[20px] border border-line p-3">
                                <div className="relative aspect-square overflow-hidden rounded-[14px] bg-surface">
                                    {p.img && <LazyImage src={p.img} alt="" className="size-full object-cover" />}
                                    <span className="absolute top-2 left-2 rounded-full bg-blush px-3 py-1 text-[13px] font-semibold">{d.badge || autoBadge}</span>
                                </div>
                                <span className="text-base font-medium">{p.name}</span>
                                <span className="text-[13px] text-mute">{unitTxt}</span>
                                <span className="flex items-baseline gap-2">
                                    <span className="text-xl font-semibold">{money(now)}</span>
                                    {was > now && <s className="text-sm text-mute">{money(was)}</s>}
                                </span>
                                <span className="text-xs text-mute">{d.ends_at ? `Ends ${new Date(d.ends_at + 'T12:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric' })}` : 'No end date'}</span>
                            </div>
                        )}
                    </Card>
                    <Card>
                        <div className="text-xs font-semibold tracking-[1.2px] text-mute">ALL OFFERS</div>
                        {offers.map((o) => (
                            <div key={o.id} className="flex animate-pop items-center gap-2.5 border-b border-line py-3 last:border-0">
                                <Link href={`/admin/offers?edit=${o.id}`} className="min-w-0 flex-1 text-[13px] leading-snug">
                                    <b className="text-sm font-semibold hover:underline">{o.name}</b>
                                    <span className="block text-mute">{o.what}</span>
                                    <span className="block text-mute">{o.when}</span>
                                </Link>
                                <span className="rounded-full px-2.5 py-1 text-[11px] font-semibold" style={{ background: o.color }}>
                                    {o.status}
                                </span>
                                {!o.ended && (
                                    <button
                                        type="button"
                                        role="switch"
                                        aria-checked={!o.paused}
                                        aria-label={`Turn ${o.name} on or off`}
                                        onClick={() => void dispatch(toggleOffer(o.id))}
                                        className={cn('btn inline-flex h-[26px] w-11 shrink-0 rounded-full p-[3px]', !o.paused ? 'bg-[#111]' : 'bg-[#D9D8D3]')}
                                    >
                                        <span className="size-5 rounded-full bg-white transition-transform" style={{ transform: !o.paused ? 'translateX(18px)' : 'none' }} />
                                    </button>
                                )}
                            </div>
                        ))}
                    </Card>
                </aside>
            </div>
        </>
    );
}
