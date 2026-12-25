import { CircleCheck, ListPlus, RotateCcw } from 'lucide-react';
import type { ReactNode } from 'react';
import { useAppDispatch } from '@/app/hooks';
import allProducts from '@/assets/all-products.webp';
import stepStore from '@/assets/how-to-start/step-1.webp';
import stepCheck from '@/assets/how-to-start/step-2.webp';
import stepPay from '@/assets/how-to-start/step-3.webp';
import { Head } from '@/components/head';
import { LazyImage } from '@/components/lazy-image';
import { Link } from '@/components/link';
import type { BrandTile } from '@/components/lw/brands';
import { BrandTiles } from '@/components/lw/brands';
import { CategoryTiles } from '@/components/lw/categories';
import { useContact } from '@/components/lw/contact';
import { EinHelp, MinimumHelp, useStoreFacts } from '@/components/lw/explain';
import { Button, ButtonLink, Help, Note } from '@/components/lw/kit';
import { OrderStatus } from '@/components/lw/order-status';
import { CategoryPictures, Posters } from '@/components/lw/posters';
import { ProductCard } from '@/components/lw/product-card';
import { ArrowSwiper } from '@/components/lw/swiper';
import { reorder } from '@/features/cart/cartThunks';
import { useSession } from '@/hooks/use-session';
import { plural } from '@/lib/money';
import { cn } from '@/lib/utils';
import type { CategoryPictureData, PosterData, ProductCardData } from '@/types';

type RecentOrder = {
    number: string;
    date: string;
    count: number;
    status: string;
    statusLabel: string;
    thumbs: { src: string; name: string }[];
};

type Props = {
    posters: { auto: boolean; items: PosterData[] };
    pictures: { auto: boolean; items: CategoryPictureData[] };
    bestSellers: ProductCardData[];
    newProducts: ProductCardData[];
    brands: BrandTile[];
    /** The admin's own picture of all products; null for the ready one. */
    lookPicture: string | null;
    waiting: {
        number: string;
        total: string;
        method: string;
        sent: boolean;
        holdUntil: string | null;
        holdExpired: boolean;
    } | null;
    recentOrders: RecentOrder[];
};

/** The first page. Visitors see the offers, the categories and how to start; stores that buy see their orders first. */
export default function Home(props: Props) {
    const { can } = useSession();

    return (
        <>
            <Head title="Wholesale beauty products" />
            {can.seePrices ? <StoreHome {...props} /> : <VisitorHome {...props} />}
        </>
    );
}

function Titled({ title, href, link, children }: { title: string; href: string; link: string; children: ReactNode }) {
    return (
        <>
            <div className="row spread">
                <h2>{title}</h2>
                <Link href={href} className="font-bold text-link underline">
                    {link}
                </Link>
            </div>
            {children}
        </>
    );
}

/** Up to four products stand side by side; more of them become a swiper that people move. */
function ProductRow({
    label,
    things,
    products,
    tag,
}: {
    label: string;
    /** For the buttons of the swiper: "best sellers". */
    things: string;
    products: ProductCardData[];
    tag?: string;
}) {
    if (products.length > 4) {
        return (
            <ArrowSwiper label={label} things={things} className="product-row mt-6">
                {products.map((p) => (
                    <ProductCard key={p.id} product={p} tag={tag} as="div" />
                ))}
            </ArrowSwiper>
        );
    }

    return (
        <ul className="product-grid mt-6">
            {products.map((p) => (
                <ProductCard key={p.id} product={p} tag={tag} />
            ))}
        </ul>
    );
}

/** `close`: another white section is right above it. */
function BestSellers({ products, close = false }: { products: ProductCardData[]; close?: boolean }) {
    return products.length > 0 ? (
        <section className={cn('page-wrap section', close && 'pt-0!')}>
            <Titled title="Best sellers this month" href="/catalog" link="See all best sellers">
                <ProductRow label="Best sellers this month" things="best sellers" products={products} />
            </Titled>
        </section>
    ) : null;
}

function NewProducts({ products, close }: { products: ProductCardData[]; close: boolean }) {
    return products.length > 0 ? (
        <section className={cn('page-wrap section', close && 'pt-0!')}>
            <Titled title="New products" href="/catalog?sort=newest" link="See all new products">
                <ProductRow label="New products" things="new products" products={products} tag="New" />
            </Titled>
        </section>
    ) : null;
}

function Brands({ brands, close }: { brands: BrandTile[]; close: boolean }) {
    return brands.length > 0 ? (
        <section className={cn('page-wrap section', close && 'pt-0!')}>
            <Titled title="Shop by brand" href="/brands" link="See all brands">
                <div className="mt-6">
                    <BrandTiles brands={brands} />
                </div>
            </Titled>
        </section>
    ) : null;
}

