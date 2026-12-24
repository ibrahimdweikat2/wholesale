import { useRef } from 'react';
import { Head } from '@/components/head';
import { AdminTitle } from '@/components/lw/admin';
import { focusFirstError } from '@/components/lw/admin-forms';
import { Button, Help, SelectField, SwitchRow, TextField } from '@/components/lw/kit';
import { publishTopBar } from '@/features/admin/adminThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';

type Choice = { id: number; name: string };
type Props = {
    current: {
        text: string;
        link: string;
        linkId: number | null;
        linkText: string | null;
        /** The last day it shows, "2026-12-31". */
        endsOn: string | null;
        live: boolean;
        shown: boolean;
    } | null;
    history: { text: string; when: string }[];
    categories: Choice[];
    products: Choice[];
};

const MOST = 80;

export default function TopMessage({ current, history, categories, products }: Props) {
    const box = useRef<HTMLFormElement>(null);
    const form = useThunkForm({
        text: current?.text ?? '',
        link: current?.link ?? 'none',
        linkId: current?.linkId ?? null,
        linkText: current?.linkText ?? '',
        endsOn: current?.endsOn ?? '',
        live: current?.live ?? true,
    });
    const d = form.data;
    const choices = d.link === 'category' ? categories : d.link === 'product' ? products : null;

    return (
        <>
            <Head title="Top message" />
            <AdminTitle
                title="Message at the top of the store"
                sub="One short line on every page. Use it for a sale, a holiday or a shipping delay."
            />
            <section className="card overflow-hidden p-0! pb-4!" aria-label="How it looks">
                <p className="px-[18px] py-3.5 font-bold">
                    {!d.live
                        ? 'Turned off. Stores do not see it.'
                        : form.isDirty || !current?.shown
                          ? 'This is how it will look'
                          : 'This is how it looks now'}
                </p>
                {d.live && (
                    <div className="announcement">
                        {d.text || 'Your message'}{' '}
                        {d.link !== 'none' && <u className="font-bold">{d.linkText || 'Words of the link'}</u>}
                    </div>
                )}
            </section>
            <form
                ref={box}
                className="card stack gap-6"
                noValidate
                onSubmit={(e) => {
                    e.preventDefault();
                    void form.submit(publishTopBar, { keep: true, onError: () => focusFirstError(box) });
                }}
            >
                <h2>Change it</h2>
                <TextField
                    label="Message"
                    hint={`Up to ${MOST} letters. You wrote ${d.text.length}.`}
                    value={d.text}
                    error={
                        d.text.length > MOST
                            ? `Make it ${d.text.length - MOST} letters shorter, so it fits on a phone.`
                            : form.errors.text
                    }
                    onChange={(e) => form.setData('text', e.target.value)}
                />
                <div className="form-grid">
                    <SelectField
                        label="Where does the link go?"
                        value={d.link}
                        error={form.errors.link}
                        onChange={(e) => form.setData({ link: e.target.value, linkId: null })}
                    >
                        <option value="none">No link</option>
                        <option value="sales">The Sales page</option>
                        <option value="catalog">All products</option>
                        <option value="category">A category</option>
                        <option value="product">A product</option>
                        <option value="apply">Wholesale registration</option>
                    </SelectField>
                    {choices && (
                        <SelectField
                            label={d.link === 'category' ? 'Which category?' : 'Which product?'}
                            value={d.linkId ?? ''}
                            error={form.errors.linkId}
                            onChange={(e) => form.setData('linkId', Number(e.target.value) || null)}
                        >
                            <option value="">Choose one</option>
                            {choices.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </SelectField>
                    )}
                    {d.link !== 'none' && (
                        <TextField
                            label="Words of the link"
                            placeholder="See the sale"
                            maxLength={40}
                            value={d.linkText}
                            error={form.errors.linkText}
                            onChange={(e) => form.setData('linkText', e.target.value)}
                        />
                    )}
                    <TextField
                        label="Last day"
                        optional
                        type="date"
                        value={d.endsOn}
                        error={form.errors.endsOn}
                        onChange={(e) => form.setData('endsOn', e.target.value)}
                    />
                </div>
                <SwitchRow
                    label="Show the message"
                    hint="Turn it off when you have nothing to say"
                    checked={d.live}
                    onChange={(on) => form.setData('live', on)}
                />
                <div>
                    <Button type="submit" full="phone" disabled={form.processing}>
                        Save
                    </Button>
                </div>
            </form>
            {history.length > 0 && (
                <Help title="Messages you used before" white>
                    <ul>
                        {history.map((h, i) => (
                            <li key={i} className="row spread border-t border-line py-3 first:border-t-0">
                                <span className="min-w-0 flex-[1_1_300px]">
                                    {h.text}
                                    <span className="block text-sm text-mute">{h.when}</span>
                                </span>
                                <Button
                                    kind="secondary"
                                    aria-label={`Use again: ${h.text}`}
                                    onClick={() => {
                                        form.setData({ text: h.text, live: true });
                                        box.current?.scrollIntoView({ block: 'center' });
                                    }}
                                >
                                    Use again
                                </Button>
                            </li>
                        ))}
                    </ul>
                </Help>
            )}
        </>
    );
}
