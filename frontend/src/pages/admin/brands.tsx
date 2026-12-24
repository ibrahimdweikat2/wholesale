import { Plus } from 'lucide-react';
import { useRef } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { AdminTitle, BackLink, WithPhoto } from '@/components/lw/admin';
import { focusFirstError, PhotoField } from '@/components/lw/admin-forms';
import { Confirm } from '@/components/lw/confirm';
import { Button, ButtonLink, DataTable, Note, TextField } from '@/components/lw/kit';
import { deleteBrand, saveBrand } from '@/features/admin/adminThunks';
import { useEditing } from '@/hooks/use-editing';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { useVisit } from '@/hooks/use-visit';

type Brand = { id: number; name: string; logo: string | null; count: number; used: boolean };

export default function Brands({ brands }: { brands: Brand[] }) {
    const editing = useEditing(brands);

    if (editing) {
        return <BrandForm key={editing === 'new' ? 'new' : editing.id} brand={editing === 'new' ? null : editing} />;
    }

    return (
        <>
            <Head title="Brands" />
            <AdminTitle
                title="Brands"
                sub="The makers of your products. Stores can filter by brand."
                action={
                    <ButtonLink href="/admin/brands?edit=new" icon={Plus} full="phone">
                        Add a brand
                    </ButtonLink>
                }
            />
            {brands.length ? (
                <DataTable
                    caption="Brands"
                    minWidth={460}
                    columns={[
                        { label: 'Brand', width: 48 },
                        { label: 'Products', width: 26 },
                        { label: '', width: 26, right: true },
                    ]}
                    rows={brands.map((b) => ({
                        key: b.id,
                        cells: [
                            b.logo ? (
                                <WithPhoto key="n" image={b.logo}>
                                    {b.name}
                                </WithPhoto>
                            ) : (
                                b.name
                            ),
                            <span key="c" className="tabular-nums">
                                {b.count}
                            </span>,
                            <ButtonLink
                                key="b"
                                kind="secondary"
                                href={`/admin/brands?edit=${b.id}`}
                                aria-label={`Change ${b.name}`}
                            >
                                Change
                            </ButtonLink>,
                        ],
                    }))}
                />
            ) : (
                <Note>
                    <b>No brands yet</b>
                    <p>Add the maker of your first product.</p>
                </Note>
            )}
        </>
    );
}

function BrandForm({ brand }: { brand: Brand | null }) {
    const go = useVisit();
    const dispatch = useAppDispatch();
    const box = useRef<HTMLFormElement>(null);
    const form = useThunkForm({ name: brand?.name ?? '', logo: null as File | null });

    return (
        <>
            <Head title={brand ? brand.name : 'Add a brand'} />
            <div>
                <BackLink href="/admin/brands">Back to the brands</BackLink>
                <AdminTitle title={brand ? `Change ${brand.name}` : 'Add a brand'} />
            </div>
            <form
                ref={box}
                className="card stack gap-6"
                noValidate
                onSubmit={(e) => {
                    e.preventDefault();
                    void form.submit(saveBrand, {
                        transform: (data) => ({ ...data, id: brand?.id }),
                        onSuccess: () => go('/admin/brands'),
                        onError: () => focusFirstError(box),
                    });
                }}
            >
                <TextField
                    box="max-w-[420px]"
                    label="Name"
                    hint="As it is written on the box"
                    value={form.data.name}
                    maxLength={80}
                    error={form.errors.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
                <PhotoField
                    label="Logo"
                    hint="Optional. It shows on the home page and in Brands. A white or clear background looks best."
                    current={brand?.logo ?? null}
                    file={form.data.logo}
                    error={form.errors.logo}
                    onPick={(file) => form.setData('logo', file)}
                />
                <div className="row top gap-3">
                    <Button type="submit" full="phone" disabled={form.processing}>
                        {brand ? 'Save' : 'Add this brand'}
                    </Button>
                    <ButtonLink href="/admin/brands" kind="secondary" full="phone">
                        Go back without saving
                    </ButtonLink>
                    {brand && !brand.used && (
                        <Confirm
                            kind="danger"
                            full="phone"
                            question={`Delete ${brand.name}? It has no products.`}
                            yes="Delete it"
                            onYes={() =>
                                void dispatch(deleteBrand(brand.id))
                                    .unwrap()
                                    .then(() => go('/admin/brands'))
                                    .catch(() => undefined)
                            }
                        >
                            Delete
                        </Confirm>
                    )}
                </div>
            </form>
        </>
    );
}