/** The start of the page, the same before and after signing in: the offers, and the categories under them. Without an offer the categories come first. */
function TopPictures({ posters, pictures, className }: Pick<Props, 'posters' | 'pictures'> & { className: string }) {
    return (
        <>
            {posters.items.length > 0 && (
                <div className={className}>
                    <Posters posters={posters.items} auto={posters.auto} />
                </div>
            )}
            {pictures.items.length > 0 && (
                <div className={className}>
                    <CategoryPictures pictures={pictures.items} auto={pictures.auto} later={posters.items.length > 0} />
                </div>
            )}
        </>
    );
}

function VisitorHome({ posters, pictures, bestSellers, newProducts, brands, lookPicture }: Props) {
    const { auth, productCount } = useSession();
    const { pay, sla } = useStoreFacts();
    const { words } = useContact();
    // Registered, but not approved yet: the way to buy is their application, not a second one.
    const start = auth.user
        ? { href: '/account', label: 'See my application' }
        : { href: '/apply', label: 'Open an account' };

    return (
        <>
            {/* The pictures say it for people who see them. */}
            <h1 className="sr-only">Wholesale beauty products for your store or salon</h1>
            <TopPictures posters={posters} pictures={pictures} className="page-wrap posters-row" />

            <section className="page-wrap section doors-row">
                <p className="eyebrow">AMANA Trading &amp; Wholesale</p>
                <h2>Everything you need to fill your shelves</h2>
                <p className="lead mt-2">Where would you like to start?</p>
                <ul className="doors mt-6">
                    <li className="door">
                        <div className="door-visual photo-zoom">
                            <LazyImage src={lookPicture ?? allProducts} alt="" />
                        </div>
                        <h3>I want to look first</h3>
                        <p>See all {productCount} products with photos. You can look without an account.</p>
                        <ButtonLink href="/catalog" kind="secondary">
                            Look at the products
                        </ButtonLink>
                    </li>
                    <li className="door">
                        <div className="door-visual numbers" aria-hidden>
                            {bestSellers.slice(0, 2).map((p, i) => (
                                <p key={p.id}>
                                    <span>
                                        Item <b>{p.itemNumber}</b>
                                    </span>
                                    <span>{i ? '4 dozen' : '6 dozen'}</span>
                                    <CircleCheck size={22} />
                                </p>
                            ))}
                        </div>
                        <h3>I know what I need</h3>
                        <p>
                            Type the item numbers and how many. Everything goes into your cart together. This is for
                            stores with an approved account.
                        </p>
                        <ButtonLink href="/quick-order" kind="secondary">
                            Go to quick order
                        </ButtonLink>
                    </li>
                    <li className="door main">
                        <h3>{auth.user ? 'We are checking your store' : 'I want to buy for my store'}</h3>
                        <p>
                            {auth.user
                                ? 'We email you when your store is approved. Then you see every price and you can order.'
                                : 'Open a wholesale account. When we approve your store, you see every price and you can order.'}
                        </p>
                        <ul className="door-visual promises">
                            {['Free to open', 'A short form, about 3 minutes', `Answer in ${sla}`].map((text) => (
                                <li key={text}>
                                    <CircleCheck size={24} aria-hidden />
                                    <span>{text}</span>
                                </li>
                            ))}
                        </ul>
                        <ButtonLink href={start.href} kind="secondary">
                            {start.label}
                        </ButtonLink>
                    </li>
                </ul>
            </section>

            <section className="page-wrap section">
                <Titled title="What are you looking for?" href="/catalog" link={`See all ${productCount} products`}>
                    <div className="mt-6">
                        <CategoryTiles />
                    </div>
                </Titled>
                <BrandsLink />
            </section>

            <BestSellers products={bestSellers} close />
            <NewProducts products={newProducts} close={bestSellers.length > 0} />

            {!auth.user && (
                <section className="section tinted">
                    <div className="page-wrap">
                        <h2>How to start buying</h2>
                        <ol className="grid-3 mt-6">
                            {[
                                {
                                    title: 'Tell us about your store',
                                    text: 'Fill in one short form. It takes about 3 minutes. You need your EIN (tax number).',
                                    picture: stepStore,
                                    alt: 'The form, with a store name, a tax number and the kind of store.',
                                },
                                {
                                    title: 'We check it',
                                    text: `We email you within ${sla}. Then you can see every price.`,
                                    picture: stepCheck,
                                    alt: 'Your account while you wait: you sent the form, we check your store, then you see prices.',
                                },
                                {
                                    title: 'Order and pay',
                                    text: `${pay ? `Pay by ${pay}. ` : ''}We ship when your payment is confirmed.`,
                                    picture: stepPay,
                                    alt: 'Your cart, and under it the question: how do you want to pay?',
                                },
                            ].map((s, i) => (
                                <li key={s.title} className="card start-step">
                                    <div className="phone-picture">
                                        <span>
                                            <LazyImage src={s.picture} alt={s.alt} />
                                        </span>
                                    </div>
                                    <div className="row top nowrap">
                                        <span className="number-badge" aria-hidden>
                                            {i + 1}
                                        </span>
                                        <div>
                                            <h3>{s.title}</h3>
                                            <p className="mt-2">{s.text}</p>
                                        </div>
                                    </div>
                                </li>
                            ))}
                        </ol>
                        <ButtonLink href="/apply" full="phone" className="mt-6">
                            Open an account
                        </ButtonLink>
                    </div>
                </section>
            )}

            <Brands brands={brands} close={!!auth.user} />

            <section className="page-wrap section">
                <div className="split text-left">
                    <div className="stack">
                        <h2>Questions stores ask us</h2>
                        {words && <p className="lead">Your question is not here? You can {words}.</p>}
                        <div>
                            <ButtonLink href="/help" kind="secondary" full="phone">
                                See all the help
                            </ButtonLink>
                        </div>
                    </div>
                    <div className="stack gap-3">
                        <Help title="Why can’t I see the prices?" open>
                            <p>
                                AMANA sells to stores and salons only. We show prices after we check that you own or run
                                one. Checking is free.
                            </p>
                        </Help>
                        <EinHelp />
                        <MinimumHelp />
                        <DeliveryHelp />
                    </div>
                </div>
            </section>
        </>
    );
}

