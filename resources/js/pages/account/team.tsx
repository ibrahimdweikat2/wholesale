import { Head, router, useForm } from '@inertiajs/react';
import { Btn, ErrorText, Initial, tint } from '@/components/lw/ui';

type Props = {
    members: { id: number; name: string; email: string; role: string; you: boolean }[];
    invites: { email: string; expires: string }[];
    canManage: boolean;
};

export default function Team({ members, invites, canManage }: Props) {
    const form = useForm({ name: '', email: '' });

    return (
        <>
            <Head title="Team members" />
            <h1 className="font-display text-[44px] leading-none tracking-tight md:text-[52px]">Team members</h1>
            <p className="mt-2 text-[15px] text-mute">Staff you invite can see prices, build orders and check out for your store.</p>

            <div className="mt-6 rounded-[22px] border border-line px-5 py-2">
                {members.map((m) => (
                    <div key={m.id} className="flex items-center gap-3 border-b border-line py-3 last:border-0">
                        <Initial letter={m.name.charAt(0)} color={tint(m.id)} />
                        <span className="min-w-0 flex-1">
                            <b className="block text-[15px] font-semibold">
                                {m.name}
                                {m.you && ' (you)'}
                            </b>
                            <span className="text-[13px] text-mute">{m.email}</span>
                        </span>
                        <span className="rounded-full bg-surface px-3 py-1 text-xs font-semibold">{m.role}</span>
                        {canManage && !m.you && (
                            <button type="button" className="text-sm text-mute underline" onClick={() => router.delete(`/account/team/${m.id}`, { preserveScroll: true })}>
                                Remove
                            </button>
                        )}
                    </div>
                ))}
                {invites.map((i) => (
                    <div key={i.email} className="flex items-center gap-3 border-b border-line py-3 text-sm text-mute last:border-0">
                        Invitation sent to {i.email} · expires {i.expires}
                    </div>
                ))}
            </div>

            {canManage && (
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/account/team', { preserveScroll: true, onSuccess: () => form.reset() });
                    }}
                    className="mt-6 grid max-w-[640px] gap-3 rounded-[22px] bg-surface p-5 sm:grid-cols-2"
                >
                    <h2 className="text-lg font-semibold sm:col-span-2">Invite someone</h2>
                    <label className="label">Name<input className="field" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /><ErrorText message={form.errors.name} /></label>
                    <label className="label">Email<input className="field" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /><ErrorText message={form.errors.email} /></label>
                    <div>
                        <Btn type="submit" disabled={form.processing}>Send invitation</Btn>
                    </div>
                </form>
            )}
        </>
    );
}
