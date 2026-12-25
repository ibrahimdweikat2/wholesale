import { FileUp, Plus, ShoppingCart, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { LazyImage } from '@/components/lazy-image';
import { Link } from '@/components/link';
import { Button, ButtonLink, Crumbs, Help, Note, Stepper, TextArea, TextField } from '@/components/lw/kit';
import type { QuickOrderItem } from '@/features/cart/cartApi';
import type { ApiError } from '@/lib/api-error';
import { checkQuickOrder, quickOrder } from '@/features/cart/cartThunks';
import { QUICK_ORDER_LIST } from '@/features/session/forgetDevice';
import { useOrderLock } from '@/hooks/use-order-lock';
import { money, plural } from '@/lib/money';
import { upper } from '@/lib/store-text';

const WAYS = [
    { id: 'type', label: 'Type one by one' },
    { id: 'paste', label: 'Paste a list' },
    { id: 'file', label: 'Upload a file' },
] as const;

/** The list stays while the buyer looks at a product and comes back. */
const KEEP = QUICK_ORDER_LIST;
const kept = (): string[] => {
    try {
        return JSON.parse(sessionStorage.getItem(KEEP) ?? '[]') as string[];
    } catch {
        return [];
    }
};
const keep = (lines: string[]) => {
    try {
        sessionStorage.setItem(KEEP, JSON.stringify(lines));
    } catch {
        // Private windows may refuse storage; the list still works on this page.
    }
};

/** Item numbers and quantities in one list. The API reads every line before anything goes into the cart. */
export default function QuickOrder() {
    const lock = useOrderLock();

    return (
        <div className="page-wrap pb-[52px]">
            <Head title="Quick order" />
            <Crumbs items={[{ label: 'Home', href: '/' }, { label: 'Quick order' }]} />
            <h1 className="mt-4">Quick order</h1>
            <p className="lead mt-2">Type item numbers and quantities. We find the products for you.</p>
            {lock ? (
                <div className="split mt-6">
                    <section className="card stack items-start">
                        <h2>This is for stores with an approved account</h2>
                        <p>After you sign in you can write your whole order in one list here.</p>
                        <div className="row gap-3">
                            <ButtonLink href={lock.href}>{lock.label}</ButtonLink>
                            {lock.href === '/login' && (
                                <ButtonLink href="/apply" kind="secondary">
                                    Open an account
                                </ButtonLink>
                            )}
                        </div>
                    </section>
                    <HowToPaste />
                </div>
            ) : (
                <OrderList />
            )}
        </div>
    );
}

const HowToPaste = () => (
    <Help title="How do I paste a list?" open>
        <p>Write one product on each line: the item number, a comma, then how many.</p>
        <p className="font-bold">
            MX488, 6
            <br />
            238, 4
        </p>
        <p>Products sold by the dozen are counted in dozens, so this is 6 dozen and 4 dozen.</p>
        <p>You can copy two columns from Excel too. For a carton, write “2 cartons”.</p>
    </Help>
);

function OrderList() {
    const dispatch = useAppDispatch();
    const navigate = useNavigate();
    const [way, setWay] = useState<(typeof WAYS)[number]['id']>('type');
    // Every line that was typed, also while the API still looks for it. `items` are its answers, in the same order.
    const [lines, setLines] = useState(kept);
    const newest = useRef(lines);
    const [items, setItems] = useState<QuickOrderItem[]>([]);
    const [unread, setUnread] = useState(false);
    const [number, setNumber] = useState('');
    const [count, setCount] = useState('1');
    const [paste, setPaste] = useState('');
    const [busy, setBusy] = useState(false);
    const file = useRef<HTMLInputElement>(null);
    const field = useRef<HTMLInputElement>(null);
    const last = useRef(0);

    const write = useCallback((next: string[]) => {
        newest.current = next;
        setLines(next);
        keep(next);
    }, []);

    /**
     * Reads the whole list again: the price of a line can change with its quantity. `before` is the list to go back to
     * when the API refuses this one, for example because it is too long.
     */
    const read = useCallback(
        async (next: string[], before?: string[]) => {
            const turn = ++last.current;
            write(next);
            setUnread(false);
            if (!next.length) {
                setItems([]);
                setBusy(false);
                return;
            }
            setBusy(true);
            try {
                const answer = await dispatch(checkQuickOrder({ lines: next.join('\n') })).unwrap();
                if (turn === last.current) {
                    setItems(answer.items);
                    write(answer.items.map((i) => i.line));
                    setBusy(false);
                }
            } catch (error) {
                // The toast says what went wrong.
                if (turn !== last.current) {
                    return;
                }
                if ((error as ApiError).status === 422 && before) {
                    void read(before);
                } else {
                    setUnread(true);
                    setBusy(false);
                }
            }
        },
        [dispatch, write],
    );
    /** From the newest list: two numbers typed quickly are both in it, also before the first answer is here. */
    const change = (edit: (list: string[]) => string[]) => void read(edit(newest.current), newest.current);

    useEffect(() => {
        if (newest.current.length) {
            void read(newest.current);
        }
    }, [read]);

    const readFile = async (picked: File) => {
        setBusy(true);
        try {
            const { items: found } = await dispatch(checkQuickOrder({ file: picked })).unwrap();
            change((list) => [...list, ...found.map((i) => i.line)]);
        } catch {
            setBusy(false);
        }
    };

    const replace = (at: number, line: string) => change((list) => list.map((l, i) => (i === at ? line : l)));
    const remove = (at: number) => {
        setItems((shown) => shown.filter((_, i) => i !== at));
        change((list) => list.filter((_, i) => i !== at));
    };

    const good = items.filter((i) => i.ok);
    const total = good.reduce((sum, i) => sum + (i.product ? i.totalCents : 0), 0);
    const wrong = items.length - good.length;

    const addOne = (e: FormEvent) => {
        e.preventDefault();
        if (!number.trim()) {
            field.current?.focus();
            return;
        }
        const line = `${number.trim()}, ${Math.max(1, Number(count) || 1)}`;
        change((list) => [...list, line]);
        setNumber('');
        setCount('1');
        field.current?.focus();
    };

    const toCart = async () => {
        setBusy(true);
        try {
            const { quickOrder: results = [] } = await dispatch(
                quickOrder({ lines: good.map((i) => i.line).join('\n') }),
            ).unwrap();
            // The answers are in the order of the lines. What did not go into the cart stays here and says why.
            const left = items.flatMap((i) => {
                const result = i.ok ? results[good.indexOf(i)] : undefined;

                return !i.ok ? [i] : result && !result.ok ? [{ ...i, ok: false, message: result.message }] : [];
            });
            setItems(left);
            write(left.map((i) => i.line));
            if (left.length === wrong) {
                void navigate('/cart');
            } else {
                setBusy(false);
            }
        } catch {
            setBusy(false);
        }
    };
    const pending = lines.slice(items.length);

    return (
        <div className="split mt-6">
            <div className="stack gap-6">
                <div className="tabs" role="group" aria-label="Way to add">
                    {WAYS.map((w) => (
                        <button key={w.id} type="button" aria-pressed={way === w.id} onClick={() => setWay(w.id)}>
                            {w.label}
                        </button>
                    ))}
                </div>
                {way === 'type' && (
                    <form className="card tinted" onSubmit={addOne}>
                        <div className="form-grid-3 quick">
                            <TextField
                                ref={field}
                                label="Item number"
                                hint="Printed on the box and on your last order"
                                placeholder="For example MX488"
                                autoComplete="off"
                                autoCapitalize="characters"
                                value={number}
                                onChange={(e) => setNumber(e.target.value)}
                            />
                            <TextField
                                label="How many?"
                                type="number"
                                min={1}
                                max={9999}
                                inputMode="numeric"
                                value={count}
                                onChange={(e) => setCount(e.target.value)}
                            />
                            <Button type="submit" icon={Plus} className="whitespace-nowrap">
                                Add to list
                            </Button>
                        </div>
                    </form>
                )}
                {way === 'paste' && (
                    <form
                        className="card tinted stack items-start"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const pasted = paste.split(/\r?\n/).filter((l) => l.trim());
                            change((list) => [...list, ...pasted]);
                            setPaste('');
                        }}
                    >
                        <TextArea
                            box="w-full"
                            label="Your list"
                            hint="One product on each line: the item number, a comma, then how many"
                            rows={6}
                            placeholder={'MX488, 6\n238, 4'}
                            value={paste}
                            onChange={(e) => setPaste(e.target.value)}
                        />
                        <Button type="submit" icon={Plus} disabled={!paste.trim() || busy}>
                            Add to list
                        </Button>
                    </form>
                )}
                {way === 'file' && (
                    <div className="card tinted">
                        <button type="button" className="btn secondary drop-btn" onClick={() => file.current?.click()}>
                            <FileUp size={28} aria-hidden />
                            <span>
                                Choose a file
                                <span className="hint">
                                    A CSV or text file with two columns: item number and how many. In Excel, choose
                                    “Save as” and then CSV.
                                </span>
                            </span>
                        </button>
                        <input
                            ref={file}
                            type="file"
                            accept=".csv,.txt,text/csv,text/plain"
                            className="hidden"
                            aria-label="File with your list"
                            onChange={(e) => {
                                const picked = e.target.files?.[0];
                                e.target.value = '';
                                if (picked) {
                                    void readFile(picked);
                                }
                            }}
                        />
                    </div>
                )}

                <section aria-label="Your list" aria-busy={busy}>
                    <h2>Your list</h2>
                    {!lines.length && (
                        <p className="mt-2 text-mute">
                            {busy ? 'Finding your products…' : 'Nothing here yet. The products you add show up here.'}
                        </p>
                    )}
                    {unread && (
                        <Note tone="bad" className="mt-4" role="alert">
                            <b>We could not look up your list</b>
                            <p>Nothing is lost: every line you wrote is still here.</p>
                            <Button kind="secondary" className="small mt-3" onClick={() => void read(newest.current)}>
                                Try again
                            </Button>
                        </Note>
                    )}
                    <ul className="cart-lines mt-4">
                        {items.map((i, at) =>
                            i.product ? (
                                <li key={at}>
                                    {i.product.image ? <LazyImage src={i.product.image} alt="" /> : <span />}
                                    <div>
                                        <b>{i.product.name}</b>
                                        <p className="text-sm text-mute">Item {i.product.itemNumber}</p>
                                        {i.free > 0 && (
                                            <p className="text-sm font-bold text-ok">
                                                {plural(i.free, i.word, i.words)} {i.free === 1 ? 'is' : 'are'} free
                                            </p>
                                        )}
                                        {i.ok && i.colors.length > 0 && (
                                            <p className="text-sm">
                                                {i.word === 'dozen' ? 'Dozens' : upper(i.words)} of each color:{' '}
                                                {i.colors.join(', ')}. You can change the colors in your cart.
                                            </p>
                                        )}
                                        {!i.ok && <p className="font-bold text-danger">{i.message}</p>}
                                        <Button
                                            kind="quiet"
                                            className="remove"
                                            aria-label={`Remove ${i.product.name}`}
                                            onClick={() => remove(at)}
                                        >
                                            Remove
                                        </Button>
                                    </div>
                                    <Stepper
                                        value={i.quantity}
                                        text={plural(i.quantity, i.word, i.words)}
                                        what={i.product.name}
                                        unit={i.word}
                                        min={i.min}
                                        disabled={busy}
                                        onLess={() =>
                                            replace(at, `${i.product.itemNumber}, ${i.quantity - 1} ${i.word}`)
                                        }
                                        onMore={() =>
                                            replace(at, `${i.product.itemNumber}, ${i.quantity + 1} ${i.word}`)
                                        }
                                    />
                                    <div className="line-total">
                                        <b className="tabular-nums">{i.ok ? money(i.totalCents) : '—'}</b>
                                    </div>
                                </li>
                            ) : (
                                <li key={at} className="block! border-0! py-2!">
                                    <Note tone="bad">
                                        <div className="row spread nowrap top">
                                            <div>
                                                <b>{i.message}</b>
                                                {i.similar.length > 0 ? (
                                                    <p>
                                                        Did you mean{' '}
                                                        {i.similar.map((s, n) => (
                                                            <span key={s.itemNumber}>
                                                                {n > 0 && ' or '}
                                                                <button
                                                                    type="button"
                                                                    className="text-left font-bold text-link underline"
                                                                    onClick={() =>
                                                                        replace(
                                                                            at,
                                                                            `${s.itemNumber}, ${i.line.match(/[,;\t\s]\s*(\d+\s*[a-z]*)\s*$/i)?.[1] ?? 1}`,
                                                                        )
                                                                    }
                                                                >
                                                                    {s.itemNumber}, {s.name}
                                                                </button>
                                                            </span>
                                                        ))}
                                                        ?
                                                    </p>
                                                ) : (
                                                    <p>
                                                        Check the number on the box, or{' '}
                                                        <Link href="/catalog" className="font-bold text-link underline">
                                                            look for the product
                                                        </Link>
                                                        .
                                                    </p>
                                                )}
                                            </div>
                                            <button
                                                type="button"
                                                className="icon-btn"
                                                aria-label={`Remove the line “${i.line}”`}
                                                onClick={() => remove(at)}
                                            >
                                                <X size={22} aria-hidden />
                                            </button>
                                        </div>
                                    </Note>
                                </li>
                            ),
                        )}
                        {pending.map((line, n) => (
                            <li key={`new-${n}`} className="block! border-0! py-2!">
                                <p className="row spread nowrap text-mute">
                                    <span>
                                        <b className="break-words">{line}</b>
                                        {!unread && <span className="block text-sm">Finding the product…</span>}
                                    </span>
                                    <button
                                        type="button"
                                        className="icon-btn"
                                        aria-label={`Remove the line “${line}”`}
                                        onClick={() => change((list) => list.filter((_, i) => i !== items.length + n))}
                                    >
                                        <X size={22} aria-hidden />
                                    </button>
                                </p>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
            <aside className="stack" aria-label="Total of your list">
                <div className="card">
                    <h2 className="text-[1.3125rem]">
                        <span role="status">{plural(good.length, 'product')}</span>
                    </h2>
                    <div className="totals mt-4 tabular-nums">
                        <div className="total">
                            <span>Total</span>
                            <span>{money(total)}</span>
                        </div>
                    </div>
                    {wrong > 0 && (
                        <p className="mt-3 font-bold text-danger">
                            {plural(wrong, 'line')} {wrong === 1 ? 'needs' : 'need'} a correction and will not be added.
                        </p>
                    )}
                    <Button
                        big
                        full
                        icon={ShoppingCart}
                        className="mt-4"
                        disabled={!good.length || busy || unread}
                        onClick={() => void toCart()}
                    >
                        Add the list to my cart
                    </Button>
                </div>
                <HowToPaste />
            </aside>
        </div>
    );
}
