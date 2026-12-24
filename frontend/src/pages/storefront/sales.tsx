import { useState } from 'react';
import { Head } from '@/components/head';
import { LazyImage } from '@/components/lazy-image';
import { ButtonLink, Crumbs, Help } from '@/components/lw/kit';
import { ProductCard } from '@/components/lw/product-card';
import type { ProductCardData, UnitInfo } from '@/types';

type SaleItem = ProductCardData & {
    key: string;
    kind: 'pct' | 'bxgy' | 'carton';
    ends: string;
    saleUnit: UnitInfo;
    salePack: string;
};

type Props = {
    offers: { title: string; detail: string; image: string | null }[];
    kinds: { id: string; name: string; count: number }[];
    items: SaleItem[];
};

const KINDS: Record<string, string> = {
    all: 'All offers',
    pct: 'Lower price',
    bxgy: 'Buy more, get 1 free',
    carton: 'Carton deals',
};

export default function Sales({ offers, kinds, items }: Props) {
    const [kind, setKind] = useState('all');
    const list = items.filter((i) => kind === 'all' || i.kind === kind);

    return (
        <div className="page-wrap pb-[52px]">
            <Head title="Sales" />
            <Crumbs items={[{ label: 'Home', href: '/' }, { label: 'Sales' }]} />
            <h1 className="mt-4">{offers.length ? 'On sale now' : 'Nothing is on sale right now'}</h1>
            <p className="lead mt-2">
                {offers.length
                    ? 'The lower price is already on each product. You do not need a code.'
                    : 'New offers show here and on the home page.'}
            </p>
            {!offers.length && (
                <ButtonLink href="/catalog" className="mt-6">
                    See all products
                </ButtonLink>
            )}

            {offers.length > 0 && (
                <>
                    <ul className="grid-3 mt-6">
                        {offers.map((o) => (
                            <li key={o.title + o.detail} className="card row nowrap">
                                {o.image && (
                                    <LazyImage
                                        src={o.image}
                                        alt=""
                                        className="size-[84px] flex-none rounded-[10px] object-cover"
                                    />
                                )}
                                <div className="min-w-0">
                                    <h2 className="text-[1.1875rem] leading-[1.3]">{o.title}</h2>
                                    <p className="text-mute">{o.detail}</p>
                                </div>
                            </li>
                        ))}
                    </ul>
                    {items.some((i) => i.kind === 'bxgy') && (
                        <Help className="mt-6" title="How does “buy 5 dozen, get 1 free” work?" open>
                            <p>
                                Put 6 dozen of the same product in your cart. You pay for 5. With 12 dozen you pay for
                                10. The cart takes the free dozen off by itself.
                            </p>
                            <p>
                                A product can have one offer at a time. When two offers fit, you get the one that saves
                                you more.
                            </p>
                        </Help>
                    )}
                    {kinds.length > 2 && (
                        <div className="tabs mt-8" role="group" aria-label="Kind of offer">
                            {kinds.map((k) => (
                                <button
                                    key={k.id}
                                    type="button"
                                    aria-pressed={k.id === kind}
                                    onClick={() => setKind(k.id)}
                                >
                                    {KINDS[k.id] ?? k.name} <b>{k.count}</b>
                                </button>
                            ))}
                        </div>
                    )}
                    <ul className="product-grid mt-6">
                        {list.map((i) => (
                            <ProductCard
                                key={i.key}
                                product={i}
                                unitId={i.saleUnit.id}
                                note={i.kind === 'carton' ? `${i.salePack} · ${i.ends}` : i.ends}
                            />
                        ))}
                    </ul>
                </>
            )}
        </div>
    );
}
