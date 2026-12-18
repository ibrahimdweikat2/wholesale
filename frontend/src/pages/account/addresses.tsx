import { useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { addAddress, removeAddress, updateAddress } from '@/features/account/accountThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { Btn, ErrorText } from '@/components/lw/ui';

type Address = { id: number; label: string | null; recipient: string; line1: string; line2: string | null; city: string; state: string; zip: string; phone: string | null; is_default: boolean };

const empty = { label: '', recipient: '', line1: '', line2: '', city: '', state: 'LA', zip: '', phone: '', is_default: false };

export default function Addresses({ addresses, states }: { addresses: Address[]; states: string[] }) {
    const [editing, setEditing] = useState<number | 'new' | null>(null);
    const form = useThunkForm(empty);
    const dispatch = useAppDispatch();

    const open = (a: Address | null) => {
        setEditing(a ? a.id : 'new');
        form.setData(a ? { label: a.label ?? '', recipient: a.recipient, line1: a.line1, line2: a.line2 ?? '', city: a.city, state: a.state, zip: a.zip, phone: a.phone ?? '', is_default: a.is_default } : empty);
        form.clearErrors();
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const done = { onSuccess: () => setEditing(null) };
        if (editing === 'new') {
            void form.submit(addAddress, done);
        } else if (editing !== null) {
            void form.submit(updateAddress, { ...done, transform: (data) => ({ ...data, id: editing }) });
        }
    };

    return (
        <>
            <Head title="Addresses" />
            <div className="flex flex-wrap items-end justify-between gap-3">
                <h1 className="font-display text-[44px] leading-none tracking-tight md:text-[52px]">Addresses</h1>
                <Btn onClick={() => open(null)}>Add an address</Btn>
            </div>
            <div className="mt-6 grid gap-3 sm:grid-cols-2">
                {addresses.map((a) => (
                    <div key={a.id} className="rounded-[20px] border border-line p-5 text-sm leading-relaxed">
                        <div className="flex items-center justify-between">
                            <b className="text-[15px] font-semibold">{a.label || a.recipient}</b>
                            {a.is_default && <span className="rounded-full bg-mint px-2.5 py-0.5 text-xs font-semibold text-[#111]">Default</span>}
                        </div>
                        {a.recipient}
                        <br />
                        {a.line1}
                        {a.line2 ? `, ${a.line2}` : ''}
                        <br />
                        {a.city}, {a.state} {a.zip}
                        <div className="mt-3 flex gap-3">
                            <button type="button" className="font-semibold underline" onClick={() => open(a)}>
                                Edit
                            </button>
                            <button type="button" className="text-mute underline" onClick={() => void dispatch(removeAddress(a.id))}>
                                Remove
                            </button>
                        </div>
                    </div>
                ))}
            </div>

            {editing !== null && (
                <form onSubmit={submit} className="mt-6 grid animate-pop gap-3 rounded-[22px] bg-surface p-5 sm:grid-cols-2">
                    <h2 className="text-lg font-semibold sm:col-span-2">{editing === 'new' ? 'New address' : 'Edit address'}</h2>
                    <label className="label">Name on the address<input className="field" value={form.data.recipient} onChange={(e) => form.setData('recipient', e.target.value)} /><ErrorText message={form.errors.recipient} /></label>
                    <label className="label">Label (optional)<input className="field" value={form.data.label} onChange={(e) => form.setData('label', e.target.value)} /></label>
                    <label className="label">Street address<input className="field" value={form.data.line1} onChange={(e) => form.setData('line1', e.target.value)} /><ErrorText message={form.errors.line1} /></label>
                    <label className="label">Suite (optional)<input className="field" value={form.data.line2} onChange={(e) => form.setData('line2', e.target.value)} /></label>
                    <label className="label">City<input className="field" value={form.data.city} onChange={(e) => form.setData('city', e.target.value)} /><ErrorText message={form.errors.city} /></label>
                    <div className="grid grid-cols-2 gap-3">
                        <label className="label">State<select className="field" value={form.data.state} onChange={(e) => form.setData('state', e.target.value)}>{states.map((s) => <option key={s}>{s}</option>)}</select></label>
                        <label className="label">ZIP<input className="field" value={form.data.zip} onChange={(e) => form.setData('zip', e.target.value)} /><ErrorText message={form.errors.zip} /></label>
                    </div>
                    <label className="label">Phone (optional)<input className="field" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} /></label>
                    <label className="flex items-center gap-2 self-end text-sm"><input type="checkbox" checked={form.data.is_default} onChange={(e) => form.setData('is_default', e.target.checked)} /> Use as default</label>
                    <div className="flex gap-2 sm:col-span-2">
                        <Btn type="submit" disabled={form.processing}>Save</Btn>
                        <Btn variant="ghost" onClick={() => setEditing(null)}>Cancel</Btn>
                    </div>
                </form>
            )}
        </>
    );
}
