import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Btn } from '@/components/lw/ui';
import { AdminTitle } from '@/layouts/admin-layout';
import { cn } from '@/lib/utils';

type Palette = { key: string; name: string; from: string; cv: string; sf: string; ink: string; mu: string; ac: string; onac: string; ln: string; dk: string; ondk: string; cats: string[]; mixc: string[] };

/** Added screen (docs/02 §4): pick one of the 8 color directions; preview like the Palettes artboard. */
export default function Appearance({ current, palettes, heroImage }: { current: string; palettes: Palette[]; heroImage: string }) {
    const [picked, setPicked] = useState(current);
    const [busy, setBusy] = useState(false);

    return (
        <>
            <Head title="Appearance" />
            <AdminTitle
                title="Appearance"
                sub="Eight color directions for the storefront. Same layout, same copy; only the palette changes. The back office keeps its neutral colors."
                action={
                    <Btn size="lg" disabled={picked === current || busy} onClick={() => { setBusy(true); router.put('/admin/appearance', { palette: picked }, { preserveScroll: true, onFinish: () => setBusy(false) }); }}>
                        {picked === current ? 'In use' : 'Use this theme'}
                    </Btn>
                }
            />
            <div className="mt-6 grid gap-8 lg:grid-cols-2">
                {palettes.map((p) => (
                    <button key={p.key} type="button" onClick={() => setPicked(p.key)} aria-pressed={picked === p.key} className="flex flex-col gap-3.5 text-left">
                        <div className="flex items-baseline justify-between gap-3">
                            <span className="text-[22px] font-semibold">
                                {p.name}
                                {p.key === current && <span className="ml-2 rounded-full bg-mint px-2.5 py-0.5 align-middle text-xs font-semibold">Live</span>}
                            </span>
                            <span className="text-sm text-mute">{p.from}</span>
                        </div>
                        <div className={cn('overflow-hidden rounded-[20px] border transition-shadow', picked === p.key ? 'border-[#111] shadow-[0_0_0_3px_#111]' : 'border-[#E3E1DC]')} style={{ background: p.cv, color: p.ink }}>
                            <div className="px-3.5 py-1.5 text-center text-[11px]" style={{ background: p.dk, color: p.ondk }}>
                                Wholesale only · Free shipping over $500
                            </div>
                            <div className="flex items-center gap-3 border-b px-[18px] py-3" style={{ borderColor: p.ln }}>
                                <span className="font-display text-[22px]">lumière</span>
                                <span className="text-[9px] tracking-[1px]" style={{ color: p.mu }}>WHOLESALE</span>
                                <span className="flex h-7 flex-1 items-center rounded-full px-3 text-[11px]" style={{ background: p.sf, color: p.mu }}>Search by product, brand or SKU</span>
                                <span className="inline-flex h-7 items-center rounded-full px-3 text-[11px] font-semibold" style={{ background: p.ac, color: p.onac }}>Apply</span>
                            </div>
                            <div className="flex items-center gap-[18px] px-[18px] pt-[22px] pb-5">
                                <div className="min-w-0 flex-[1.1]">
                                    <div className="font-display text-[30px] leading-none tracking-tight">
                                        Wholesale beauty for your store, <em>by the piece or the carton.</em>
                                    </div>
                                    <div className="mt-4 flex gap-2">
                                        <span className="inline-flex h-8 items-center rounded-full px-3.5 text-xs font-semibold" style={{ background: p.ac, color: p.onac }}>Apply for an account</span>
                                        <span className="inline-flex h-8 items-center rounded-full px-3.5 text-xs" style={{ background: p.sf }}>Sign in</span>
                                    </div>
                                </div>
                                <img src={heroImage} alt="" className="h-[150px] min-w-0 flex-[0.9] rounded-2xl object-cover" />
                            </div>
                            <div className="grid grid-cols-3 gap-2.5 px-[18px] pb-[18px]">
                                {['Lip gloss', 'Lip oil', 'Hair beads'].map((t, i) => (
                                    <div key={t} className="h-[62px] rounded-xl px-3 py-2.5 text-[13px] font-semibold" style={{ background: p.cats[i] }}>
                                        {t}
                                    </div>
                                ))}
                            </div>
                            <div className="flex items-center justify-between px-[18px] py-3.5" style={{ background: p.dk, color: p.ondk }}>
                                <span className="font-display text-xl">Build a mixed carton</span>
                                <span className="flex gap-1">
                                    {p.mixc.map((m) => (
                                        <span key={m} className="size-4 rounded" style={{ background: m }} />
                                    ))}
                                </span>
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {[p.cv, p.sf, p.ink, p.ac, p.dk].map((c, i) => (
                                <span key={i} className="inline-flex items-center gap-1.5 font-mono text-xs text-[#3D3D3A]">
                                    <span className="size-[18px] rounded-[5px] border border-[#DCDAD5]" style={{ background: c }} />
                                    {c}
                                </span>
                            ))}
                        </div>
                    </button>
                ))}
            </div>
        </>
    );
}
