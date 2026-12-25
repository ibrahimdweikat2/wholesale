import { ArrowDown, ArrowUp, Search } from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import { useState } from 'react';
import { LazyImage } from '@/components/lazy-image';
import { Link } from '@/components/link';
import { Button, ButtonLink, Help, HowSteps, TextArea } from '@/components/lw/kit';
import { useSession } from '@/hooks/use-session';
import { cn } from '@/lib/utils';

/** Parts that the back office screens share (docs/07 §4). */

export function AdminTitle({ title, sub, action }: { title: ReactNode; sub?: ReactNode; action?: ReactNode }) {
    return (
        <div className="row spread top">
            <div className="min-w-0 flex-[1_1_380px]">
                <h1>{title}</h1>
                {sub && <p className="mt-1.5 max-w-[68ch] text-mute">{sub}</p>}
            </div>
            {action}
        </div>
    );
}

export function BackLink({ href, children }: { href: string; children: ReactNode }) {
    return (
        <Link href={href} className="inline-flex min-h-11 items-center font-bold text-link underline">
            {children}
        </Link>
    );
}

export type Tab = { id: string; name: string; count?: number };

/** What the list shows. Each choice has its own address, so "back" works. */
export function Tabs({
    tabs,
    value,
    href,
    label = 'Show',
}: {
    tabs: Tab[];
    value: string;
    href: (id: string) => string;
    label?: string;
}) {
    return (
        <nav className="tabs" aria-label={label}>
            {tabs.map((t) => (
                <Link key={t.id} href={href(t.id)} aria-current={t.id === value ? 'page' : undefined}>
                    {t.name} {t.count !== undefined && <b>{t.count}</b>}
                </Link>
            ))}
        </nav>
    );
}

export function SearchBox({
    label,
    placeholder,
    value,
    onSearch,
}: {
    label: string;
    placeholder: string;
    value: string;
    onSearch: (text: string) => void;
}) {
    const [text, setText] = useState(value);

    return (
        <form
            className="search-form max-w-[560px] flex-[1_1_300px]"
            role="search"
            onSubmit={(e) => {
                e.preventDefault();
                onSearch(text.trim());
            }}
        >
            <input
                type="search"
                aria-label={label}
                placeholder={placeholder}
                value={text}
                onChange={(e) => setText(e.target.value)}
            />
            <button type="submit">
                <Search size={22} aria-hidden />
                <span>Search</span>
            </button>
        </form>
    );
}

export function Pager({ prev, next, what }: { prev: string | null; next: string | null; what: string }) {
    return prev || next ? (
        <nav className="row gap-3" aria-label={`More ${what}`}>
            {prev && (
                <ButtonLink href={prev} kind="secondary">
                    Page before
                </ButtonLink>
            )}
            {next && (
                <ButtonLink href={next} kind="secondary">
                    Next page
                </ButtonLink>
            )}
        </nav>
    ) : null;
}

/** Two lines in one box of a table: the name and what helps to recognize it. */
export function TwoLines({ children, second }: { children: ReactNode; second?: ReactNode }) {
    return (
        <span className="block min-w-0">
            {children}
            {second && <span className="block text-sm font-normal text-mute">{second}</span>}
        </span>
    );
}

export function WithPhoto({
    image,
    children,
    second,
}: {
    image: string | null;
    children: ReactNode;
    second?: ReactNode;
}) {
    return (
        <span className="row nowrap gap-3">
            {image ? <LazyImage src={image} alt="" className="thumb" /> : <span className="thumb" aria-hidden />}
            <TwoLines second={second}>{children}</TwoLines>
        </span>
    );
}

/** An explanation in the back office. Only the super admin sees it (docs/10 ADR-034). */
export function OfficeHelp(props: ComponentProps<typeof Help>) {
    const { can } = useSession();

    return can.superAdmin ? <Help white {...props} /> : null;
}

/** "How do I …?" with short steps, for the super admin. */
export function HowTo({ title, steps, open }: { title: string; steps: ReactNode[]; open?: boolean }) {
    return (
        <OfficeHelp title={title} open={open}>
            <HowSteps steps={steps} />
        </OfficeHelp>
    );
}

/** The two arrows that change the place of something in a list. */
export function MoveButtons({
    what,
    first,
    last,
    onMove,
    disabled,
}: {
    what: string;
    first: boolean;
    last: boolean;
    onMove: (by: -1 | 1) => void;
    disabled?: boolean;
}) {
    return (
        <>
            <button
                type="button"
                className="icon-btn"
                aria-label={`Move ${what} up`}
                disabled={first || disabled}
                onClick={() => onMove(-1)}
            >
                <ArrowUp size={22} aria-hidden />
            </button>
            <button
                type="button"
                className="icon-btn"
                aria-label={`Move ${what} down`}
                disabled={last || disabled}
                onClick={() => onMove(1)}
            >
                <ArrowDown size={22} aria-hidden />
            </button>
        </>
    );
}

/**
 * A button that asks for a few words first, in the same place: a reason, a question to a store.
 * The words go with the change, most of them by email.
 */
export function WithReason({
    label,
    hint,
    placeholder,
    send,
    keep = 'Go back',
    optional,
    danger,
    busy,
    onSend,
    children,
    ...button
}: {
    label: string;
    hint?: string;
    placeholder?: string;
    /** The button that does it. */
    send: string;
    keep?: string;
    optional?: boolean;
    danger?: boolean;
    busy?: boolean;
    onSend: (text: string) => void;
} & Omit<ComponentProps<typeof Button>, 'onClick' | 'type'>) {
    const [open, setOpen] = useState(false);
    const [text, setText] = useState('');
    const [missing, setMissing] = useState(false);

    if (!open) {
        return (
            <Button {...button} disabled={busy} onClick={() => setOpen(true)}>
                {children}
            </Button>
        );
    }

    return (
        <form
            className={cn('ask', danger && 'danger')}
            onSubmit={(e) => {
                e.preventDefault();
                if (!text.trim() && !optional) {
                    setMissing(true);

                    return;
                }
                onSend(text.trim());
                setOpen(false);
                setText('');
            }}
        >
            <TextArea
                label={label}
                hint={hint}
                placeholder={placeholder}
                optional={optional}
                rows={3}
                maxLength={500}
                autoFocus
                value={text}
                error={missing && !text.trim() ? 'Write a few words first.' : undefined}
                onChange={(e) => setText(e.target.value)}
            />
            <div className="row gap-2">
                <Button type="submit" kind={danger ? 'danger' : 'main'} className="small" disabled={busy}>
                    {send}
                </Button>
                <Button kind="secondary" className="small" onClick={() => setOpen(false)}>
                    {keep}
                </Button>
            </div>
        </form>
    );
}
