import { LazyImage } from '@/components/lazy-image';
import { Link } from '@/components/link';
import { ArrowSwiper } from '@/components/lw/swiper';
import { cn } from '@/lib/utils';

export type BrandTile = { id: number; name: string; image: string | null; isLogo: boolean };

/** The brands on the home page: six in view (two on a phone). A brand without a logo shows its best seller. */
export function BrandTiles({ brands }: { brands: BrandTile[] }) {
    return (
        <ArrowSwiper label="Brands" things="brands" className="brand-row">
            {brands.map((b) => (
                <Link key={b.id} href={`/catalog?brand[]=${b.id}`} className="brand-tile">
                    <span className={cn('photo-zoom', b.isLogo && 'logo')}>
                        {b.image && <LazyImage src={b.image} alt="" />}
                    </span>
                    <b>{b.name}</b>
                </Link>
            ))}
        </ArrowSwiper>
    );
}
