import { Check, Plus, X } from 'lucide-react';
import { useState } from 'react';
import type { KeyboardEvent } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Button, ErrorText, TextField } from '@/components/lw/kit';
import { deleteColor, saveColor } from '@/features/admin/adminThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { cn } from '@/lib/utils';
import type { ListColor } from '@/types';

/** Every color at once: press the ones the product has, in any order, or add one that is not there yet. */
export function ColorPicker({
    colors,
    used,
    onAdd,
    onClose,
}: {
    colors: ListColor[];
    /** Names that the product already has. */
    used: string[];
    onAdd: (picked: ListColor[]) => void;
    onClose: () => void;
}) {
    const dispatch = useAppDispatch();
    const [picked, setPicked] = useState<ListColor[]>([]);
    const [adding, setAdding] = useState(false);
    const [removing, setRemoving] = useState(false);
    const taken = new Set(used.map((name) => name.trim().toLowerCase()));
    const toggle = (color: ListColor) =>
        setPicked((now) =>
            now.some((c) => c.id === color.id) ? now.filter((c) => c.id !== color.id) : [...now, color],
        );

    return (
        <section className="card tinted stack gap-4" aria-label="Choose colors">
            <div className="row spread nowrap">
                <h3>{removing ? 'Take colors off your list' : 'Press every color this product has'}</h3>
                <button type="button" className="icon-btn shrink-0" aria-label="Close the colors" onClick={onClose}>
                    <X size={22} aria-hidden />
                </button>
            </div>
            {removing && <p className="text-mute">Products that already have the color keep it.</p>}
            <ul className="grid grid-cols-[repeat(auto-fill,minmax(148px,1fr))] gap-2">
                {colors.map((c) => {
                    const here = taken.has(c.name.toLowerCase());
                    const on = picked.some((p) => p.id === c.id);

                    return (
                        <li key={c.id}>
                            <button
                                type="button"
                                className={cn(
                                    'relative flex min-h-14 w-full items-center gap-2 rounded-xl border-2 bg-canvas px-2.5 py-2 text-left',
                                    on && !removing ? 'border-link bg-surface' : 'border-line',
                                    here && !removing ? 'cursor-not-allowed opacity-60' : 'cursor-pointer',
                                )}
                                aria-pressed={removing ? undefined : on || here}
                                aria-label={removing ? `Take ${c.name} off your list` : undefined}
                                disabled={here && !removing}
                                onClick={() => {
                                    if (removing) {
                                        setPicked((now) => now.filter((p) => p.id !== c.id));
                                        void dispatch(deleteColor(c.id));
                                    } else {
                                        toggle(c);
                                    }
                                }}
                            >
                                <span className="swatch shrink-0" style={{ background: c.hex }} aria-hidden />
                                <span className="min-w-0 flex-1 leading-tight">
                                    <b className="block text-[0.9375rem] break-words">{c.name}</b>
                                    <span className="text-sm text-mute">{here && !removing ? 'Added' : c.code}</span>
                                </span>
                                {removing ? (
                                    <X size={18} className="absolute right-2 bottom-2 text-danger" aria-hidden />
                                ) : (
                                    on && (
                                        <Check size={18} className="absolute right-2 bottom-2 text-link" aria-hidden />
                                    )
                                )}
                            </button>
                        </li>
                    );
                })}
            </ul>

            {adding && (
                <NewColor
                    onDone={(color) => {
                        setAdding(false);
                        if (color) {
                            setPicked((now) => [...now, color]);
                        }
                    }}
                />
            )}
            <div className="row gap-3">
                {removing ? (
                    <Button full="phone" onClick={() => setRemoving(false)}>
                        Done
                    </Button>
                ) : (
                    !adding && (
                        <>
                            <Button full="phone" icon={Plus} disabled={!picked.length} onClick={() => onAdd(picked)}>
                                {picked.length > 1 ? `Add ${picked.length} colors` : 'Add this color'}
                            </Button>
                            <Button kind="secondary" full="phone" onClick={() => setAdding(true)}>
                                New color
                            </Button>
                            <Button kind="quiet" onClick={() => setRemoving(true)}>
                                Take colors off my list
                            </Button>
                        </>
                    )
                )}
            </div>
        </section>
    );
}

/** A color that is not in the list yet. It stays there for every other product. */
function NewColor({ onDone }: { onDone: (color?: ListColor) => void }) {
    const form = useThunkForm({ name: '', hex: '#F2A7C3', code: '' });
    const save = () => void form.submit(saveColor, { onSuccess: ({ color }) => onDone(color) });
    // Enter would send the whole product form.
    const onKeyDown = (e: KeyboardEvent) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            save();
        }
    };

    return (
        <div
            className="stack gap-3 border-t border-line pt-4"
            role="group"
            aria-label="New color"
            onKeyDown={onKeyDown}
        >
            <div className="form-grid">
                <TextField
                    label="Name of the color"
                    hint="What stores read"
                    autoFocus
                    autoComplete="off"
                    maxLength={60}
                    value={form.data.name}
                    error={form.errors.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
                <TextField
                    label="Short code"
                    hint="For item numbers"
                    optional
                    autoComplete="off"
                    maxLength={6}
                    placeholder="We write it"
                    value={form.data.code}
                    error={form.errors.code}
                    onChange={(e) => form.setData('code', e.target.value.toUpperCase())}
                />
            </div>
            <label className="row nowrap w-max gap-3 font-bold">
                <input
                    type="color"
                    className="size-14 cursor-pointer rounded-lg border border-control bg-canvas p-1"
                    value={form.data.hex}
                    onChange={(e) => form.setData('hex', e.target.value.toUpperCase())}
                />
                Press to choose the shade
            </label>
            <div role="alert">
                <ErrorText>{form.errors.hex}</ErrorText>
            </div>
            <div className="row gap-3">
                <Button full="phone" disabled={form.processing || !form.data.name.trim()} onClick={save}>
                    Save this color
                </Button>
                <Button kind="secondary" full="phone" onClick={() => onDone()}>
                    Go back
                </Button>
            </div>
        </div>
    );
}
