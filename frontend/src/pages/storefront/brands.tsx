import { ChevronRight } from 'lucide-react';
import { Head } from '@/components/head';
import { LazyImage } from '@/components/lazy-image';
import { Link } from '@/components/link';
import { useContact } from '@/components/lw/contact';
import { Crumbs, Note } from '@/components/lw/kit';
import { plural } from '@/lib/money';

type Brand = { id: number; name: string; image: string | null; isLogo: boolean; count: number; sells: string[] };

export default function Brands({ brands }: { brands: Brand[] }) {
    const { words } = useContact();

    return (
        <div className="page-wrap pb-[52px]">
            <Head title="Brands" />
            <Crumbs items={[{ label: 'Home', href: '/' }, { label: 'Brands' }]} />
            <h1 className="mt-4">Brands</h1>
            <p className="lead mt-2">{plural(brands.length, 'brand')}, from A to Z. Choose one to see its products.</p>
            <ul className="grid-3 brands mt-6">
                {brands.map((b) => (
                    <li key={b.id}>
                        <Link className="brand-card" href={`/catalog?brand[]=${b.id}`}>
                            {b.image && (
                                <LazyImage src={b.image} alt="" className={b.isLogo ? 'object-contain!' : undefined} />
                            )}
                            <span>
                                <b>{b.name}</b>
                                {plural(b.count, 'product')}
                                <span className="block text-mute">{b.sells.join(', ')}</span>
                            </span>
                            <ChevronRight size={24} aria-hidden />
                        </Link>
                    </li>
                ))}
            </ul>
            {words && (
                <Note className="mt-8">
                    <b>You do not see the brand you want?</b>
                    <p>You can {words}. Tell us its name and we check if we can get it.</p>
                </Note>
            )}
        </div>
    );
}
