import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { money } from '@/lib/money';
import { cn } from '@/lib/utils';

export type MixRules = { size: number; max: number; per: number; cross: boolean; mode: string; fixed: number; discount: number };
export type MixCategory = { id: number; name: string; image: string | null; count: number };
export type MixProduct = { id: number; categoryId: number; label: string; short: string; image: string | null; piecePrice: number | null };

const RING = ['var(--lw-mix-1)', 'var(--lw-mix-2)', 'var(--lw-mix-3)', 'var(--lw-mix-4)', '#F2A0B8', '#B9C98A'];

/** "Build a mixed carton" (Home #mixed). Rules come from Admin → Mixed carton rules (docs/05 §4). */
export function MixedCartonBuilder({ rules, categories, products }: { rules: MixRules; categories: MixCategory[]; products: MixProduct[] }) {
    const { can, auth } = usePage().props;
    const [cat, setCat] = useState<number | null>(null);
    const [blocks, setBlocks] = useState<number[]>([]);
    const [busy, setBusy] = useState(false);

    const chosen = useMemo(() => [...new Set(blocks)], [blocks]);
    const count = blocks.length * rules.per;
    const full = count === rules.size;
    const colorOf = (id: number) => RING[chosen.indexOf(id) % RING.length];
    const byId = (id: number) => products.find((p) => p.id === id)!;
    const firstCat = chosen.length ? byId(chosen[0]).categoryId : null;

    const canAdd = (p: MixProduct) =>
        count + rules.per <= rules.size && (chosen.includes(p.id) || chosen.length < rules.max) && (rules.cross || firstCat === null || firstCat === p.categoryId);

    const price = useMemo(() => {
        if (!can.seePrices || blocks.length === 0) {
            return null;
        }
        const base = rules.mode === 'fixed' ? rules.fixed : blocks.reduce((a, id) => a + rules.per * (byId(id).piecePrice ?? 0), 0);
        return Math.round((base * (10000 - rules.discount)) / 10000);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [blocks, rules, can.seePrices]);

    const cells = Array.from({ length: rules.size }, (_, i) => {
        const id = blocks[Math.floor(i / rules.per)];
        return id ? { id, image: byId(id).image, ring: colorOf(id) } : null;
    });

    const submit = () => {
        if (!full) {
            return;
        }
        setBusy(true);
        router.post('/cart/mixed-cartons', { blocks: blocks.map((id) => ({ product_id: id })) }, {
            preserveScroll: true,
            onSuccess: () => setBlocks([]),
            onFinish: () => setBusy(false),
        });
    };

    const items = products.filter((p) => p.categoryId === cat);

    return (
        <div className="mx-auto flex max-w-[1280px] flex-wrap items-center gap-14 px-4 py-24 md:px-8">
            <div className="min-w-0 flex-[1_1_420px]">
                <p className="mb-3.5 text-[13px] font-semibold tracking-[1.5px] uppercase opacity-75">New</p>
                <h2 className="font-display text-[48px] leading-none tracking-tight md:text-[60px]">Build a mixed carton</h2>
                <p className="mt-5 max-w-[480px] text-lg leading-relaxed opacity-85">
                    Mix up to {rules.max} products in one carton of {rules.size}, {rules.per} of each. Pick a category first, then add its products. You pay the carton price on every piece.
                </p>
                <p className="mt-7 mb-2.5 text-[13px] font-semibold tracking-[1px] uppercase opacity-75">1 · Choose a category</p>
                <div className="flex flex-wrap gap-2.5">
                    {categories.map((c) => {
                        const on = cat === c.id;
                        const inCarton = blocks.filter((id) => byId(id).categoryId === c.id).length * rules.per;
                        return (
                            <button
                                key={c.id}
                                type="button"
                                aria-pressed={on}
                                onClick={() => setCat(c.id)}
                                className={cn('btn inline-flex h-[52px] items-center gap-2.5 rounded-full border-[1.5px] py-0 pr-[18px] pl-1.5 text-[15px] font-semibold', on ? 'border-on-dark bg-on-dark text-dark' : 'border-white/35 text-on-dark')}
                            >
                                {c.image && <img src={c.image} alt="" className="size-10 rounded-full object-cover" />}
                                {c.name}
                                <span className="text-xs font-medium opacity-75">{inCarton ? `${inCarton} in carton` : `${c.count} products`}</span>
                            </button>
                        );
                    })}
                </div>
                <p className="mt-6 mb-2.5 text-[13px] font-semibold tracking-[1px] uppercase opacity-75">
                    2 · Add products{cat ? ` · ${categories.find((c) => c.id === cat)?.name}` : ''}
                </p>
                {!cat && <p className="text-[15px] opacity-70">Choose a category to see its products.</p>}
                <div className="flex flex-wrap gap-2.5">
                    {items.map((p) => {
                        const n = blocks.filter((b) => b === p.id).length * rules.per;
                        const ok = canAdd(p);
                        return (
                            <button
                                key={p.id}
                                type="button"
                                disabled={!ok}
                                onClick={() => setBlocks([...blocks, p.id])}
                                className={cn('btn inline-flex h-11 animate-pop items-center gap-2 rounded-full border py-0 pr-4 pl-1 text-sm font-medium text-on-dark', n ? 'border-on-dark bg-white/10' : 'border-white/35')}
                            >
                                {p.image && <img src={p.image} alt="" className="size-[34px] rounded-full object-cover" style={{ outline: n ? `2px solid ${colorOf(p.id)}` : 'none' }} />}
                                {n ? `${n} × ` : '+ '}
                                {p.label}
                            </button>
                        );
                    })}
                </div>
                <button type="button" onClick={() => setBlocks([])} className="mt-4 h-11 text-sm text-on-dark underline">
                    Empty the carton
                </button>
            </div>

            <div className="min-w-0 flex-[1_1_420px] rounded-[28px] bg-canvas p-6 text-ink md:p-7">
                <div className="flex items-baseline justify-between">
                    <span className="text-xl font-semibold">Your mixed carton</span>
                    <span className="text-[15px] text-mute">
                        {count} of {rules.size} pieces
                    </span>
                </div>
                <div className="mt-5 grid gap-2" style={{ gridTemplateColumns: `repeat(${rules.size > 24 ? 8 : 6}, minmax(0, 1fr))` }}>
                    {cells.map((c, i) => (
                        <span
                            key={i}
                            className="relative block aspect-square overflow-hidden rounded-[10px]"
                            style={c ? { background: 'var(--lw-surface)', border: `2px solid ${c.ring}` } : { border: '1px dashed var(--lw-line)' }}
                        >
                            {c?.image && <img src={c.image} alt="" className="absolute inset-0 size-full animate-pop object-cover" />}
                        </span>
                    ))}
                </div>
                <div className="mt-4 flex min-h-11 flex-wrap gap-2">
                    {chosen.map((id) => (
                        <span key={id} className="inline-flex items-center gap-2 rounded-full border border-line py-1 pr-3 pl-1 text-[13px]">
                            {byId(id).image && <img src={byId(id).image!} alt="" className="size-[34px] rounded-full object-cover" />}
                            <span className="size-2.5 rounded-[3px]" style={{ background: colorOf(id) }} />
                            {blocks.filter((b) => b === id).length * rules.per} × {byId(id).short}
                            <button type="button" className="ml-1 text-mute hover:text-ink" aria-label={`Remove ${byId(id).short}`} onClick={() => setBlocks(blocks.filter((b) => b !== id))}>
                                ×
                            </button>
                        </span>
                    ))}
                </div>
                <div className="mt-4 flex flex-wrap items-center justify-between gap-4">
                    <span className="text-sm text-mute">
                        {full ? 'Full. Add it to your order.' : count === 0 ? 'Choose a category, then add products.' : `Add ${rules.size - count} more pieces to fill it.`}
                        {price !== null && <b className="ml-2 text-ink">{money(price)}</b>}
                    </span>
                    {can.order ? (
                        <button
                            type="button"
                            onClick={submit}
                            disabled={!full || busy}
                            className={cn('btn h-12 rounded-full px-[22px] text-[15px] font-semibold', full ? 'bg-acc text-on-acc' : 'bg-surface text-mute')}
                        >
                            {full ? 'Add mixed carton' : 'Carton not full'}
                        </button>
                    ) : (
                        <Link href={auth.user ? '/account' : '/login'} className="btn inline-flex h-12 items-center rounded-full bg-surface px-[22px] text-[15px] font-semibold">
                            {auth.user ? 'Ordering opens after approval' : 'Sign in to order'}
                        </Link>
                    )}
                </div>
            </div>
        </div>
    );
}