function DeliveryHelp() {
    const { store } = useSession();

    return (
        <Help title="How long does delivery take?">
            <p>
                Ground shipping takes 3 to 5 business days after your payment is confirmed.
                {store.pickup && ' You can also pick up your order at our warehouse for free.'}
            </p>
        </Help>
    );
}

/** Brands are in the header; on phones this link leads to them. */
const BrandsLink = () => (
    <p className="mt-4 desk:hidden">
        <Link href="/brands" className="more-link font-bold text-link underline">
            See all brands
        </Link>
    </p>
);

function StoreHome({ posters, pictures, bestSellers, newProducts, brands, waiting, recentOrders }: Props) {
    const { auth, can } = useSession();
    const dispatch = useAppDispatch();
    const first = auth.user?.name.split(' ')[0];

    return (
        <>
            <div className="page-wrap section pt-[30px]!">
                <h1>Hello, {first}</h1>
                {waiting && !waiting.sent && (
                    <Note tone="wait" className="mt-6">
                        <b>
                            Order {waiting.number} is waiting for your {payName(waiting.method)}payment of{' '}
                            {waiting.total}.
                        </b>
                        {waiting.holdUntil && <p>We are holding your products until {waiting.holdUntil}.</p>}
                        {waiting.holdExpired && (
                            <p>We are not holding your products any more. Please ask us before you pay.</p>
                        )}
                        <p className="mt-2">
                            <Link href={`/account/orders/${waiting.number}`} className="font-bold text-link underline">
                                {waiting.holdExpired ? 'See the order' : 'See how to pay'}
                            </Link>
                        </p>
                    </Note>
                )}
                <TopPictures posters={posters} pictures={pictures} className="mt-6" />

                {can.order && (
                    <div className="mt-8">
                        <Titled
                            title={recentOrders.length ? 'Order again' : 'Your first order'}
                            href="/account/orders"
                            link="See all my orders"
                        >
                            <ul className="grid-3 mt-4">
                                {recentOrders.map((o) => (
                                    <li key={o.number} className="card">
                                        <div className="row spread">
                                            <h3>{o.number}</h3>
                                            <OrderStatus status={o.status} label={o.statusLabel} />
                                        </div>
                                        <p className="mt-2 text-sm text-mute">
                                            {o.date} · {plural(o.count, 'product')}
                                        </p>
                                        <div className="mt-4 flex gap-2">
                                            {o.thumbs.map((t) => (
                                                <LazyImage key={t.src} src={t.src} alt={t.name} className="thumb" />
                                            ))}
                                        </div>
                                        <Button
                                            kind="secondary"
                                            full
                                            icon={RotateCcw}
                                            className="mt-4"
                                            onClick={() => void dispatch(reorder(o.number))}
                                        >
                                            Add these to my cart
                                        </Button>
                                    </li>
                                ))}
                                <li className="card tinted stack gap-3">
                                    <h3>Know your item numbers?</h3>
                                    <p>
                                        Type the numbers and quantities in one list. It is the fastest way to restock.
                                    </p>
                                    <ButtonLink href="/quick-order" full icon={ListPlus} className="mt-auto">
                                        Open quick order
                                    </ButtonLink>
                                </li>
                            </ul>
                        </Titled>
                    </div>
                )}
            </div>

            <section className="section tinted">
                <div className="page-wrap">
                    <h2>Categories</h2>
                    <div className="mt-6">
                        <CategoryTiles />
                    </div>
                    <BrandsLink />
                </div>
            </section>

            <BestSellers products={bestSellers} />
            <NewProducts products={newProducts} close={bestSellers.length > 0} />
            <Brands brands={brands} close />
        </>
    );
}

const payName = (method: string): string => (method === 'zelle' ? 'Zelle ' : method === 'check' ? 'check ' : '');
