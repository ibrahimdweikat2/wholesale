import { ChevronDown, LayoutGrid } from 'lucide-react';
import { useLocation } from 'react-router';
import { Link } from '@/components/link';
import { usePopup } from '@/hooks/use-popup';
import { useSession } from '@/hooks/use-session';
import { plural } from '@/lib/money';

/** "Shop by category" in the header. */
export function CategoryMenu() {
    const { categories, productCount } = useSession();
    const path = useLocation().pathname;
    const { open, close, button, box, shade } = usePopup();

    return (
        <div className="category-menu" {...box}>
            <button
                className="category-button"
                aria-current={path.startsWith('/catalog/') ? 'true' : undefined}
                {...button}
            >
                Shop by category
                <ChevronDown size={20} aria-hidden />
            </button>
            {open && (
                <>
                    <div {...shade} />
                    <div className="category-panel">
                        <div className="page-wrap">
                            <ul className="category-list" aria-label="Categories">
                                {categories.map((c) => (
                                    <li key={c.slug}>
                                        <Link
                                            href={`/catalog/${c.slug}`}
                                            aria-current={path === `/catalog/${c.slug}` ? 'page' : undefined}
                                            onClick={close}
                                        >
                                            {c.images[0] ? <img src={c.images[0]} alt="" /> : <i />}
                                            <span>
                                                <b>{c.name}</b>
                                                {plural(c.count, 'product')}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                                <li>
                                    <Link href="/catalog" onClick={close}>
                                        <i>
                                            <LayoutGrid size={34} aria-hidden />
                                        </i>
                                        <span>
                                            <b>All products</b>
                                            See all {productCount}
                                        </span>
                                    </Link>
                                </li>
                            </ul>
                        </div>
                    </div>
                </>
            )}
        </div>
    );
}
