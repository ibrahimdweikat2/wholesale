import { ButtonLink } from '@/components/lw/kit';
import { LazyImage, NearContext } from '@/components/lazy-image';
import { Link } from '@/components/link';
import { Swiper } from '@/components/lw/swiper';
import { cn } from '@/lib/utils';
import type { CategoryPictureData, PosterData } from '@/types';
import { useContext } from 'react';

/** A picture with all its words in it: the whole picture is the link. Phones get a taller one. */
function PictureLink({
    href,
    image,
    imagePhone,
    alt,
    first,
    className,
}: {
    href: string;
    image: string;
    imagePhone: string | null;
    alt: string;
    first?: boolean;
    className?: string;
}) {
    const near = useContext(NearContext);

    return (
        <Link href={href} className={cn('poster own', className)}>
            <picture>
                {imagePhone && <source media="(max-width: 40rem)" srcSet={imagePhone} />}
                <img src={image} alt={alt} loading={first || near ? 'eager' : 'lazy'} />
            </picture>
        </Link>
    );
}

/** One offer in big letters with its photos, or the picture the admin made for it. */
export function Poster({ poster, first }: { poster: PosterData; first?: boolean }) {
    const light = poster.look !== 'purple';
    if (poster.kind === 'own' && poster.image) {
        return (
            <PictureLink
                href={poster.href}
                image={poster.image}
                imagePhone={poster.imagePhone}
                alt={poster.alt ?? ''}
                first={first}
            />
        );
    }

    return (
        <div className={cn('poster', light && poster.look)}>
            <div className="poster-words">
                <p className={cn('big', poster.big.length > 9 && 'long')}>{poster.big}</p>
                <p className="name">{poster.name}</p>
                {poster.buy !== null && poster.buy <= 6 && (
                    <div className="free-one" aria-hidden>
                        {Array.from({ length: poster.buy }, (_, i) => (
                            <i key={i} />
                        ))}
                        <i className="free">Free</i>
                    </div>
                )}
                <p className="poster-line">{poster.line}</p>
                <ButtonLink href={poster.href} kind={light ? 'main' : 'gold'}>
                    {poster.button}
                </ButtonLink>
            </div>
            <div className="poster-photos">
                {poster.images.map((src) => (
                    <LazyImage key={src} src={src} alt="" priority={first} />
                ))}
            </div>
        </div>
    );
}

/** The offers of the moment (Admin → Home page). */
export function Posters({ posters, auto }: { posters: PosterData[]; auto: boolean }) {
    return posters.length ? (
        <Swiper className="posters" label="Offers" slide="offer" auto={auto}>
            {posters.map((p, i) => (
                <Poster key={p.id ?? i} poster={p} first={i === 0} />
            ))}
        </Swiper>
    ) : null;
}

/** The categories in wide pictures (Admin → Home page). `later`: a swiper above has started, so the two do not move together. */
export function CategoryPictures({
    pictures,
    auto,
    later,
}: {
    pictures: CategoryPictureData[];
    auto: boolean;
    later: boolean;
}) {
    return pictures.length ? (
        <Swiper
            className="posters"
            label="Pictures of our categories"
            slide="category"
            auto={auto}
            firstWait={later ? 9000 : undefined}
        >
            {pictures.map((p, i) => (
                <PictureLink key={i} {...p} first={i === 0} className="category-picture" />
            ))}
        </Swiper>
    ) : null;
}
