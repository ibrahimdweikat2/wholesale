import { Eye } from 'lucide-react';
import { useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { AdminTitle } from '@/components/lw/admin';
import { Button, Choice, Note } from '@/components/lw/kit';
import { saveAppearance } from '@/features/admin/adminThunks';
import { tryColors } from '@/features/session/tryColors';
import { useVisit } from '@/hooks/use-visit';

type Palette = { key: string; name: string; colors: string[]; vars: Record<string, string> };

export default function Colors({ current, palettes }: { current: string; palettes: Palette[] }) {
    const dispatch = useAppDispatch();
    const go = useVisit();
    const [picked, setPicked] = useState(current);
    const [busy, setBusy] = useState(false);
    const same = picked === current;

    return (
        <>
            <Head title="Colors" />
            <AdminTitle
                title="Colors of the store"
                sub="Choose one set. Try it first: nobody sees it until you press the button."
            />
            <fieldset>
                <legend className="sr-only">Color set</legend>
                <div className="palette-grid">
                    {palettes.map((p) => (
                        <Choice
                            key={p.key}
                            name="palette"
                            title={p.name}
                            hint={p.key === current ? 'In the store now' : undefined}
                            checked={picked === p.key}
                            onChange={() => setPicked(p.key)}
                        >
                            <span className="palette-swatch mt-2" aria-hidden>
                                {p.colors.map((c, i) => (
                                    <i key={i} style={{ background: c }} />
                                ))}
                            </span>
                        </Choice>
                    ))}
                </div>
            </fieldset>
            <Note>
                <b>Only the colors change</b>
                <p>Your products, prices and words stay the same.</p>
            </Note>
            <div className="row gap-3">
                <Button
                    kind="secondary"
                    icon={Eye}
                    full="phone"
                    disabled={same}
                    onClick={() => {
                        const { key, name, vars } = palettes.find((p) => p.key === picked)!;
                        tryColors({ key, name, vars });
                        go('/');
                    }}
                >
                    Try it on the store
                </Button>
                <Button
                    full="phone"
                    disabled={same || busy}
                    onClick={() => {
                        setBusy(true);
                        void dispatch(saveAppearance({ palette: picked })).finally(() => setBusy(false));
                    }}
                >
                    {same ? 'These are in the store now' : 'Use these colors'}
                </Button>
            </div>
        </>
    );
}
