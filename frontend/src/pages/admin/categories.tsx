import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { AdminTitle, BackLink, MoveButtons, OfficeHelp, WithPhoto } from '@/components/lw/admin';
import { focusFirstError, PhotoField } from '@/components/lw/admin-forms';
import { Confirm } from '@/components/lw/confirm';
import {
    Button,
    ButtonLink,
    Choice,
    DataTable,
    ErrorText,
    Note,
    Pack,
    SelectField,
    TextField,
} from '@/components/lw/kit';
import { deleteCategory, moveCategory, saveCategory } from '@/features/admin/adminThunks';
import { useEditing } from '@/hooks/use-editing';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { useVisit } from '@/hooks/use-visit';

type Category = {
    id: number;
    name: string;
    parentId: number | null;
    parent: string | null;
    first: boolean;
    last: boolean;
    count: number;
    cover: string | null;
    dozenMode: string;
};

const SOLD: Record<string, string> = {
    off: 'By the piece, box or carton',
    whole: 'By the dozen or box, one price',
    each: 'By the dozen or box of one color',
};

export default function Categories({ categories }: { categories: Category[] }) {
    const editing = useEditing(categories);
    const dispatch = useAppDispatch();
    const [busy, setBusy] = useState(false);

    if (editing) {
        return (
            <CategoryForm
                key={editing === 'new' ? 'new' : editing.id}
                category={editing === 'new' ? null : editing}
                all={categories}
            />
        );
    }

    const move = (id: number, by: -1 | 1) => {
        setBusy(true);
        void dispatch(moveCategory({ id, by })).finally(() => setBusy(false));
    };

    return (
        <>
            <Head title="Categories" />
            <AdminTitle
                title="Categories"
                sub="The groups people see at the top of the store, in this order."
                action={
                    <ButtonLink href="/admin/categories?edit=new" icon={Plus} full="phone">
                        Add a category
                    </ButtonLink>
                }
            />
            {categories.length ? (
                <DataTable
                    caption="Categories"
                    minWidth={820}
                    columns={[
                        { label: 'Category', width: 34 },
                        { label: 'Products', width: 12 },
                        { label: 'How it is sold', width: 26 },
                        { label: 'Order', width: 14 },
                        { label: '', width: 14, right: true },
                    ]}
                    rows={categories.map((c) => ({
                        key: c.id,
                        cells: [
                            <WithPhoto key="n" image={c.cover} second={c.parent && `Inside ${c.parent}`}>
                                {c.name}
                            </WithPhoto>,
                            <span key="c" className="tabular-nums">
                                {c.count}
                            </span>,
                            SOLD[c.dozenMode],
                            <span key="o" className="row nowrap gap-2">
                                <MoveButtons
                                    what={c.name}
                                    first={c.first}
                                    last={c.last}
                                    disabled={busy}
                                    onMove={(by) => move(c.id, by)}
                                />
                            </span>,
                            <ButtonLink
                                key="b"
                                kind="secondary"
                                href={`/admin/categories?edit=${c.id}`}
                                aria-label={`Change ${c.name}`}
                            >
                                Change
                            </ButtonLink>,
                        ],
                    }))}
                />
            ) : (
                <Note>
                    <b>No categories yet</b>
                    <p>Add the first one, for example Lip gloss.</p>
                </Note>
            )}
            <OfficeHelp title="What does “by the dozen or box” do?">
                <div className="row nowrap top gap-5">
                    <Pack kind="dozen" />
                    <p>
                        Stores can’t buy 1 or 5 pieces from this category. They buy 12, 24, 36 and so on. You set it
                        here once and it works for every product inside. When a box holds another number, like 24, write
                        it in the product.
                    </p>
                </div>
            </OfficeHelp>
        </>
    );
}

