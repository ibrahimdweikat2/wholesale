import {
    BadgePercent,
    Check,
    ChevronDown,
    CircleAlert,
    CircleCheck,
    CircleHelp,
    Clock,
    Info,
    Minus,
    Plus,
    TriangleAlert,
    Truck,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ComponentProps, CSSProperties, ReactNode, SelectHTMLAttributes } from 'react';
import { useId, useState } from 'react';
import { Link } from '@/components/link';
import { cn } from '@/lib/utils';

/** The parts every screen is made of (docs/07 §4). Their look is in design.css. */

type Kind = 'main' | 'secondary' | 'quiet' | 'danger' | 'gold';
type ButtonLook = {
    kind?: Kind;
    big?: boolean;
    /** true: always as wide as its box. 'phone': only on phones. */
    full?: boolean | 'phone';
    icon?: LucideIcon;
};

const look = ({ kind = 'main', big, full }: ButtonLook, className?: string) =>
    cn(
        'btn',
        kind !== 'main' && kind,
        big && 'big',
        full === true && 'full',
        full === 'phone' && 'full-phone',
        className,
    );

export function Button({
    kind,
    big,
    full,
    icon: Icon,
    className,
    children,
    type = 'button',
    ...rest
}: ButtonLook & ComponentProps<'button'>) {
    return (
        <button type={type} className={look({ kind, big, full }, className)} {...rest}>
            {Icon && <Icon size={22} aria-hidden />}
            <span>{children}</span>
        </button>
    );
}

export function ButtonLink({
    kind,
    big,
    full,
    icon: Icon,
    className,
    children,
    ...rest
}: ButtonLook & ComponentProps<typeof Link>) {
    return (
        <Link className={look({ kind, big, full }, className)} {...rest}>
            {Icon && <Icon size={22} aria-hidden />}
            <span>{children}</span>
        </Link>
    );
}

export type Tone = 'ok' | 'wait' | 'bad' | 'info' | 'off';
const TONE_ICON: Record<Tone, LucideIcon | null> = {
    ok: Check,
    wait: Clock,
    bad: CircleAlert,
    info: Truck,
    off: null,
};

/** A state in words, with a color and an icon that say the same. */
export function Status({ tone, icon, children }: { tone: Tone; icon?: LucideIcon | null; children: ReactNode }) {
    const Icon = icon === undefined ? TONE_ICON[tone] : icon;

    return (
        <span className={cn('pill', tone !== 'off' && tone)}>
            {Icon && <Icon size={16} aria-hidden />}
            {children}
        </span>
    );
}

export function Deal({ children, plain }: { children: ReactNode; plain?: boolean }) {
    return (
        <span className="deal">
            {!plain && <BadgePercent size={17} aria-hidden />}
            {children}
        </span>
    );
}

/** A question that opens to its answer. */
export function Help({
    title,
    children,
    open,
    white,
    icon: Icon = CircleHelp,
    className,
}: {
    title: ReactNode;
    children: ReactNode;
    open?: boolean;
    white?: boolean;
    icon?: LucideIcon;
    className?: string;
}) {
    return (
        <details className={cn('help', white && 'white', className)} open={open}>
            <summary>
                <Icon size={22} aria-hidden />
                <span>{title}</span>
                <ChevronDown className="chevron" size={22} aria-hidden />
            </summary>
            <div className="help-body">{children}</div>
        </details>
    );
}

/** Numbered instructions. */
export function HowSteps({ steps }: { steps: ReactNode[] }) {
    return (
        <ol className="how-steps">
            {steps.map((s, i) => (
                <li key={i}>{s}</li>
            ))}
        </ol>
    );
}

export type NoteTone = 'info' | 'ok' | 'wait' | 'bad';
const NOTE_ICON: Record<NoteTone, LucideIcon> = { info: Info, ok: CircleCheck, wait: TriangleAlert, bad: CircleAlert };

/** A message in the page: what happened and what to do next. */
export function Note({
    tone = 'info',
    icon,
    children,
    className,
    ...rest
}: { tone?: NoteTone; icon?: LucideIcon; children: ReactNode; className?: string } & {
    role?: string;
    id?: string;
    tabIndex?: number;
}) {
    const Icon = icon ?? NOTE_ICON[tone];

    return (
        <div className={cn('note', tone !== 'info' && tone, className)} {...rest}>
            <Icon size={24} aria-hidden />
            <div className="min-w-0">{children}</div>
        </div>
    );
}

