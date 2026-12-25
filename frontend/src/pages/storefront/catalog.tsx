import { SlidersHorizontal, X } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { Head } from '@/components/head';
import { CategoryStrip } from '@/components/lw/categories';
import { Button, ButtonLink, CheckRow, Crumbs, Help, SelectField } from '@/components/lw/kit';
import { ProductCard } from '@/components/lw/product-card';
import { useVisit } from '@/hooks/use-visit';
import { plural } from '@/lib/money';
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
    /** `more`: how many "Show more" adds. 0 at the end of the list. */
    products: { data: ProductCardData[]; total: number; more: number };
};

const SOLD_BY: Record<string, string> = {
    single: 'The piece',
    dozen: 'The dozen or box',
    display: 'The display box',
    carton: 'The carton',
};

export default function Catalog({ category, filters, canSortByPrice, facets, products }: Props) {
    const visit = useVisit();
    const list = useRef<HTMLUListElement>(null);
    const shown = useRef(products.data.length);
    const base = category ? `/catalog/${category.slug}` : '/catalog';
    const brand = facets.brands.find((b) => filters.brand.length === 1 && b.id === filters.brand[0]);

    const open = (next: Filters, show?: number) =>
        visit(
            base,
            {
                q: next.q,
                sort: next.sort === 'best' ? '' : next.sort,
                brand: next.brand,
                sold_as: next.sold_as,
                bead_size: next.bead_size,
                color: next.color,
                in_stock: next.in_stock ? 1 : '',
                on_sale: next.on_sale ? 1 : '',
                show,
            },
            { preserveState: true, replace: true },
        );
    const change = (patch: Partial<Filters>) => open({ ...filters, ...patch });

    // After "Show more" the keyboard goes on from the first new product, not from the top of the page.
    useEffect(() => {
        const before = shown.current;
        shown.current = products.data.length;
        if (before && products.data.length > before && document.activeElement?.id === 'show-more') {
            list.current?.children[before]?.querySelector<HTMLElement>('a.name')?.focus({ preventScroll: true });
        }
    }, [products.data.length]);

    const chosen = [
        filters.brand.length,
        filters.sold_as.length,
        filters.bead_size.length,
        filters.color.length,
        filters.in_stock,
        filters.on_sale,
    ].filter(Boolean).length;
    const title =
        category?.name ??
        (filters.q
            ? `Results for “${filters.q}”`
            : (brand?.name ?? (filters.brand.length ? 'Brands' : 'All products')));

    const controls = (
        <div className="filter-row" role="group" aria-label="Filters">
            {facets.brands.length > 1 && (
                <SelectField
                    label="Brand"
                    value={filters.brand[0] ?? ''}
                    onChange={(e) => change({ brand: e.target.value ? [Number(e.target.value)] : [] })}
                >
                    <option value="">All brands</option>
                    {facets.brands.map((b) => (
                        <option key={b.id} value={b.id}>
                            {b.name} ({b.count})
                        </option>
                    ))}
                </SelectField>
            )}
            {facets.soldAs.length > 1 && (
                <SelectField
                    label="Sold by"
                    value={filters.sold_as[0] ?? ''}
                    onChange={(e) => change({ sold_as: e.target.value ? [e.target.value] : [] })}
                >
                    <option value="">Any way</option>
                    {facets.soldAs.map((way) => (
                        <option key={way} value={way}>
                            {SOLD_BY[way] ?? way}
                        </option>
                    ))}
                </SelectField>
            )}
            {category && facets.beadSizes.length > 1 && (
                <SelectField
                    label="Bead size"
                    value={filters.bead_size[0] ?? ''}
                    onChange={(e) => change({ bead_size: e.target.value ? [e.target.value] : [] })}
                >
                    <option value="">All sizes</option>
                    {facets.beadSizes.map((size) => (
                        <option key={size}>{size}</option>
                    ))}
                </SelectField>
            )}
            {category && facets.colors.length > 1 && (
                <SelectField
                    label="Color"
                    value={filters.color[0] ?? ''}
                    onChange={(e) => change({ color: e.target.value ? [e.target.value] : [] })}
                >
                    <option value="">All colors</option>
                    {facets.colors.map((c) => (
                        <option key={c.name}>{c.name}</option>
                    ))}
                </SelectField>
            )}
            <SelectField label="Sort by" value={filters.sort} onChange={(e) => change({ sort: e.target.value })}>
                <option value="best">Best sellers first</option>
                <option value="newest">Newest first</option>
                {canSortByPrice && <option value="price">Lowest price first</option>}
                <option value="item">Item number</option>
            </SelectField>
            <div className="filter-checks">
                {facets.onSaleCount > 0 && (
                    <CheckRow checked={filters.on_sale} onChange={(e) => change({ on_sale: e.target.checked })}>
                        On sale only
                    </CheckRow>
                )}
                <CheckRow checked={filters.in_stock} onChange={(e) => change({ in_stock: e.target.checked })}>
                    In stock only
                </CheckRow>
            </div>
        </div>
    );

    return (
        <div className="page-wrap pb-[52px]">
            <Head title={title} />
            <Crumbs
                items={[
                    { label: 'Home', href: '/' },
                    ...(title === 'All products' ? [] : [{ label: 'All products', href: '/catalog' }]),
                    { label: title },
                ]}
            />
            <h1 className="mt-4">{title}</h1>
            <div className="mt-6">
                <CategoryStrip current={category?.slug ?? null} />
            </div>
            <div className="card tinted mt-6 hidden p-[18px_20px]! desk:block">{controls}</div>
            <Help
                className="mt-6 desk:hidden"
                icon={SlidersHorizontal}
                title={chosen ? `Filter and sort (${chosen} chosen)` : 'Filter and sort'}
            >
                {controls}
            </Help>

            <div className="row spread mt-6">
                <p className="font-bold" role="status">
                    {plural(products.total, 'product')}
                </p>
                {(chosen > 0 || filters.q) && (
                    <Button kind="quiet" icon={X} onClick={() => visit(base)}>
                        {filters.q && !chosen ? 'Clear the search' : 'Clear the filters'}
                    </Button>
                )}
            </div>

            {products.data.length ? (
                <ul ref={list} className="product-grid mt-4">
                    {products.data.map((p) => (
                        <ProductCard key={p.id} product={p} />
                    ))}
                </ul>
            ) : (
                <section className="card mt-4">
                    <h2>{filters.q ? `No products for “${filters.q}”` : 'No products fit these filters'}</h2>
                    <p className="mt-2">
                        {filters.q
                            ? 'Try a shorter word, or the item number on the box.'
                            : 'Take one filter off, or look at everything.'}
                    </p>
                    <ButtonLink href="/catalog" kind="secondary" className="mt-4">
                        See all products
                    </ButtonLink>
                </section>
            )}

            {products.more > 0 && (
                <div className="stack mt-8 items-center">
                    <p>
                        You have seen {products.data.length} of {products.total} products
                    </p>
                    <Button
                        id="show-more"
                        kind="secondary"
                        big
                        full="phone"
                        onClick={() => open(filters, products.data.length + products.more)}
                    >
                        Show {products.more} more products
                    </Button>
                </div>
            )}
        </div>
    );
}
