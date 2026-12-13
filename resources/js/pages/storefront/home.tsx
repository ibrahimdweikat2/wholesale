import { Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { MixCategory, MixProduct, MixRules } from '@/components/lw/mixed-carton-builder';
import { MixedCartonBuilder } from '@/components/lw/mixed-carton-builder';
import { Price } from '@/components/lw/price';
import { CardOrderControl } from '@/components/lw/product-card';
import { ReorderAndQuickOrder } from '@/components/lw/quick-order';
import { SectionTitle } from '@/components/lw/ui';
import { money } from '@/lib/money';
import { cn } from '@/lib/utils';
import type { ProductCardData } from '@/types';

type Props = {
    categories: { name: string; slug: string; cover: string | null; color: string; summary: string }[];
    bestSellers: ProductCardData[];
    newProducts: ProductCardData[];
    mixed: { rules: MixRules; categories: MixCategory[]; products: MixProduct[] };
    recentOrders: { number: string; summary: string }[];
    brands: string[];
    heroImage: string;
};

export default function Home({ categories, bestSellers, newProducts, mixed, recentOrders, brands, heroImage }: Props) {
    const { auth, can, store } = usePage().props;
    const top = bestSellers[0];

    return (
        <>
            <Head title="Wholesale beauty for your store" />

            {/* Hero */}
            <section id="top" className="mx-auto flex max-w-[1280px] flex-wrap items-center gap-14 px-4 pt-14 pb-20 md:px-8 md:pt-[72px]">
                <div className="min-w-0 flex-[1_1_480px]">
                    <p className="mb-[18px] animate-rise text-[13px] font-semibold tracking-[1.5px] text-mute uppercase">For approved retailers only</p>
                    <h1 className="animate-rise font-display text-[52px] leading-[0.98] tracking-[-2px] [animation-delay:80ms] md:text-[76px]">
                        Wholesale beauty for your store, <em>by the piece or the carton.</em>
                    </h1>
                    <p className="mt-6 max-w-[520px] animate-rise text-[19px] leading-normal text-mute [animation-delay:180ms]">
                        Lip gloss, lip oil, hair beads and perfume from {brands.slice(0, 5).join(', ')} and more. Order single pieces, full display boxes and cartons, or mix designs in one carton.
                    </p>
                    <div className="mt-8 flex animate-rise flex-wrap gap-3 [animation-delay:260ms]">
                        {!auth.user ? (
                            <>
                                <Link href="/apply" className="btn inline-flex h-[52px] items-center rounded-full bg-acc px-[26px] text-base font-semibold text-on-acc">
                                    Apply for a wholesale account
                                </Link>
                                <Link href="/login" className="btn inline-flex h-[52px] items-center rounded-full bg-surface px-[26px] text-base font-medium">
                                    Sign in to see prices
                                </Link>
                            </>
                        ) : (
                            <>
                                <Link href="/catalog" className="btn inline-flex h-[52px] items-center rounded-full bg-acc px-[26px] text-base font-semibold text-on-acc">
                                    Browse the catalog
                                </Link>
                                <Link href={can.staff ? '/admin' : '/account'} className="btn inline-flex h-[52px] items-center rounded-full bg-surface px-[26px] text-base font-medium">
                                    {can.staff ? 'Open the back office' : 'Your account'}
                                </Link>
                            </>
                        )}
                    </div>
                    <div className="mt-9 flex animate-rise flex-wrap gap-7 text-sm text-mute [animation-delay:340ms]">
                        <span>
                            <b className="font-semibold text-ink">{store.approvalSla}</b> account approval
                        </span>
                        <span>
                            <b className="font-semibold text-ink">{money(store.minimum)}</b> minimum order
                        </span>
                        <span>
                            Pay by <b className="font-semibold text-ink">card, Zelle or check</b>
                        </span>
                    </div>
                </div>
                <div className="relative min-w-0 flex-[1_1_460px] animate-rise [animation-delay:150ms]">
                    <img src={heroImage} alt="Display box of emilie bunny lip oil keychains in pink" className="block h-[380px] w-full rounded-[28px] bg-surface object-cover md:h-[540px]" />
                    <div className="lift absolute top-10 left-3 w-[230px] rounded-[18px] border border-line bg-canvas px-[18px] py-4 md:-left-6">
                        <div className="text-xs font-medium text-mute">Muxi Lumina · MX488</div>
                        <div className="mt-1 text-xl font-semibold">Display of 12</div>
                        <div className="mt-0.5 text-[13px] text-mute">Carton of 60 displays · 720 pcs</div>
                    </div>
                    <div className="lift absolute right-3 bottom-6 w-[250px] rounded-[18px] border border-line bg-canvas px-[18px] py-4 md:-right-4">
                        <div className="flex justify-between text-[13px] font-medium">
                            <span>Mixed carton</span>
                            <span className="text-mute">
                                18 of {mixed.rules.size}
                            </span>
                        </div>
                        <div className="mt-2.5 h-2 overflow-hidden rounded bg-surface">
                            <div className="h-full w-3/4 bg-ink" />
                        </div>
                        <div className="mt-2 text-xs text-mute">3 lip gloss designs · add 6 more</div>
                    </div>
                </div>
            </section>

            {/* Three ways to order */}
            <section className="bg-surface">
                <div className="mx-auto max-w-[1280px] px-4 py-[88px] md:px-8">
                    <SectionTitle title="Three ways to order" sub="Pick per product. Prices drop as you move from pieces to cartons." />
                    <div className="grid grid-cols-[repeat(auto-fit,minmax(280px,1fr))] gap-5">
                        {[
                            { title: 'By the piece', text: 'Single pieces or packs, for testing a new design or topping up a shelf.', foot: 'Jelly hair beads #238 by the pack', dots: ['var(--lw-accent)'] },
                            { title: 'By the display or carton', text: 'Full display boxes and cartons of one product, at the lowest price per piece.', foot: 'MX488: display of 12, carton of 60 displays', dots: Array(12).fill('var(--lw-ink)') },
                            { title: 'Mixed carton', text: `Up to ${mixed.rules.max} designs in one carton of ${mixed.rules.size}, ${mixed.rules.per} of each, at carton prices.`, foot: 'Carton price on every piece', dots: Array.from({ length: 12 }, (_, i) => `var(--lw-mix-${(Math.floor(i / 3) % 4) + 1})`) },
                        ].map((w) => (
                            <div key={w.title} className="lift flex flex-col gap-3.5 rounded-[22px] bg-canvas p-7">
                                <div className="grid h-[52px] grid-cols-[repeat(6,14px)] content-end gap-[5px]">
                                    {w.dots.map((c, i) => (
                                        <span key={i} className="size-3.5 rounded" style={{ background: c }} />
                                    ))}
                                </div>
                                <h3 className="text-2xl font-semibold">{w.title}</h3>
                                <p className="text-[15px] leading-relaxed text-mute">{w.text}</p>
                                <span className="text-sm font-semibold">{w.foot}</span>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            {/* Categories */}
            <section id="categories" className="mx-auto max-w-[1280px] px-4 py-[88px] md:px-8">
                <SectionTitle title="Shop the catalog" action={<Link href="/catalog" className="text-[15px] font-medium underline">See the full catalog</Link>} />
                <div className="grid grid-cols-[repeat(auto-fit,minmax(240px,1fr))] gap-4">
                    {categories.map((c) => (
                        <Link key={c.slug} href={`/catalog/${c.slug}`} className="lift relative block h-[300px] overflow-hidden rounded-[22px]" style={{ background: c.color }}>
                            {c.cover && <img className="zoom absolute inset-0 size-full object-cover" src={c.cover} alt="" />}
                            <span className="absolute right-3.5 bottom-3.5 left-3.5 flex items-center justify-between gap-2 rounded-2xl bg-canvas px-4 py-3">
                                <span className="text-[17px] font-semibold">{c.name}</span>
                                <span className="truncate text-[13px] text-mute">{c.summary}</span>
                            </span>
                        </Link>
                    ))}
                </div>
            </section>

            {/* Best sellers */}
            {top && (
                <section id="best" className="scroll-mt-6 bg-surface">
                    <div className="mx-auto max-w-[1280px] px-4 py-[88px] md:px-8">
                        <SectionTitle
                            title="Best sellers this month"
                            sub="The products stores reorder most. The ranking refreshes every month."
                            action={<Link href="/catalog?sort=best" className="text-[15px] font-medium underline">See all best sellers</Link>}
                        />
                        <div className="flex flex-wrap items-stretch gap-5">
                            <div className="lift flex min-w-0 flex-[1_1_440px] flex-col gap-3.5 rounded-[28px] bg-canvas p-[18px]">
                                <Link href={`/products/${top.slug}`} className="relative block aspect-[4/3] overflow-hidden rounded-[20px] bg-surface">
                                    {top.image && <img className="zoom size-full object-cover" src={top.image} alt={top.name} />}
                                    <span className="absolute top-3.5 left-3.5 inline-flex items-center gap-2 rounded-full bg-ink py-1.5 pr-3.5 pl-2.5 text-[13px] font-semibold text-canvas">
                                        <span className="font-display text-[22px] leading-none font-normal">#1</span>Most reordered
                                    </span>
                                </Link>
                                <div className="flex flex-wrap items-end justify-between gap-4">
                                    <div className="min-w-0">
                                        <div className="text-xs font-semibold tracking-[1px] text-mute uppercase">{top.brand}</div>
                                        <div className="mt-1 font-display text-[34px] leading-tight">{top.name}</div>
                                        <div className="mt-1.5 text-sm text-mute">
                                            Item {top.itemNumber} · {top.variantsText ?? top.packText}
                                        </div>
                                    </div>
                                    <div className="w-[200px]">{top.units[0] && <CardOrderControl product={top} unit={top.units.find((u) => u.id === top.defaultUnitId) ?? top.units[0]} />}</div>
                                </div>
                            </div>
                            <div className="flex min-w-0 flex-[1_1_500px] flex-col gap-3">
                                {bestSellers.slice(1).map((b, i) => (
                                    <div key={b.id} className="lift flex flex-wrap items-center gap-4 rounded-[20px] bg-canvas py-3 pr-4 pl-3">
                                        {b.image && <img src={b.image} alt="" className="size-[92px] shrink-0 rounded-[14px] object-cover" />}
                                        <span className="w-[52px] shrink-0 font-display text-[40px] leading-none">#{i + 2}</span>
                                        <Link href={`/products/${b.slug}`} className="min-w-0 flex-1">
                                            <div className="text-xs font-semibold tracking-[1px] text-mute uppercase">{b.brand}</div>
                                            <div className="mt-0.5 text-[17px] font-medium hover:underline">{b.name}</div>
                                            <div className="mt-0.5 text-[13px] text-mute">
                                                Item {b.itemNumber} · {b.packText}
                                            </div>
                                        </Link>
                                        <div className="w-full sm:w-[180px]">{b.units[0] && <CardOrderControl product={b} unit={b.units.find((u) => u.id === b.defaultUnitId) ?? b.units[0]} />}</div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                </section>
            )}

            {/* New in the catalog */}
            <section className="mx-auto max-w-[1280px] px-4 py-[88px] md:px-8">
                <SectionTitle
                    title="New in the catalog"
                    sub={can.seePrices ? 'Wholesale prices for your account. Switch between piece and display or carton.' : 'Prices unlock after you sign in to an approved account.'}
                />
                <div className="grid grid-cols-[repeat(auto-fit,minmax(260px,1fr))] gap-5">
                    {newProducts.map((p) => (
                        <NewProductCard key={p.id} product={p} />
                    ))}
                </div>
            </section>

            {/* Mixed carton */}
            {mixed.products.length > 0 && (
                <section id="mixed" className="scroll-mt-6 bg-dark text-on-dark">
                    <MixedCartonBuilder rules={mixed.rules} categories={mixed.categories} products={mixed.products} />
                </section>
            )}

            <ReorderAndQuickOrder recentOrders={recentOrders} />

            {/* Brand strip */}
            <section id="brands" className="marquee-wrap overflow-hidden border-y border-line py-[30px]" aria-label="Brands">
                <div className="flex w-max animate-marquee gap-16 font-display text-[40px]">
                    {[...brands, ...brands].map((b, i) => (
                        <span key={i} aria-hidden={i >= brands.length}>
                            {b}
                        </span>
                    ))}
                </div>
            </section>

            {/* Apply band */}
            {!auth.user && (
                <section id="apply" className="mx-auto max-w-[1280px] scroll-mt-6 px-4 py-24 md:px-8">
                    <div className="flex flex-wrap items-center justify-between gap-10 rounded-[32px] bg-acc p-8 text-on-acc md:p-14">
                        <div className="flex-[1_1_420px]">
                            <h2 className="font-display text-[48px] leading-none tracking-tight md:text-[60px]">Open a wholesale account</h2>
                            <p className="mt-4 max-w-[460px] text-lg leading-normal">Tell us about your store and upload your resale certificate. Once approved, prices and ordering open on your account.</p>
                        </div>
                        <div className="flex flex-[0_1_380px] flex-col gap-3 text-base">
                            {['Apply with your business details', `We verify your store in ${store.approvalSla}`, 'Order at wholesale prices'].map((s, i) => (
                                <div key={s} className="flex items-center gap-3.5">
                                    <span className="inline-flex size-[34px] items-center justify-center rounded-full border-[1.5px] border-on-acc font-semibold">{i + 1}</span>
                                    {s}
                                </div>
                            ))}
                            <Link href="/apply" className="btn mt-2.5 inline-flex h-[52px] items-center justify-center rounded-full bg-on-acc text-base font-semibold text-acc">
                                Start your application
                            </Link>
                        </div>
                    </div>
                </section>
            )}
        </>
    );
}

/** "New in the catalog" card with the piece ↔ display/carton toggle from the Home artboard. */
function NewProductCard({ product }: { product: ProductCardData }) {
    const [unitId, setUnitId] = useState(product.defaultUnitId ?? product.units[0]?.id);
    const unit = product.units.find((u) => u.id === unitId) ?? product.units[0];
    const options = product.units.slice(0, 2);

    return (
        <div className="lift flex flex-col gap-3 rounded-[22px] border border-line bg-canvas p-4">
            <Link href={`/products/${product.slug}`} className="relative block aspect-square overflow-hidden rounded-2xl bg-surface">
                {product.image && <img className="zoom size-full object-cover" src={product.image} alt={product.name} />}
                <span className="absolute top-2.5 left-2.5 rounded-full bg-canvas px-2.5 py-1 text-xs font-medium">{product.deal ?? product.badge?.text ?? product.packText}</span>
            </Link>
            <div className="text-xs font-semibold tracking-[1px] text-mute uppercase">{product.brand}</div>
            <Link href={`/products/${product.slug}`} className="-mt-1.5 text-lg leading-snug font-medium hover:underline">
                {product.name}
            </Link>
            <div className="-mt-1.5 text-xs text-mute">
                Item {product.itemNumber} · {product.variantsText ?? product.packText}
            </div>
            {options.length > 1 && (
                <div className="grid grid-cols-2 rounded-full bg-surface p-1" role="radiogroup" aria-label="Sold as">
                    {options.map((u) => (
                        <button
                            key={u.id}
                            type="button"
                            role="radio"
                            aria-checked={u.id === unitId}
                            onClick={() => setUnitId(u.id)}
                            className={cn('btn h-9 rounded-full text-[13px] font-medium', u.id === unitId ? 'bg-ink text-canvas' : 'text-ink')}
                        >
                            {u.label}
                        </button>
                    ))}
                </div>
            )}
            {unit && (
                <>
                    <div className="flex items-baseline justify-between gap-2">
                        <Price cents={unit.effective ?? unit.price} was={unit.was} className="text-[22px] font-semibold" />
                        <span className="text-right text-[13px] text-mute">per {unit.word}</span>
                    </div>
                    <CardOrderControl product={product} unit={unit} className="mt-auto" />
                </>
            )}
        </div>
    );
}