/** − 3 +. `what` is the product or color it counts, `unit` what one press adds ("dozen"). */
export function Stepper({
    value,
    what,
    unit = 'unit',
    text,
    wide,
    min = 0,
    disabled,
    atMost,
    onLess,
    onMore,
    className,
}: {
    value: number;
    what: string;
    unit?: string;
    /** Shown in place of the bare number: "6 dozen". */
    text?: string;
    wide?: boolean;
    min?: number;
    disabled?: boolean;
    atMost?: boolean;
    onLess: () => void;
    onMore: () => void;
    className?: string;
}) {
    return (
        <div className={cn('stepper', wide && 'wide', className)} role="group" aria-label={`Quantity of ${what}`}>
            <button
                type="button"
                aria-label={`Remove one ${unit} of ${what}`}
                disabled={disabled || value <= min}
                onClick={onLess}
            >
                <Minus size={22} aria-hidden />
            </button>
            <output>{text ?? value}</output>
            <button
                type="button"
                aria-label={`Add one ${unit} of ${what}`}
                disabled={disabled || atMost}
                onClick={onMore}
            >
                <Plus size={22} aria-hidden />
            </button>
        </div>
    );
}

export function ErrorText({ id, children }: { id?: string; children?: ReactNode }) {
    return children ? (
        <span className="error-text" id={id}>
            <CircleAlert size={22} aria-hidden />
            {children}
        </span>
    ) : null;
}

type FieldText = {
    label: ReactNode;
    hint?: ReactNode;
    error?: string;
    optional?: boolean;
    /** Class of the whole field: span-all, at-top. */
    box?: string;
};

function useField({ hint, error, id }: { hint?: ReactNode; error?: string; id?: string }) {
    const auto = useId();
    const key = id ?? auto;
    const described = [hint ? `${key}-hint` : '', error ? `${key}-error` : ''].filter(Boolean).join(' ');

    return { key, aria: { 'aria-describedby': described || undefined, 'aria-invalid': error ? true : undefined } };
}

function FieldFrame({
    id,
    label,
    hint,
    error,
    optional,
    box,
    children,
}: FieldText & { id: string; children: ReactNode }) {
    return (
        <div className={cn('form-field', box)}>
            <label htmlFor={id}>
                {label}
                {optional && <span className="hint"> (optional)</span>}
            </label>
            {hint && (
                <span className="hint" id={`${id}-hint`}>
                    {hint}
                </span>
            )}
            {children}
            <ErrorText id={`${id}-error`}>{error}</ErrorText>
        </div>
    );
}

export function TextField({
    label,
    hint,
    error,
    optional,
    box,
    id,
    className,
    ...rest
}: FieldText & Omit<ComponentProps<'input'>, 'size'>) {
    const { key, aria } = useField({ hint, error, id });

    return (
        <FieldFrame id={key} {...{ label, hint, error, optional, box }}>
            <input id={key} className={cn('input', error && 'has-error', className)} {...aria} {...rest} />
        </FieldFrame>
    );
}

export function TextArea({
    label,
    hint,
    error,
    optional,
    box,
    id,
    className,
    ...rest
}: FieldText & ComponentProps<'textarea'>) {
    const { key, aria } = useField({ hint, error, id });

    return (
        <FieldFrame id={key} {...{ label, hint, error, optional, box }}>
            <textarea id={key} className={cn('input', error && 'has-error', className)} {...aria} {...rest} />
        </FieldFrame>
    );
}

export function SelectField({
    label,
    hint,
    error,
    optional,
    box,
    id,
    className,
    children,
    ...rest
}: FieldText & SelectHTMLAttributes<HTMLSelectElement>) {
    const { key, aria } = useField({ hint, error, id });

    return (
        <FieldFrame id={key} {...{ label, hint, error, optional, box }}>
            <select id={key} className={cn('input', error && 'has-error', className)} {...aria} {...rest}>
                {children}
            </select>
        </FieldFrame>
    );
}

/** One or two password boxes with one "Show the password" under them. */
export function ShowPassword({
    children,
    many,
}: {
    children: (type: 'text' | 'password') => ReactNode;
    many?: boolean;
}) {
    const [shown, setShown] = useState(false);

    return (
        <>
            {children(shown ? 'text' : 'password')}
            <CheckRow checked={shown} onChange={(e) => setShown(e.target.checked)}>
                Show the {many ? 'passwords' : 'password'}
            </CheckRow>
        </>
    );
}

export function CheckRow({
    children,
    hint,
    type = 'checkbox',
    className,
    ...rest
}: { children: ReactNode; hint?: ReactNode } & ComponentProps<'input'>) {
    return (
        <label className={cn('check-row', className)}>
            <input type={type} {...rest} />
            <span>
                {children}
                {hint && <span className="hint">{hint}</span>}
            </span>
        </label>
    );
}

/** One of a few big choices. Put them in a <fieldset> with a <legend>. */
export function Choice({
    title,
    hint,
    right,
    children,
    ...rest
}: { title: ReactNode; hint?: ReactNode; right?: ReactNode; children?: ReactNode } & Omit<
    ComponentProps<'input'>,
    'title'
>) {
    return (
        <label className="choice">
            <input type="radio" {...rest} />
            <span className="min-w-0 flex-1">
                <b>{title}</b>
                {hint && <span className="hint">{hint}</span>}
                {children}
            </span>
            {right && <b className="tabular-nums">{right}</b>}
        </label>
    );
}