function CategoryForm({ category, all }: { category: Category | null; all: Category[] }) {
    const go = useVisit();
    const dispatch = useAppDispatch();
    const box = useRef<HTMLFormElement>(null);
    const form = useThunkForm({
        name: category?.name ?? '',
        parent_id: category?.parentId ? String(category.parentId) : '',
        dozen_mode: category?.dozenMode ?? 'off',
        cover: null as File | null,
    });
    const d = form.data;
    const parents = all.filter((c) => c.id !== category?.id && !c.parentId);
    // A category with others inside stays at the top.
    const canMove = parents.length > 0 && !all.some((c) => c.parentId === category?.id);

    return (
        <>
            <Head title={category ? category.name : 'Add a category'} />
            <div>
                <BackLink href="/admin/categories">Back to the categories</BackLink>
                <AdminTitle
                    title={category ? `Change ${category.name}` : 'Add a category'}
                    sub="People find it under Shop by category."
                />
            </div>
            <form
                ref={box}
                className="card stack gap-6"
                noValidate
                onSubmit={(e) => {
                    e.preventDefault();
                    void form.submit(saveCategory, {
                        transform: (data) => ({ ...data, id: category?.id }),
                        onSuccess: () => go('/admin/categories'),
                        onError: () => focusFirstError(box),
                    });
                }}
            >
                <div className="form-grid">
                    <TextField
                        label="Name"
                        hint="Short, like “Lip gloss”"
                        value={d.name}
                        maxLength={80}
                        error={form.errors.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                    {canMove && (
                        <SelectField
                            label="Is it inside another category?"
                            hint="Most categories are not"
                            value={d.parent_id}
                            error={form.errors.parent_id}
                            onChange={(e) => form.setData('parent_id', e.target.value)}
                        >
                            <option value="">No, it stands alone</option>
                            {parents.map((c) => (
                                <option key={c.id} value={c.id}>
                                    Inside {c.name}
                                </option>
                            ))}
                        </SelectField>
                    )}
                </div>
                <fieldset>
                    <legend className="mb-3 font-bold">How do stores buy these products?</legend>
                    <div className="stack gap-3">
                        <Choice
                            name="dozen_mode"
                            title="By the piece, box or carton"
                            hint="You choose it for each product. Good for perfume and lashes."
                            checked={d.dozen_mode === 'off'}
                            onChange={() => form.setData('dozen_mode', 'off')}
                        />
                        <Choice
                            name="dozen_mode"
                            title="By the dozen or box, one price for all of it"
                            hint="You write the price of a dozen or box. Good for lip gloss and lip oil."
                            checked={d.dozen_mode === 'whole'}
                            onChange={() => form.setData('dozen_mode', 'whole')}
                        />
                        <Choice
                            name="dozen_mode"
                            title="By the dozen or box of one color"
                            hint="You write the price of one pack, and stores take 12 or more of each color. Good for hair beads."
                            checked={d.dozen_mode === 'each'}
                            onChange={() => form.setData('dozen_mode', 'each')}
                        />
                    </div>
                    <div className="mt-2" role="alert">
                        <ErrorText>{form.errors.dozen_mode}</ErrorText>
                    </div>
                    {category &&
                        category.count > 0 &&
                        d.dozen_mode !== category.dozenMode &&
                        d.dozen_mode !== 'off' && (
                            <div className="mt-3">
                                <Note tone="wait">
                                    <b>
                                        This changes {category.count === 1 ? '1 product' : `${category.count} products`}
                                    </b>
                                    <p>
                                        We work out the new prices from the price of one piece, also in open carts. Look
                                        at them after you save.
                                    </p>
                                </Note>
                            </div>
                        )}
                </fieldset>
                <PhotoField
                    label="Photo"
                    hint="Optional. Without one we use photos of its products."
                    current={category?.cover ?? null}
                    file={d.cover}
                    error={form.errors.cover}
                    onPick={(file) => form.setData('cover', file)}
                />
                <div className="row top gap-3">
                    <Button type="submit" full="phone" disabled={form.processing}>
                        {category ? 'Save' : 'Add this category'}
                    </Button>
                    <ButtonLink href="/admin/categories" kind="secondary" full="phone">
                        Go back without saving
                    </ButtonLink>
                    {category && category.count === 0 && (
                        <Confirm
                            kind="danger"
                            full="phone"
                            question={`Delete ${category.name}? It has no products in the store.`}
                            yes="Delete it"
                            onYes={() =>
                                void dispatch(deleteCategory(category.id))
                                    .unwrap()
                                    .then(() => go('/admin/categories'))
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
