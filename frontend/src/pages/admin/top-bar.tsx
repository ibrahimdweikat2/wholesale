import { Head } from '@/components/head';
import { LazyBg } from '@/components/lazy-bg';
import { publishTopBar } from '@/features/admin/adminThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { Logo } from '@/components/lw/logo';
import { Btn, ErrorText, Switch } from '@/components/lw/ui';
import { AdminTitle, Card } from '@/layouts/admin-layout';

type Props = {
    current: { text: string; mobile: string; link: string; linkText: string | null; color: string; live: boolean; everywhere: boolean } | null;
    history: { text: string; mobile: string; when: string }[];
    colors: { value: string; label: string; bg: string; tx: string }[];
    links: { id: string; name: string }[];
    heroImage: string;
};

/** SuperAnnouncement artboard. */
export default function TopBar({ current, history, colors, links, heroImage }: Props) {
    const form = useThunkForm({
        text: current?.text ?? '',
        mobile: current?.mobile ?? '',
        link: current?.link ?? 'none',
        linkText: current?.linkText ?? 'See this month’s sales',
        color: current?.color ?? 'ink',
        live: current?.live ?? true,
        everywhere: current?.everywhere ?? false,
    });
    const d = form.data;
    const c = colors.find((x) => x.value === d.color) ?? colors[0];

    return (
        <>
            <Head title="Home top bar" />
            <AdminTitle title="Home top bar" sub="The line above the menu on the home page. Use it for what every buyer should know first." />
            <div className="mt-5 flex flex-col items-start gap-[18px] xl:flex-row">
                <div className="flex w-full min-w-0 flex-1 flex-col gap-4">
                    <Card>
                        <h2 className="text-lg font-semibold">Text</h2>
                        <label className="label mt-3.5">
                            <span>On computers <span className="hint">{d.text.length} characters{d.text.length > 120 ? ' · may wrap to two lines' : ''}</span></span>
                            <textarea className="field h-[76px]" value={d.text} onChange={(e) => form.setData('text', e.target.value)} />
                            <ErrorText message={form.errors.text} />
                        </label>
                        <label className="label mt-3.5">
                            <span>On phones <span className="hint">{d.mobile.length} characters{d.mobile.length > 64 ? ' · keep it under 64 on phones' : ''}</span></span>
                            <input className="field" value={d.mobile} onChange={(e) => form.setData('mobile', e.target.value)} />
                            <ErrorText message={form.errors.mobile} />
                        </label>
                        <div className="mt-3.5 grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3.5">
                            <label className="label">
                                Link at the end
                                <select className="field" value={d.link} onChange={(e) => form.setData('link', e.target.value)}>
                                    {links.map((l) => (
                                        <option key={l.id} value={l.id}>{l.name}</option>
                                    ))}
                                </select>
                            </label>
                            <label className="label">Link text<input className="field" value={d.linkText} onChange={(e) => form.setData('linkText', e.target.value)} /></label>
                        </div>
                    </Card>
                    <Card>
                        <h2 className="text-lg font-semibold">Color</h2>
                        <div className="mt-3 flex flex-wrap gap-2.5">
                            {colors.map((k) => (
                                <button key={k.value} type="button" aria-pressed={d.color === k.value} onClick={() => form.setData('color', k.value)} className="btn h-11 rounded-full border-2 px-4 text-sm font-semibold" style={{ background: k.bg, color: k.tx, borderColor: d.color === k.value ? '#111' : '#E6E6E2' }}>
                                    {k.label}
                                </button>
                            ))}
                        </div>
                    </Card>
                    <Card>
                        <h2 className="text-lg font-semibold">Where it shows</h2>
                        <Switch checked={d.live} onChange={(v) => form.setData('live', v)} label="Show the top bar" hint="Off hides it everywhere" />
                        <div className="border-t border-line">
                            <Switch checked={d.everywhere} onChange={(v) => form.setData('everywhere', v)} label="Show on every buyer page, not just Home" />
                        </div>
                    </Card>
                    {history.length > 0 && (
                        <Card>
                            <h2 className="text-lg font-semibold">Earlier messages</h2>
                            {history.map((h, i) => (
                                <div key={i} className="mt-2 flex items-center gap-3 border-t border-line pt-3">
                                    <span className="flex-1 text-sm leading-snug">
                                        {h.text}
                                        <span className="block text-xs text-mute">{h.when}</span>
                                    </span>
                                    <Btn size="sm" variant="outline" onClick={() => form.setData((p) => ({ ...p, text: h.text, mobile: h.mobile }))}>
                                        Use again
                                    </Btn>
                                </div>
                            ))}
                        </Card>
                    )}
                    <div>
                        <Btn size="lg" onClick={() => void form.submit(publishTopBar)} disabled={form.processing}>
                            Publish to the home page
                        </Btn>
                    </div>
                </div>

                <aside className="flex w-full flex-col gap-4 xl:w-[360px]">
                    <Card>
                        <div className="text-xs font-semibold tracking-[1.2px] text-mute">COMPUTER</div>
                        <div className="mt-3 overflow-hidden rounded-2xl border border-line">
                            {d.live && (
                                <div className="px-3.5 py-2 text-center text-xs leading-snug" style={{ background: c.bg, color: c.tx }}>
                                    {d.text} {d.link !== 'none' && <u className="font-semibold">{d.linkText}</u>}
                                </div>
                            )}
                            <div className="flex items-center gap-3 border-b border-line px-3.5 py-3">
                                <Logo className="h-8" />
                                <span className="text-[11px] text-mute">Catalog · Sales · Best sellers</span>
                            </div>
                            <LazyBg url={heroImage} className="h-[120px] bg-surface bg-cover bg-[center_43%]" />
                        </div>
                    </Card>
                    <Card>
                        <div className="text-xs font-semibold tracking-[1.2px] text-mute">PHONE</div>
                        <div className="mx-auto mt-3 w-[260px] overflow-hidden rounded-[22px] border border-line">
                            {d.live && (
                                <div className="px-3 py-1.5 text-center text-[11px] leading-snug" style={{ background: c.bg, color: c.tx }}>
                                    {d.mobile}
                                </div>
                            )}
                            <div className="flex items-center justify-center border-b border-line p-2.5"><Logo className="h-8" /></div>
                            <LazyBg url={heroImage} className="h-[150px] bg-surface bg-cover bg-center" />
                        </div>
                    </Card>
                </aside>
            </div>
        </>
    );
}
