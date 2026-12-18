import type { AnchorHTMLAttributes } from 'react';
import { Link as RouterLink } from 'react-router';

type Props = AnchorHTMLAttributes<HTMLAnchorElement> & {
    href: string;
    replace?: boolean;
    /** Keep the scroll position (pagination links scroll to the top by default). */
    preserveScroll?: boolean;
};

/** A link to a screen of the app (React Router), or a plain <a> for other sites and API files. */
export function Link({ href, replace, preserveScroll, ...rest }: Props) {
    if (/^(https?:|mailto:|tel:)/.test(href) || rest.target === '_blank') {
        return <a href={href} {...rest} />;
    }

    return <RouterLink to={href} replace={replace} preventScrollReset={preserveScroll} {...rest} />;
}
