import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { useVisit } from '@/hooks/use-visit';
import { SlidersHorizontal } from 'lucide-react';
import { useState } from 'react';
import { ProductCard } from '@/components/lw/product-card';
import { cn } from '@/lib/utils';
import type { ProductCardData } from '@/types';

type Filters = {
    q: string;
    sort: string;
    brand: number[];
    sold_as: string[];
    bead_size: string[];
    color: string[];
    in_stock: boolean;
    on_sale: boolean;
};

type Props = {
    category: { name: string; slug: string } | null;
    tabs: { name: string; slug: string; count: number }[];
    allCount: number;
    filters: Filters;
    /** Only for people who see prices. */
    canSortByPrice: boolean;
    facets: {
        brands: { id: number; name: string; count: number }[];
        soldAs: string[];
        beadSizes: string[];
        colors: { name: string; hex: string }[];
        onSaleCount: number;
    };
    products: { data: ProductCardData[]; total: number; currentPage: number; lastPage: number; prev: string | null; next: string | null };
};

const SOLD_AS: Record<string, string> = { single: 'Single piece or bottle', dozen: 'By the dozen', display: 'Display box', carton: 'Carton' };

export default function Catalog({ category, tabs, allCount, filters, canSortByPrice, facets, products }: Props) {
    const [showFilters, setShowFilters] = useState(false);
    const visit = useVisit();
    const base = category ? `/catalog/${category.slug}` : '/catalog';

    const apply = (patch: Partial<Filters>) => {
        const next = { ...filters, ...patch };
        const query: Record<string, unknown> = {};
        if (next.q) query.q = next.q;
        if (next.sort && next.sort !== 'best') query.sort = next.sort;
        if (next.brand.length) query.brand = next.brand;
        if (next.sold_as.length) query.sold_as = next.sold_as;
        if (next.bead_size.length) query.bead_size = next.bead_size;
        if (next.color.length) query.color = next.color;
        if (next.in_stock) query.in_stock = 1;
        if (next.on_sale) query.on_sale = 1;
        visit(base, query, { preserveState: true, replace: true });
    };

    const toggle = <K extends 'brand' | 'sold_as' | 'bead_size' | 'color'>(key: K, value: Filters[K][number]) => {
        const list = filters[key] as (typeof value)[];
        apply({ [key]: list.includes(value) ? list.filter((v) => v !== value) : [...list, value] } as Partial<Filters>);
    };

    const check = (on: boolean, label: React.ReactNode, onChange: () => void) => (
        <label className="flex min-h-8 items-center gap-2.5 text-sm">
            <input type="checkbox" checked={on} onChange={onChange} className="size-[18px]" />
            {label}
        </label>
    );

    const title = category?.name ?? (filters.q ? `Results for “${filters.q}”` : 'All products');

    return (
        <main className="mx-auto max-w-[1280px] px-4 pt-8 pb-20 md:px-8">
            <Head title={title} />
            <div className="text-[13px] text-mute">
                <Link href="/">Home</Link> / <Link href="/catalog">Catalog</Link>
                {category && ` / ${category.name}`}
            </div>
            <div className="mt-2.5 flex flex-wrap items-end justify-between gap-4">
                <h1 className="font-display text-[44px] leading-none tracking-tight md:text-[56px]">
                    {title} <span className="font-sans text-[22px] text-mute">{products.total} items</span>
                </h1>
                <div className="flex items-center gap-3">
                    <button type="button" onClick={() => setShowFilters(!showFilters)} className="btn inline-flex h-11 items-center gap-2 rounded-full border border-[#D9D8D3] px-4 text-sm font-semibold md:hidden" aria-expanded={showFilters}>
                        <SlidersHorizontal className="size-4" aria-hidden /> Filters
                    </button>
                    <label className="flex items-center gap-2.5 text-sm font-medium">
                        Sort by
                        <select className="h-11 rounded-full border border-[#D9D8D3] bg-canvas px-3.5 text-sm" value={filters.sort} onChange={(e) => apply({ sort: e.target.value })}>
                            <option value="best">Best selling</option>
                            <option value="newest">Newest</option>
                            {canSortByPrice && <option value="price">Price, low to high</option>}
                            <option value="item">Item number</option>
                        </select>
                    </label>
                </div>
            </div>

            <div className="mt-5 flex gap-2.5 overflow-x-auto pb-1">
                {[{ name: 'All products', slug: '', count: allCount }, ...tabs].map((t) => {
                    const on = (category?.slug ?? '') === t.slug;
                    return (
                        <Link
                            key={t.slug || 'all'}
                            href={t.slug ? `/catalog/${t.slug}` : '/catalog'}
                            preserveScroll
                            className={cn('btn inline-flex h-11 shrink-0 items-center gap-1.5 rounded-full border px-[18px] text-sm font-semibold', on ? 'border-ink bg-ink text-canvas' : 'border-[#D9D8D3]')}
                        >
                            {t.name}
                            <span className="font-normal opacity-70">{t.count}</span>
                        </Link>
                    );
                })}
            </div>

            <div className="mt-7 flex flex-col gap-8 md:flex-row md:items-start">
                <aside className={cn('flex-col gap-5 md:flex md:w-[260px] md:shrink-0', showFilters ? 'flex' : 'hidden')} aria-label="Filters">
                    {facets.brands.length > 0 && (
                        <div>
                            <h2 className="mb-2 text-[15px] font-semibold">Brand</h2>
                            {facets.brands.map((b) => (
                                <div key={b.id}>{check(filters.brand.includes(b.id), <>{b.name} <span className="text-mute">({b.count})</span></>, () => toggle('brand', b.id))}</div>
                            ))}
                        </div>
                    )}
                    {facets.soldAs.length > 1 && (
                        <div className="border-t border-line pt-4">
                            <h2 className="mb-2 text-[15px] font-semibold">Sold as</h2>
                            {facets.soldAs.map((id) => (
                                <span key={id}>{check(filters.sold_as.includes(id), SOLD_AS[id], () => toggle('sold_as', id))}</span>
                            ))}
                        </div>
                    )}
                    {facets.beadSizes.length > 0 && (
                        <div className="border-t border-line pt-4">
                            <h2 className="mb-2.5 text-[15px] font-semibold">Bead size</h2>
                            <div className="flex flex-wrap gap-2">
                                {facets.beadSizes.map((s) => {
                                    const on = filters.bead_size.includes(s);
                                    return (
                                        <button key={s} type="button" aria-pressed={on} onClick={() => toggle('bead_size', s)} className={cn('btn h-9 rounded-full border px-3.5 text-[13px]', on ? 'border-ink bg-ink text-canvas' : 'border-[#D9D8D3]')}>
                                            {s}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    )}
                    {facets.colors.length > 0 && (
                        <div className="border-t border-line pt-4">
                            <h2 className="mb-2.5 text-[15px] font-semibold">Color</h2>
                            <div className="flex flex-wrap gap-2">
                                {facets.colors.map((c) => {
                                    const on = filters.color.includes(c.name);
                                    return (
                                        <button
                                            key={c.name}
                                            type="button"
                                            title={c.name}
                                            aria-label={c.name}
                                            aria-pressed={on}
                                            onClick={() => toggle('color', c.name)}
                                            className={cn('btn size-7 rounded-full shadow-[inset_0_0_0_1px_rgba(0,0,0,.15)]', on && 'ring-2 ring-ink ring-offset-2')}
                                            style={{ background: c.hex }}
                                        />
                                    );
                                })}
                            </div>
                        </div>
                    )}
                    <div className="border-t border-line pt-4">
                        {check(filters.in_stock, 'In stock only', () => apply({ in_stock: !filters.in_stock }))}
                        {check(filters.on_sale, <>On sale <span className="text-mute">({facets.onSaleCount})</span></>, () => apply({ on_sale: !filters.on_sale }))}
                    </div>
                    {(filters.brand.length > 0 || filters.sold_as.length > 0 || filters.color.length > 0 || filters.bead_size.length > 0 || filters.in_stock || filters.on_sale || filters.q) && (
                        <button type="button" className="self-start text-sm font-semibold underline" onClick={() => visit(base)}>
                            Clear all filters
                        </button>
                    )}
                </aside>

                <div className="min-w-0 flex-1">
                    {products.data.length === 0 ? (
                        <div className="rounded-[20px] bg-surface p-10 text-center text-[15px] text-mute">No products match these filters.</div>
                    ) : (
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-[repeat(auto-fill,minmax(220px,1fr))] sm:gap-[18px]">
                            {products.data.map((p) => (
                                <ProductCard key={p.id} product={p} />
                            ))}
                        </div>
                    )}
                    {products.lastPage > 1 && (
                        <nav className="mt-8 flex items-center justify-center gap-3 text-sm" aria-label="Pages">
                            {products.prev && (
                                <Link href={products.prev} preserveScroll={false} className="btn rounded-full border border-ink px-4 py-2 font-semibold">
                                    Previous
                                </Link>
                            )}
                            <span className="text-mute">
                                Page {products.currentPage} of {products.lastPage}
                            </span>
                            {products.next && (
                                <Link href={products.next} className="btn rounded-full border border-ink px-4 py-2 font-semibold">
                                    Next
                                </Link>
                            )}
                        </nav>
                    )}
                </div>
            </div>
        </main>
    );
}
