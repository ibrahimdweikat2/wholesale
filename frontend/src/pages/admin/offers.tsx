import { Eye, Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import { useSearchParams } from 'react-router';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { LazyImage } from '@/components/lazy-image';
import { Link } from '@/components/link';
import { AdminTitle, BackLink, OfficeHelp, TwoLines } from '@/components/lw/admin';
import { focusFirstError } from '@/components/lw/admin-forms';
import {
    Button,
    ButtonLink,
    CheckRow,
    Choice,
    DataTable,
    ErrorText,
    Help,
    Note,
    SelectField,
    Status,
    SwitchRow,
    TextField,
} from '@/components/lw/kit';
import type { Tone } from '@/components/lw/kit';
import { saveOffer, toggleOffer } from '@/features/admin/adminThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { money, parseMoney } from '@/lib/money';

type Target = {
    id: number;
    name: string;
    img: string | null;
    price?: number;
    /** Pieces that one price covers in the store: 12 packs of beads. */
    lot?: number;
    unit?: string;
    categoryId?: number;
    brandId?: number;
    /** More than one of it: "dozen", "boxes of 24", "bottles". */
    units?: string;
    cartonPrice?: number | null;
};
type OfferType = 'percent' | 'amount' | 'buy_x_get_one' | 'carton_price';
type TargetType = 'products' | 'category' | 'brand';
type Editing = {
    id: number;
    name: string;
    badge: string | null;
    type: OfferType;
    value: string;
    min_qty: number | null;
    target_type: TargetType;
    target_ids: number[];
    unit_scope: string;
    starts_at: string | null;
    ends_at: string | null;
    show_on_sales: boolean;
    poster: boolean;
};
type State = 'Active' | 'Scheduled' | 'Paused' | 'Ended';
type Row = { id: number; name: string; badge: string; on: string; dates: string; state: State; starts: string | null };
type Props = {
    offers: Row[];
    targets: Record<TargetType, Target[]>;
    editing: Editing | null;
    today: string;
};

export default function Offers(props: Props) {
    const [params] = useSearchParams();

    return props.editing || params.get('edit') === 'new' ? (
        <OfferForm key={props.editing?.id ?? 'new'} {...props} />
    ) : (
        <OfferList offers={props.offers} />
    );
}

const STATE: Record<State, [Tone, (o: Row) => string]> = {
    Active: ['ok', () => 'On now'],
    Scheduled: ['info', (o) => `Starts ${o.starts}`],
    Paused: ['wait', () => 'Turned off'],
    Ended: ['off', () => 'Ended'],
};

function OfferList({ offers }: { offers: Row[] }) {
    const dispatch = useAppDispatch();
    const [busy, setBusy] = useState(false);
    const toggle = (id: number) => {
        setBusy(true);
        void dispatch(toggleOffer(id)).finally(() => setBusy(false));
    };

    return (
        <>
            <Head title="Offers" />
            <AdminTitle
                title="Offers"
                sub="Lower prices and free dozens. Each offer starts and stops by itself on the dates you choose."
                action={
                    <ButtonLink href="/admin/offers?edit=new" icon={Plus} full="phone">
                        Make an offer
                    </ButtonLink>
                }
            />
            {offers.length ? (
                <DataTable
                    caption="Offers"
                    minWidth={860}
                    columns={[
                        { label: 'Offer', width: 30 },
                        { label: 'On', width: 24 },
                        { label: 'Dates', width: 18 },
                        { label: 'State', width: 14 },
                        { label: '', width: 14, right: true },
                    ]}
                    rows={offers.map((o) => ({
                        key: o.id,
                        cells: [
                            <TwoLines key="n" second={o.name === o.badge ? undefined : o.name}>
                                <Link href={`/admin/offers?edit=${o.id}`}>
                                    {o.badge}
                                    <span className="sr-only">, {o.name}</span>
                                </Link>
                            </TwoLines>,
                            o.on,
                            o.dates,
                            <Status key="s" tone={STATE[o.state][0]}>
                                {STATE[o.state][1](o)}
                            </Status>,
                            o.state === 'Ended' ? (
                                <ButtonLink
                                    key="b"
                                    kind="secondary"
                                    href={`/admin/offers?edit=${o.id}`}
                                    aria-label={`Use ${o.name} again`}
                                >
                                    Use again
                                </ButtonLink>
                            ) : (
                                <Button
                                    key="b"
                                    kind="secondary"
                                    disabled={busy}
                                    aria-label={`Turn ${o.state === 'Paused' ? 'on' : 'off'} ${o.name}`}
                                    onClick={() => toggle(o.id)}
                                >
                                    {o.state === 'Paused' ? 'Turn on' : 'Turn off'}
                                </Button>
                            ),
                        ],
                    }))}
                />
            ) : (
                <Note>
                    <b>No offers yet</b>
                    <p>Make the first one, for example 10% off lip gloss for one week.</p>
                </Note>
            )}
            <OfficeHelp title="What if a product has two offers?">
                <p>Offers never add up. The store gets the one that saves more.</p>
            </OfficeHelp>
        </>
    );
}

const PICK: Record<TargetType, [string, string]> = {
    category: ['Whole categories', 'Which categories?'],
    brand: ['Whole brands', 'Which brands?'],
    products: ['I choose the products', 'Which products?'],
};

function OfferForm({ targets, editing, today }: Props) {
    const box = useRef<HTMLFormElement>(null);
    const form = useThunkForm({
        name: editing?.name ?? '',
        badge: editing?.badge ?? '',
        type: editing?.type ?? ('percent' as OfferType),
        value: editing?.value ?? '10',
        min_qty: editing?.min_qty ? String(editing.min_qty) : '',
        target_type: editing?.target_type ?? ('category' as TargetType),
        target_ids: editing?.target_ids ?? ([] as number[]),
        unit_scope: editing?.unit_scope ?? 'any',
        starts_at: editing?.starts_at ?? today,
        ends_at: editing?.ends_at ?? '',
        show_on_sales: editing?.show_on_sales ?? true,
        poster: editing?.poster ?? true,
    });
    const d = form.data;
    const free = d.type === 'buy_x_get_one';
    const n = parseFloat(d.value) || 0;

    const hit = targets.products.filter((p) =>
        d.target_ids.includes(
            d.target_type === 'products' ? p.id : d.target_type === 'category' ? p.categoryId! : p.brandId!,
        ),
    );
    // A carton price only works on products that are sold by the carton.
    const usable = d.type === 'carton_price' ? hit.filter((p) => p.cartonPrice) : hit;
    // What stores order at a time, which every number of the offer counts: a dozen of beads, not one pack.
    const large = d.unit_scope === 'carton' || d.unit_scope === 'display' ? d.unit_scope : null;
    const kinds = d.type === 'carton_price' ? ['carton'] : large ? [large] : [...new Set(usable.map((p) => p.unit!))];
    const many =
        d.type === 'carton_price' || large
            ? [`${large ?? 'carton'}s`]
            : [...new Set(usable.map((p) => p.units ?? `${p.unit}s`))];
    const chosen = targets[d.target_type].filter((t) => d.target_ids.includes(t.id)).map((t) => t.name);
    const auto = `${bigWords(d.type, n)}, ${chosen.length > 2 ? `${chosen.length} ${d.target_type === 'category' ? 'categories' : d.target_type === 'brand' ? 'brands' : 'products'}` : chosen.join(' and ')}`;

    return (
        <>
            <Head title={editing ? editing.name : 'Make an offer'} />
            <div>
                <BackLink href="/admin/offers">Back to the offers</BackLink>
                <AdminTitle
                    title={editing ? `Change “${editing.name}”` : 'Make an offer'}
                    sub="It starts and stops by itself on the dates you choose."
                />
            </div>
            <form
                ref={box}
                className="card stack gap-6"
                noValidate
                onSubmit={(e) => {
                    e.preventDefault();
                    void form.submit(saveOffer, {
                        // The API sends us back to the list.
                        transform: (data) => ({
                            ...data,
                            id: editing?.id,
                            name: data.name.trim() || auto.slice(0, 120),
                        }),
                        onError: () => focusFirstError(box),
                    });
                }}
            >
                <fieldset>
                    <legend className="mb-3 font-bold">What kind of offer?</legend>
                    <div className="grid-2 one-on-phone">
                        <Choice
                            name="kind"
                            title="A lower price"
                            hint="For example 20% off"
                            checked={!free}
                            onChange={() => form.setData({ type: 'percent', value: '10' })}
                        />
                        <Choice
                            name="kind"
                            title="Free dozens"
                            hint="For example buy 5, get 1 free"
                            checked={free}
                            onChange={() => form.setData({ type: 'buy_x_get_one', value: '5' })}
                        />
                    </div>
                </fieldset>

                <div className="form-grid">
                    {!free && (
                        <SelectField
                            label="How do you want to lower it?"
                            value={d.type}
                            onChange={(e) => form.setData('type', e.target.value as OfferType)}
                        >
                            <option value="percent">By a percent, like 10%</option>
                            <option value="amount">By dollars, like $2 less</option>
                            <option value="carton_price">A new price for the carton</option>
                        </SelectField>
                    )}
                    <TextField
                        label={
                            free
                                ? 'How many do they buy to get 1 free?'
                                : {
                                      percent: 'How much off, in percent?',
                                      amount: 'How many dollars off?',
                                      carton_price: 'New price of the carton, in dollars',
                                  }[d.type as Exclude<OfferType, 'buy_x_get_one'>]
                        }
                        hint={
                            d.type === 'amount'
                                ? `Off the price of 1 ${orList(kinds) || 'dozen, box or bottle'}`
                                : undefined
                        }
                        inputMode="decimal"
                        autoComplete="off"
                        value={d.value}
                        error={form.errors.value}
                        onChange={(e) => form.setData('value', e.target.value.replace(/[%$\s]/g, ''))}
                    />
                </div>

                <div>
                    <SelectField
                        box="max-w-[420px]"
                        label="On which products?"
                        value={d.target_type}
                        onChange={(e) => form.setData({ target_type: e.target.value as TargetType, target_ids: [] })}
                    >
                        {(Object.keys(PICK) as TargetType[]).map((t) => (
                            <option key={t} value={t}>
                                {PICK[t][0]}
                            </option>
                        ))}
                    </SelectField>
                    <fieldset className="mt-4">
                        <legend className="font-bold">
                            {PICK[d.target_type][1]}{' '}
                            <span className="font-normal text-mute">{d.target_ids.length} chosen</span>
                        </legend>
                        <div className="checks-2 mt-1 max-h-[420px] overflow-y-auto rounded-xl border border-line px-4 py-1">
                            {targets[d.target_type].map((t, i) => (
                                <CheckRow
                                    key={t.id}
                                    checked={d.target_ids.includes(t.id)}
                                    aria-invalid={i === 0 && form.errors.target_ids ? true : undefined}
                                    onChange={(e) =>
                                        form.setData(
                                            'target_ids',
                                            e.target.checked
                                                ? [...d.target_ids, t.id]
                                                : d.target_ids.filter((x) => x !== t.id),
                                        )
                                    }
                                >
                                    <span className="row nowrap gap-2.5">
                                        {t.img && (
                                            <LazyImage
                                                src={t.img}
                                                alt=""
                                                className="size-9 rounded-md object-contain"
                                            />
                                        )}
                                        <span>{t.name}</span>
                                    </span>
                                </CheckRow>
                            ))}
                        </div>
                        <div className="mt-2" role="alert">
                            <ErrorText>
                                {form.errors.target_ids ??
                                    (d.target_ids.length > 0 && usable.length === 0
                                        ? d.type === 'carton_price' && hit.length > 0
                                            ? 'None of these products are sold by the carton, so this offer would not show.'
                                            : 'No product in the store belongs to this yet, so the offer would not show.'
                                        : undefined)}
                            </ErrorText>
                        </div>
                    </fieldset>
                </div>

                <div className="form-grid">
                    <TextField
                        label="First day"
                        type="date"
                        value={d.starts_at}
                        error={form.errors.starts_at}
                        onChange={(e) => form.setData('starts_at', e.target.value)}
                    />
                    <TextField
                        label="Last day"
                        hint="Leave it empty if the offer has no end"
                        type="date"
                        min={d.starts_at || undefined}
                        value={d.ends_at}
                        error={form.errors.ends_at}
                        onChange={(e) => form.setData('ends_at', e.target.value)}
                    />
                </div>

                {usable[0] && n > 0 && (
                    <div role="status">
                        <Note icon={Eye}>
                            <b>What stores will see</b>
                            <p>
                                <Seen product={usable[0]} type={d.type} n={n} />
                                {d.ends_at && `, until ${longDay(d.ends_at)}`}
                            </p>
                        </Note>
                    </div>
                )}

                <div>
                    <SwitchRow
                        label="Show a poster of this offer on the home page"
                        hint="We make it for you. You can change it later in Home page."
                        checked={d.poster}
                        onChange={(on) => form.setData('poster', on)}
                    />
                    <SwitchRow
                        label="Show it on the Sales page"
                        hint="Without it, stores see the lower price only on the product and in the cart"
                        checked={d.show_on_sales}
                        onChange={(on) => form.setData('show_on_sales', on)}
                    />
                </div>

                <Help title="More rules, if you want">
                    <div className="form-grid">
                        <TextField
                            label="Name in your list"
                            hint="Only your team sees it"
                            optional
                            placeholder={chosen.length ? auto : 'Holiday hair beads'}
                            value={d.name}
                            maxLength={120}
                            error={form.errors.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                        />
                        <TextField
                            label="Words on the gold label"
                            hint="Up to 40 letters"
                            optional
                            placeholder={bigWords(d.type, n)}
                            value={d.badge}
                            maxLength={40}
                            error={form.errors.badge}
                            onChange={(e) => form.setData('badge', e.target.value)}
                        />
                        <TextField
                            label="Only from this many"
                            hint={`The offer starts at this many ${orList(many) || 'dozen, boxes or bottles'} of one product`}
                            optional
                            type="number"
                            min={1}
                            value={d.min_qty}
                            error={form.errors.min_qty}
                            onChange={(e) => form.setData('min_qty', e.target.value)}
                        />
                        {d.type !== 'carton_price' && (
                            <SelectField
                                label="For which way to buy?"
                                hint="If a product is sold by the piece and by the carton"
                                value={d.unit_scope}
                                error={form.errors.unit_scope}
                                onChange={(e) => form.setData('unit_scope', e.target.value)}
                            >
                                <option value="any">Every way</option>
                                <option value="single">Only by the piece, pack or bottle</option>
                                <option value="display">Only by the display</option>
                                <option value="carton">Only by the carton</option>
                            </SelectField>
                        )}
                    </div>
                </Help>

                <div className="row top gap-3">
                    <Button type="submit" full="phone" disabled={form.processing}>
                        {editing ? 'Save' : d.starts_at > today ? 'Save this offer' : 'Start this offer'}
                    </Button>
                    <ButtonLink href="/admin/offers" kind="secondary" full="phone">
                        Go back without saving
                    </ButtonLink>
                </div>
            </form>
        </>
    );
}

function bigWords(type: OfferType, n: number): string {
    return type === 'percent'
        ? `${n}% off`
        : type === 'amount'
          ? `$${n} off`
          : type === 'buy_x_get_one'
            ? `Buy ${n}, get 1 free`
            : 'Carton deal';
}

/** "dozen, box of 24 or bottle" */
const orList = (words: string[]) =>
    words.length > 1 ? `${words.slice(0, -1).join(', ')} or ${words[words.length - 1]}` : (words[0] ?? '');

const longDay = (day: string) =>
    new Date(`${day}T12:00:00`).toLocaleDateString('en-US', { month: 'long', day: 'numeric' });

/** "Yara Eau de Parfum: $20.00 $18.00 a bottle" */
function Seen({ product: p, type, n }: { product: Target; type: OfferType; n: number }) {
    const lot = p.lot ?? 1;
    const before = type === 'carton_price' ? (p.cartonPrice ?? 0) : (p.price ?? 0) * lot;
    const unit = type === 'carton_price' ? 'carton' : p.unit;
    if (type === 'buy_x_get_one') {
        const word = p.units ?? `${unit}s`;

        return (
            <>
                {p.name}: buy {n} {word}, get 1 free. {n + 1} {word} cost <b className="inline!">{money(before * n)}</b>{' '}
                in place of <s>{money(before * (n + 1))}</s>
            </>
        );
    }
    const cents = parseMoney(String(n)) ?? 0;
    const now =
        type === 'percent'
            ? Math.round(((p.price ?? 0) * (10000 - Math.round(n * 100))) / 10000) * lot
            : type === 'amount'
              ? before - cents
              : cents;
    if (now <= 0) {
        return (
            <>
                {p.name} costs {money(before)} a {unit}, so it would be free. Take off less.
            </>
        );
    }

    return (
        <>
            {p.name}: <s>{money(before)}</s> <b className="inline!">{money(now)}</b> a {unit}
        </>
    );
}
