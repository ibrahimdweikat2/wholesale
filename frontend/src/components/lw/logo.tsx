import onDark480 from '@/assets/logo-on-dark-480.webp';
import onDark960 from '@/assets/logo-on-dark-960.webp';
import onLight480 from '@/assets/logo-480.webp';
import onLight960 from '@/assets/logo-960.webp';
import { cn } from '@/lib/utils';

/**
 * The AMANA logo (docs/07 §1.1): the A&W monogram, the name and the tagline, cut out of the owner's
 * artwork on a transparent background. `onDark` has a brighter purple and a gold tagline, because the
 * artwork's purple cannot be read on dark surfaces.
 *
 * Set the size with a height class and keep `w-auto`. `sizes` is the width it is shown at, so small
 * logos download the small file. `tag` is a small label under the logo ("Admin").
 */
export function Logo({
    onDark = false,
    className,
    sizes = '170px',
    tag,
    tagClass,
}: {
    onDark?: boolean;
    className?: string;
    sizes?: string;
    tag?: string;
    tagClass?: string;
}) {
    const [small, large] = onDark ? [onDark480, onDark960] : [onLight480, onLight960];
    const image = (
        <img
            src={large}
            srcSet={`${small} 480w, ${large} 960w`}
            sizes={sizes}
            width={960}
            height={307}
            alt="AMANA Trading & Wholesale"
            className={cn('h-[52px] w-auto max-w-none shrink-0', className)}
        />
    );

    if (!tag) {
        return image;
    }

    return (
        <span className="inline-flex flex-col gap-2">
            {image}
            <span className={cn('text-[11px] leading-none font-semibold tracking-[1.5px] uppercase', tagClass)}>{tag}</span>
        </span>
    );
}
