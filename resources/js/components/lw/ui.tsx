import { Minus, Plus } from 'lucide-react';
import type { ButtonHTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** The "lumière WHOLESALE" wordmark. */
export function Wordmark({ size = 28, tag = 'Wholesale', tagClass }: { size?: number; tag?: string; tagClass?: string }) {
    return (
        <span className="flex items-baseline gap-2 whitespace-nowrap">
            <span className="font-display tracking-tight" style={{ fontSize: size, lineHeight: 1 }}>
                lumière
            </span>
            <span className={cn('text-[11px] font-medium tracking-[1.5px] uppercase opacity-75', tagClass)}>{tag}</span>
        </span>
    );
}

/** Colored status / badge pill. Status colors are fixed across themes (docs/07 §2.3). */
export function Pill({ color, children, className }: { color: string; children: ReactNode; className?: string }) {
    return (
        <span className={cn('inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold text-[#111111]', className)} style={{ background: color }}>
            {children}
        </span>
    );
}

type BtnProps = ButtonHTMLAttributes<HTMLButtonElement> & { variant?: 'ink' | 'accent' | 'outline' | 'soft' | 'ghost'; size?: 'sm' | 'md' | 'lg' };

export function Btn({ variant = 'ink', size = 'md', className, children, type = 'button', ...rest }: BtnProps) {
    return (
        <button
            type={type}
            className={cn(
                'btn inline-flex items-center justify-center gap-2 rounded-full font-semibold whitespace-nowrap',
                size === 'sm' && 'h-9 px-3.5 text-[13px]',
                size === 'md' && 'h-11 px-[18px] text-sm',
                size === 'lg' && 'h-[52px] px-7 text-[15px]',
                variant === 'ink' && 'bg-ink text-canvas',
                variant === 'accent' && 'bg-acc text-on-acc',
                variant === 'outline' && 'border-[1.5px] border-ink bg-transparent text-ink',
                variant === 'soft' && 'bg-surface text-ink',
                variant === 'ghost' && 'bg-transparent px-1 text-ink underline',
                className,
            )}
            {...rest}
        >
            {children}
        </button>
    );
}

export function QtyStepper({
    value,
    label,
    onDec,
    onInc,
    disabled,
    className,
    size = 'md',
}: {
    value: number;
    label?: string;
    onDec: () => void;
    onInc: () => void;
    disabled?: boolean;
    className?: string;
    size?: 'sm' | 'md';
}) {
    return (
        <div className={cn('flex items-center justify-between rounded-full border-[1.5px] border-ink', size === 'md' ? 'h-11 px-1' : 'h-9 px-0.5', className)}>
            <button type="button" className="btn flex size-9 items-center justify-center rounded-full" onClick={onDec} disabled={disabled} aria-label="Remove one step">
                <Minus className="size-4" aria-hidden />
            </button>
            <span className="px-1 text-[13px] font-semibold">{label ?? value}</span>
            <button type="button" className="btn flex size-9 items-center justify-center rounded-full" onClick={onInc} disabled={disabled} aria-label="Add one step">
                <Plus className="size-4" aria-hidden />
            </button>
        </div>
    );
}

/** Accessible on/off switch (role="switch"). */
export function Switch({ checked, onChange, label, hint, className }: { checked: boolean; onChange: (v: boolean) => void; label: ReactNode; hint?: ReactNode; className?: string }) {
    return (
        <div className={cn('flex min-h-12 items-center justify-between gap-4', className)}>
            <span className="text-sm font-semibold">
                {label}
                {hint && <span className="mt-0.5 block text-xs font-normal text-mute">{hint}</span>}
            </span>
            <button
                type="button"
                role="switch"
                aria-checked={checked}
                aria-label={typeof label === 'string' ? label : undefined}
                onClick={() => onChange(!checked)}
                className={cn('btn inline-flex h-[26px] w-11 shrink-0 rounded-full p-[3px]', checked ? 'bg-ink' : 'bg-[#D9D8D3]')}
            >
                <span className="size-5 rounded-full bg-white transition-transform" style={{ transform: checked ? 'translateX(18px)' : 'none' }} />
            </button>
        </div>
    );
}

export function PillGroup<T extends string | number>({
    options,
    value,
    onChange,
    size = 'md',
}: {
    options: { id: T; name: ReactNode; count?: number }[];
    value: T;
    onChange: (v: T) => void;
    size?: 'sm' | 'md';
}) {
    return (
        <div className="flex flex-wrap gap-2">
            {options.map((o) => {
                const on = o.id === value;
                return (
                    <button
                        key={String(o.id)}
                        type="button"
                        aria-pressed={on}
                        onClick={() => onChange(o.id)}
                        className={cn(
                            'btn rounded-full border font-semibold',
                            size === 'md' ? 'h-11 px-[18px] text-sm' : 'h-10 px-4 text-sm',
                            on ? 'border-ink bg-ink text-canvas' : 'border-[#D9D8D3] bg-canvas text-ink',
                        )}
                    >
                        {o.name}
                        {o.count !== undefined && <span className="ml-1.5 font-normal opacity-70">{o.count}</span>}
                    </button>
                );
            })}
        </div>
    );
}

export function StatCard({ label, value, sub, tint, muted }: { label: string; value: ReactNode; sub?: ReactNode; tint?: string; muted?: boolean }) {
    return (
        <div className="rounded-[20px] px-5 py-[18px]" style={{ background: tint ?? '#FFFFFF' }}>
            <div className={cn('text-[13px]', muted && 'text-mute')}>{label}</div>
            <div className="mt-1.5 text-[30px] leading-tight font-semibold">{value}</div>
            {sub && <div className="mt-0.5 text-[13px]">{sub}</div>}
        </div>
    );
}

export function SectionTitle({ title, sub, action }: { title: ReactNode; sub?: ReactNode; action?: ReactNode }) {
    return (
        <div className="mb-8 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 className="font-display text-[40px] leading-[1.05] tracking-tight md:text-[52px]">{title}</h2>
                {sub && <p className="mt-2.5 text-[17px] text-mute">{sub}</p>}
            </div>
            {action}
        </div>
    );
}

export function Empty({ children }: { children: ReactNode }) {
    return <div className="px-5 py-8 text-center text-[15px] text-mute">{children}</div>;
}

export function Initial({ letter, color, size = 40 }: { letter: string; color: string; size?: number }) {
    return (
        <span className="flex shrink-0 items-center justify-center rounded-full font-display" style={{ width: size, height: size, background: color, fontSize: size / 2 }}>
            {letter}
        </span>
    );
}

export const TINTS = ['#CDEFE3', '#FCDCC5', '#D3E6F7', '#F6EBB5', '#F9D3DF', '#E3E8D0'];

export function tint(seed: number | string): string {
    const n = typeof seed === 'number' ? seed : [...seed].reduce((a, c) => a + c.charCodeAt(0), 0);
    return TINTS[Math.abs(n) % TINTS.length];
}

export function ErrorText({ message }: { message?: string }) {
    return message ? <p className="text-[13px] font-medium text-danger">{message}</p> : null;
}
