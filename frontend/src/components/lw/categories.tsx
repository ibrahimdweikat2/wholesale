import { LayoutGrid } from 'lucide-react';
import { LazyImage } from '@/components/lazy-image';
import { Link } from '@/components/link';
import { ArrowSwiper } from '@/components/lw/swiper';
import { useSession } from '@/hooks/use-session';
import { plural } from '@/lib/money';
import { cn } from '@/lib/utils';

/** One photo, or four small ones. */
function TilePhoto({ images }: { images: string[] }) {
    return (
        <div className="photo-zoom">
            {images.length >= 4 ? (
                <div className="tile-mosaic">
                    {images.slice(0, 4).map((src) => (
                        <LazyImage key={src} src={src} alt="" />
                    ))}
                </div>
            ) : (
                images[0] && <LazyImage src={images[0]} alt="" />
            )}
        </div>
    );
}

/** The categories with photos, on the home page: four in view (two on a phone), the rest beside them. */
export function CategoryTiles() {
    const { categories, productCount } = useSession();
    const mix = [...categories].reverse().flatMap((c) => c.images.slice(0, 1));

    return (
        <ArrowSwiper label="Categories" things="categories" className="category-row">
            {[
                ...categories.map((c) => (
                    <Link key={c.slug} href={`/catalog/${c.slug}`} className="category-tile">
                        <TilePhoto images={c.images} />
                        <span>
                            {c.name}
                            <small>{plural(c.count, 'product')}</small>
                        </span>
                    </Link>
                )),
                <Link key="all" href="/catalog" className="category-tile">
                    <TilePhoto images={mix} />
                    <span>
                        All products
                        <small>See all {productCount}</small>
                    </span>
                </Link>,
            ]}
        </ArrowSwiper>
    );
}

/** The categories as a row of round photos, above the products. */
export function CategoryStrip({ current }: { current: string | null }) {
    const { categories } = useSession();

    return (
        <nav className="category-strip" aria-label="Categories">
            <Link href="/catalog" preserveScroll aria-current={current ? undefined : 'page'}>
                <i>
                    <LayoutGrid size={30} aria-hidden />
                </i>
                All products
            </Link>
            {categories.map((c) => (
                <Link
                    key={c.slug}
                    href={`/catalog/${c.slug}`}
                    preserveScroll
                    aria-current={current === c.slug ? 'page' : undefined}
                    className={cn(!c.images.length && 'justify-end')}
                >
                    {c.images[0] && <LazyImage src={c.images[0]} alt="" />}
                    {c.name}
                </Link>
            ))}
        </nav>
    );
}
