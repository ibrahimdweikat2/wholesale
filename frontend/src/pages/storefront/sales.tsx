import { Head } from '@/components/head';
import { LazyImage } from '@/components/lazy-image';
import { Link } from '@/components/link';
import { PushInvite } from '@/components/push-settings';
import { useSession } from '@/hooks/use-session';
import { useState } from 'react';
import { CardOrderControl } from '@/components/lw/product-card';
import { PillGroup } from '@/components/lw/ui';
import { money } from '@/lib/money';
import type { ProductCardData, UnitInfo } from '@/types';

type SaleItem = ProductCardData & {
    key: string;
    kind: 'pct' | 'bxgy' | 'carton';
    saleBadge: string;
    ends: string;
    saleUnit: UnitInfo;
    salePack: string;
    salePrice?: { now: number; was: number };
};

export default function Sales({ headline, kinds, items, heroImages }: { headline: string[]; kinds: { id: string; name: string; count: number }[]; items: SaleItem[]; heroImages: string[] }) {
    const { store } = useSession();
    const [kind, setKind] = useState('all');
    const list = items.filter((i) => kind === 'all' || i.kind === kind);

    return (
        <main className="mx-auto max-w-[1280px] px-4 pt-7 pb-20 md:px-8">
            <Head title="Sales" />
            <section className="flex flex-wrap items-center gap-8 rounded-[28px] bg-blush p-7 text-[#111] md:p-10">
                <div className="min-w-0 flex-[1_1_460px]">
                    <div className="text-xs font-semibold tracking-[1.5px]">SALES THIS MONTH</div>
                    <h1 className="mt-3 font-display text-[48px] leading-none tracking-tight md:text-[64px]">
                        Wholesale prices, <em>cut further.</em>
                    </h1>
                    <p className="mt-4 max-w-[520px] text-[17px] leading-normal">Offers for approved accounts. Each one runs until the date on the card or until stock runs out.</p>
                    <div className="mt-[22px] flex flex-wrap gap-2">
                        {headline.map((h) => (
                            <span key={h} className="rounded-full bg-white px-4 py-2.5 text-sm font-semibold">
                                {h}
                            </span>
                        ))}
                    </div>
                </div>
                {heroImages.length > 0 && (
                    <div className="grid min-w-0 flex-[1_1_360px] grid-cols-2 gap-3">
                        {heroImages.map((src, i) => (
                            <LazyImage priority key={src} src={src} alt="" className="block aspect-[3/4] w-full rounded-[20px] object-cover" style={{ marginTop: i === 1 ? 32 : 0 }} />
                        ))}
                    </div>
                )}
            </section>

            <PushInvite className="mt-6" />

            <div className="mt-8 flex flex-wrap items-center justify-between gap-3">
                <PillGroup options={kinds} value={kind} onChange={setKind} />
                <span className="text-sm text-mute">Offers do not combine. Free shipping over {money(store.freeShipping)} still applies.</span>
            </div>

            {list.length === 0 ? (
                <div className="mt-6 rounded-[22px] bg-surface p-10 text-center text-mute">No offers of this kind right now.</div>
            ) : (
                <div className="mt-[22px] grid grid-cols-[repeat(auto-fill,minmax(280px,1fr))] gap-5">
                    {list.map((it) => (
                        <div key={it.key} className="lift flex animate-pop flex-col gap-2 rounded-[22px] border border-line p-3.5">
                            <Link href={`/products/${it.slug}`} className="relative block aspect-[4/3] overflow-hidden rounded-2xl bg-surface">
                                {it.image && <LazyImage src={it.image} alt={it.name} className="zoom size-full object-cover" />}
                                <span className="absolute top-2.5 left-2.5 rounded-full bg-blush px-3 py-1.5 text-[13px] font-semibold text-[#111]">{it.saleBadge}</span>
                                <span className="absolute top-2.5 right-2.5 rounded-full bg-white px-2.5 py-1.5 text-xs font-semibold text-[#111]">{it.ends}</span>
                            </Link>
                            <span className="text-[11px] font-semibold tracking-[1px] text-mute uppercase">
                                {it.brand} · {it.itemNumber}
                            </span>
                            <Link href={`/products/${it.slug}`} className="text-[17px] leading-snug font-medium hover:underline">
                                {it.name}
                                {it.kind === 'carton' ? ', full carton' : ''}
                            </Link>
                            <span className="text-[13px] text-mute">{it.salePack}</span>
                            <span className="flex items-baseline gap-2.5">
                                {it.salePrice ? (
                                    <>
                                        <span className="text-[22px] font-semibold">{money(it.salePrice.now)}</span>
                                        <span className="text-[13px] text-mute">/ {it.saleUnit.word}</span>
                                        <s className="text-[15px] text-mute">{money(it.salePrice.was)}</s>
                                    </>
                                ) : (
                                    <span className="blur-price text-[22px] font-semibold">$00.00</span>
                                )}
                            </span>
                            <CardOrderControl product={it} unit={it.units.find((u) => u.id === it.saleUnit.id) ?? it.saleUnit} className="mt-auto" />
                        </div>
                    ))}
                </div>
            )}

            <div className="mt-9 flex flex-wrap items-center justify-between gap-4 rounded-[22px] bg-surface px-7 py-6">
                <span className="text-base">Looking for something not on sale? The full catalog has every product.</span>
                <Link href="/catalog" className="btn inline-flex h-12 items-center rounded-full bg-ink px-[22px] text-[15px] font-semibold text-canvas">
                    See the full catalog
                </Link>
            </div>
        </main>
    );
}
