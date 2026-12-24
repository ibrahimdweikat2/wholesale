import { Send, UserPlus } from 'lucide-react';
import { useRef } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import { Confirm } from '@/components/lw/confirm';
import { Button, Choice, DataTable, Note, Status, TextField } from '@/components/lw/kit';
import { cancelInvitation, inviteMember, removeMember } from '@/features/account/accountThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';

type Access = 'member' | 'owner';
type Props = {
    members: { id: number; name: string; email: string; owner: boolean; you: boolean }[];
    invites: { id: number; email: string; name: string | null; access: Access; expires: string }[];
    canManage: boolean;
    /** The store is approved and the owner's email is verified. */
    canInvite: boolean;
};

const RIGHTS: Record<Access, string> = { member: 'See prices and order', owner: 'Everything' };

export default function Team({ members, invites, canManage, canInvite }: Props) {
    const form = useThunkForm<{ name: string; email: string; access: Access }>({
        name: '',
        email: '',
        access: 'member',
    });
    const dispatch = useAppDispatch();
    const name = useRef<HTMLInputElement>(null);

    const who = (title: string, email: string) => (
        <>
            {title}
            <span className="block text-sm font-normal break-words text-mute">{email}</span>
        </>
    );

    return (
        <>
            <Head title="People in my store" />
            <div className="row spread">
                <h1>People in my store</h1>
                {canInvite && (
                    <Button icon={UserPlus} full="phone" onClick={() => name.current?.focus()}>
                        Invite a person
                    </Button>
                )}
            </div>
            <p className="lead">Each person signs in with their own email. Nobody needs your password.</p>

            <DataTable
                caption="People who can order for this store"
                columns={[
                    { label: 'Name', width: 36 },
                    { label: 'What they can do', width: 34 },
                    { label: '', width: 30, right: true },
                ]}
                rows={[
                    ...members.map((m) => ({
                        key: `m${m.id}`,
                        cells: [
                            who(m.you ? `${m.name} (you)` : m.name, m.email),
                            RIGHTS[m.owner ? 'owner' : 'member'],
                            canManage && !m.you ? (
                                <Confirm
                                    key="remove"
                                    kind="quiet"
                                    aria-label={`Remove ${m.name}`}
                                    question={`Remove ${m.name}? They can no longer sign in to your store.`}
                                    yes="Yes, remove"
                                    onYes={() => void dispatch(removeMember(m.id))}
                                >
                                    Remove
                                </Confirm>
                            ) : null,
                        ],
                    })),
                    ...invites.map((i) => ({
                        key: `i${i.id}`,
                        cells: [
                            who(i.name ?? i.email, i.email),
                            <span key="state" className="row gap-2">
                                <Status tone="wait">Invited, not joined yet</Status>
                                <span className="text-sm text-mute">The link works until {i.expires}</span>
                            </span>,
                            canManage ? (
                                <span key="actions" className="row justify-end gap-1">
                                    {canInvite && (
                                        <Button
                                            kind="quiet"
                                            aria-label={`Send the invitation to ${i.email} again`}
                                            onClick={() =>
                                                void dispatch(
                                                    inviteMember({
                                                        name: i.name ?? i.email,
                                                        email: i.email,
                                                        access: i.access,
                                                    }),
                                                )
                                            }
                                        >
                                            Send again
                                        </Button>
                                    )}
                                    <Confirm
                                        kind="quiet"
                                        aria-label={`Cancel the invitation to ${i.email}`}
                                        question="Cancel this invitation? The link in the email stops working."
                                        yes="Yes, cancel it"
                                        onYes={() => void dispatch(cancelInvitation(i.id))}
                                    >
                                        Cancel
                                    </Confirm>
                                </span>
                            ) : null,
                        ],
                    })),
                ]}
            />

            {canManage && !canInvite && (
                <Note tone="info">
                    You can invite people after your store is approved and you confirmed your email.
                </Note>
            )}
            {!canManage && <p className="text-mute">Only the owner of the store can invite or remove people.</p>}
            {canInvite && (
                <section className="card">
                    <h2>Invite a person</h2>
                    <form
                        className="mt-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void form.submit(inviteMember, { onSuccess: () => form.reset() });
                        }}
                    >
                        <div className="form-grid">
                            <div className="stack gap-6">
                                <TextField
                                    ref={name}
                                    label="Their first and last name"
                                    autoComplete="off"
                                    required
                                    value={form.data.name}
                                    error={form.errors.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                />
                                <TextField
                                    label="Their email"
                                    hint="We send the invitation here"
                                    type="email"
                                    autoComplete="off"
                                    required
                                    value={form.data.email}
                                    error={form.errors.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                />
                            </div>
                            <fieldset className="stack gap-2">
                                <legend className="mb-2 font-bold">What can they do?</legend>
                                <Choice
                                    name="access"
                                    title={RIGHTS.member}
                                    hint="Good for people who work in the store"
                                    checked={form.data.access === 'member'}
                                    onChange={() => form.setData('access', 'member')}
                                />
                                <Choice
                                    name="access"
                                    title={RIGHTS.owner}
                                    hint="They can also invite and remove people, like you"
                                    checked={form.data.access === 'owner'}
                                    onChange={() => form.setData('access', 'owner')}
                                />
                            </fieldset>
                        </div>
                        <Button type="submit" icon={Send} full="phone" className="mt-6" disabled={form.processing}>
                            {form.processing ? 'Sending…' : 'Send the invitation'}
                        </Button>
                    </form>
                </section>
            )}
        </>
    );
}
