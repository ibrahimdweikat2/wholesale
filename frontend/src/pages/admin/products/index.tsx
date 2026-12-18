import { Head } from '@/components/head';
import { LazyImage } from '@/components/lazy-image';
import { Link } from '@/components/link';
import { useVisit } from '@/hooks/use-visit';
import { Search } from 'lucide-react';
import { useState } from 'react';
import { PillGroup } from '@/components/lw/ui';
import { AdminTitle, Card } from '@/layouts/admin-layout';

type Row = { id: number; img: string | null; name: string; sku: string; brand: string; category: string; stock: string; low: boolean; units: string; status: string; color: string };

export default function ProductsIndex({ rows, q, status, pagination }: { rows: Row[]; q: string; status: string; pagination: { prev: string | null; next: string | null; total: number } }) {
    const [search, setSearch] = useState(q);
    const go = useVisit();

    return (
        <>
            <Head title="Products" />
            <AdminTitle
                title="Products"
                sub={`${pagination.total} products. New products show in the catalog and under New in the catalog on the home page.`}
                action={
                    <Link href="/admin/products/create" className="btn inline-flex h-11 items-center rounded-full bg-[#111] px-[18px] text-sm font-semibold text-white">
                        Add a product
                    </Link>
                }
            />
            <div className="mt-[18px] flex flex-wrap items-center justify-between gap-3">
                <PillGroup
                    size="sm"
                    options={[
                        { id: 'all', name: 'All' },
                        { id: 'active', name: 'Active' },
                        { id: 'draft', name: 'Drafts' },
                        { id: 'low', name: 'Low stock' },
                        { id: 'archived', name: 'Archived' },
                    ]}
                    value={status}
                    onChange={(s) => go('/admin/products', { ...(s !== 'all' ? { status: s } : {}), ...(q ? { q } : {}) })}
                />
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        go('/admin/products', { ...(status !== 'all' ? { status } : {}), q: search });
                    }}
                    className="flex h-11 w-full max-w-[320px] items-center gap-2.5 rounded-full bg-white px-4 text-sm text-mute"
                >
                    <Search className="size-[18px]" aria-hidden />
                    <input aria-label="Search products" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Name or item number" className="w-full bg-transparent text-ink outline-none" />
                </form>
            </div>
            <Card className="mt-4 overflow-x-auto p-0 md:p-0">
                <div className="min-w-[760px] py-2">
                    {rows.length === 0 && <div className="px-5 py-7 text-[15px] text-mute">No products match.</div>}
                    {rows.map((p) => (
                        <Link key={p.id} href={`/admin/products/${p.id}/edit`} className="grid grid-cols-[56px_2fr_1fr_1.2fr_2fr_.8fr] items-center gap-3 border-b border-line px-5 py-2.5 text-sm last:border-0 hover:bg-[#FAF9F6]">
                            {p.img ? <LazyImage src={p.img} alt="" className="size-12 rounded-[10px] object-cover" /> : <span className="size-12 rounded-[10px] bg-surface" />}
                            <span>
                                <b className="font-semibold">{p.name}</b>
                                <span className="block text-xs text-mute">
                                    {p.brand} · {p.sku}
                                </span>
                            </span>
                            <span>{p.category}</span>
                            <span className={p.low ? 'font-semibold text-danger' : ''}>
                                {p.stock}
                                {p.low && ' · low'}
                            </span>
                            <span className="text-xs text-mute">{p.units}</span>
                            <span>
                                <span className="rounded-full px-2.5 py-1 text-[11px] font-semibold" style={{ background: p.color }}>
                                    {p.status}
                                </span>
                            </span>
                        </Link>
                    ))}
                </div>
            </Card>
            {(pagination.prev || pagination.next) && (
                <div className="mt-4 flex justify-center gap-4 text-sm font-semibold">
                    {pagination.prev && <Link href={pagination.prev} className="underline">Previous</Link>}
                    {pagination.next && <Link href={pagination.next} className="underline">Next</Link>}
                </div>
            )}
        </>
    );
}
