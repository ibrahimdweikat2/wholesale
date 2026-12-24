import { Lock, Plus } from 'lucide-react';
import { Head } from '@/components/head';
import { Link } from '@/components/link';
import { AdminTitle, Pager, SearchBox, Tabs, WithPhoto } from '@/components/lw/admin';
import type { Tab } from '@/components/lw/admin';
import { ButtonLink, DataTable, Note, Status } from '@/components/lw/kit';
import { useVisit } from '@/hooks/use-visit';
import { plural } from '@/lib/money';

type Row = {
    id: number;
    img: string | null;
    name: string;
    sku: string;
    category: string;
    /** "$20.00 a bottle". Null: nobody can buy it yet. */
    price: string | null;
    stock: string;
    low: boolean;
    /** The colors that are almost gone, when only some are. */
    lowColors: string[];
    state: 'active' | 'draft' | 'archived';
};
type Props = {
    rows: Row[];
    q: string;
    status: string;
    tabs: Tab[];
    withoutPrice: number;
    pagination: { prev: string | null; next: string | null; total: number };
};

export default function Products({ rows, q, status, tabs, withoutPrice, pagination }: Props) {
    const go = useVisit();
    const count = (id: string) => tabs.find((t) => t.id === id)?.count ?? 0;
    const hidden = count('draft');

    return (
        <>
            <Head title="Products" />
            <AdminTitle
                title="Products"
                sub={
                    <>
                        {plural(count('active'), 'product is', 'products are')} in the store.
                        {hidden > 0 &&
                            (withoutPrice === hidden
                                ? ` ${hidden} ${hidden === 1 ? 'is hidden because it has' : 'are hidden because they have'} no price yet.`
                                : ` ${hidden} ${hidden === 1 ? 'is' : 'are'} hidden.`)}
                    </>
                }
                action={
                    <ButtonLink href="/admin/products/create" icon={Plus} full="phone">
                        Add a product
                    </ButtonLink>
                }
            />
            <Tabs
                label="Which products"
                tabs={tabs.filter((t) => t.id !== 'archived' || t.count || status === 'archived')}
                value={status}
                href={(id) => (id === 'all' ? '/admin/products' : `/admin/products?status=${id}`)}
            />
            <div className="row">
                <SearchBox
                    key={q}
                    label="Search products"
                    placeholder="Name or item number"
                    value={q}
                    onSearch={(text) => go('/admin/products', { q: text })}
                />
            </div>
            {q && (
                <p role="status">
                    <b>{pagination.total}</b> found for “{q}”.{' '}
                    <Link href="/admin/products" className="font-bold text-link underline">
                        Show all products
                    </Link>
                </p>
            )}
            {rows.length ? (
                <DataTable
                    caption="Products"
                    minWidth={880}
                    columns={[
                        { label: 'Product', width: 38 },
                        { label: 'Price', width: 17 },
                        { label: 'In stock', width: 14 },
                        { label: 'Who sees it', width: 16 },
                        { label: '', width: 15, right: true },
                    ]}
                    rows={rows.map((p) => ({
                        key: p.id,
                        cells: [
                            <WithPhoto key="n" image={p.img} second={`${p.sku} · ${p.category}`}>
                                {p.name}
                            </WithPhoto>,
                            <span key="p" className="tabular-nums">
                                {p.price ?? 'No price yet'}
                            </span>,
                            p.low ? (
                                <span key="s">
                                    {p.lowColors.length ? p.stock : <b className="text-danger">{p.stock}</b>}
                                    <span className="block text-sm text-danger">
                                        {p.lowColors.length ? `Few left: ${p.lowColors.join(', ')}` : 'Almost sold out'}
                                    </span>
                                </span>
                            ) : (
                                p.stock
                            ),
                            p.state === 'active' ? (
                                <Status key="w" tone="ok">
                                    In the store
                                </Status>
                            ) : (
                                <Status key="w" tone="off" icon={Lock}>
                                    {p.state === 'draft' ? 'Hidden' : 'Taken out'}
                                </Status>
                            ),
                            <ButtonLink
                                key="b"
                                kind="secondary"
                                href={`/admin/products/${p.id}/edit`}
                                aria-label={`Change ${p.name}`}
                            >
                                Change
                            </ButtonLink>,
                        ],
                    }))}
                />
            ) : (
                <Note tone={status === 'low' ? 'ok' : 'info'}>
                    <b>{status === 'low' ? 'Nothing is almost sold out' : 'No products here'}</b>
                    <p>
                        {status === 'low'
                            ? 'We tell you here when a product goes under the number you chose.'
                            : 'Choose “All” or search for another name.'}
                    </p>
                </Note>
            )}
            <Pager prev={pagination.prev} next={pagination.next} what="products" />
        </>
    );
}