export function SwitchRow({
    label,
    hint,
    checked,
    onChange,
    disabled,
}: {
    label: ReactNode;
    hint?: ReactNode;
    checked: boolean;
    onChange: (on: boolean) => void;
    disabled?: boolean;
}) {
    return (
        <label className="switch-row">
            <span>
                <b>{label}</b>
                {hint && <span className="block text-sm text-mute">{hint}</span>}
            </span>
            <span className="flex flex-nowrap items-center gap-2">
                <span className="on" aria-hidden>
                    {checked ? 'On' : 'Off'}
                </span>
                <input
                    type="checkbox"
                    role="switch"
                    checked={checked}
                    disabled={disabled}
                    onChange={(e) => onChange(e.target.checked)}
                />
            </span>
        </label>
    );
}

/** Small drawing of what one unit holds: a dozen or box, 1 piece or a closed carton. */
export function Pack({
    kind,
    count = kind === 'dozen' ? 12 : 24,
}: {
    kind: 'dozen' | 'single' | 'carton';
    count?: number;
}) {
    const pieces = kind === 'single' ? 1 : Math.min(count, 48);

    return (
        <span className={cn('pack', kind !== 'dozen' && kind)} aria-hidden>
            {Array.from({ length: pieces }, (_, i) => (
                <i key={i} />
            ))}
        </span>
    );
}

export function Crumbs({ items }: { items: { label: string; href?: string }[] }) {
    return (
        <nav className="crumbs" aria-label="You are here">
            <ol>
                {items.map((item, i) => (
                    <li key={i}>
                        {item.href ? (
                            <Link href={item.href}>{item.label}</Link>
                        ) : (
                            <span aria-current="page">{item.label}</span>
                        )}
                    </li>
                ))}
            </ol>
        </nav>
    );
}

export type TrackerStep = { label: string; note?: string };

/** Where an order (or an application) is. `at` counts from 0; steps before it are done. */
export function Tracker({ steps, at, upright }: { steps: TrackerStep[]; at: number; upright?: boolean }) {
    return (
        <ol className={cn('tracker', upright && 'upright')} style={{ '--n': steps.length } as CSSProperties}>
            {steps.map((s, i) => (
                <li
                    key={s.label}
                    className={i < at ? 'done' : i === at ? 'now' : undefined}
                    aria-current={i === at ? 'step' : undefined}
                >
                    <i>{i < at ? <Check size={20} aria-hidden /> : i + 1}</i>
                    {s.label}
                    <small>{s.note ?? (i < at ? 'Done' : i === at ? 'Now' : '')}</small>
                </li>
            ))}
        </ol>
    );
}

/** How much of a goal is reached. `label` says it in words for people who cannot see it. */
export function Progress({
    part,
    label,
    ok,
    bad,
    className,
}: {
    part: number;
    label: string;
    ok?: boolean;
    bad?: boolean;
    className?: string;
}) {
    return (
        <div className={cn('progress', ok && 'ok', bad && 'bad', className)} role="img" aria-label={label}>
            <i style={{ width: `${Math.round(Math.max(0, Math.min(1, part)) * 100)}%` }} />
        </div>
    );
}

export type Column = { label: string; width?: number; right?: boolean };
export type Row = { key: string | number; cells: ReactNode[]; selected?: boolean };

/**
 * A table that turns into a list of cards where it would not fit (phones; in the back office also tablets).
 * The first column names the row. A column with an empty label holds the row's buttons.
 */
export function DataTable({
    caption,
    columns,
    rows,
    minWidth = 620,
}: {
    caption: string;
    columns: Column[];
    rows: Row[];
    minWidth?: number;
}) {
    return (
        <>
            <ul className="table-cards" aria-label={caption}>
                {rows.map((r) => (
                    <li key={r.key}>
                        <div className="table-card-title">{r.cells[0]}</div>
                        {r.cells.slice(1).map((cell, i) =>
                            cell === null || cell === undefined || cell === '' || cell === false ? null : columns[i + 1]
                                  .label ? (
                                <div key={i} className="table-card-line">
                                    <span className="text-mute">{columns[i + 1].label}</span>
                                    <div>{cell}</div>
                                </div>
                            ) : (
                                <div key={i} className="table-card-action">
                                    {cell}
                                </div>
                            ),
                        )}
                    </li>
                ))}
            </ul>
            <div className="table-wrap wide" tabIndex={0} role="region" aria-label={caption}>
                <table className="data-table" style={{ minWidth }}>
                    <thead>
                        <tr>
                            {columns.map((c, i) => (
                                <th
                                    key={i}
                                    scope="col"
                                    className={c.right ? 'r' : undefined}
                                    style={c.width ? { width: `${c.width}%` } : undefined}
                                >
                                    {c.label || <span className="sr-only">Actions</span>}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((r) => (
                            <tr key={r.key}>
                                {r.cells.map((cell, i) => {
                                    const className = cn(columns[i].right && 'r', r.selected && 'sel') || undefined;

                                    return i === 0 ? (
                                        <th key={i} scope="row" className={className}>
                                            {cell}
                                        </th>
                                    ) : (
                                        <td key={i} className={className}>
                                            {cell}
                                        </td>
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </>
    );
}
