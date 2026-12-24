import type { FormEvent } from 'react';
import { Head } from '@/components/head';
import { Button, Note, ShowPassword, TextField } from '@/components/lw/kit';
import { acceptInvitation } from '@/features/auth/authThunks';
import { useSession } from '@/hooks/use-session';
import { useThunkForm } from '@/hooks/use-thunk-form';
import AuthLayout from '@/layouts/auth-layout';

type Props = {
    token: string;
    email: string;
    name: string | null;
    joining: string;
    /** What the person may do in the store; null for the people who run AMANA. */
    access: 'member' | 'owner' | null;
};

export default function Invitation({ token, email, name, joining, access }: Props) {
    const { passwordRules } = useSession();
    const form = useThunkForm({ name: name ?? '', password: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        void form.submit(acceptInvitation, {
            // One box with "Show the password" in place of typing it twice.
            transform: (data) => ({ ...data, password_confirmation: data.password, token }),
        });
    };

    return (
        <AuthLayout
            title={`Join ${joining}`}
            description={
                access ? 'You are invited to order for this store.' : 'You are invited to work in the back office.'
            }
        >
            <Head title={`Join ${joining}`} />
            <form onSubmit={submit} className="card stack mt-6 items-stretch gap-6">
                <p>
                    You sign in with <b className="break-words">{email}</b>.
                </p>
                <TextField
                    label="Your first and last name"
                    name="name"
                    autoComplete="name"
                    required
                    value={form.data.name}
                    error={form.errors.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
                <input type="hidden" name="username" autoComplete="username" value={email} readOnly />
                <ShowPassword>
                    {(type) => (
                        <TextField
                            label="Make a password"
                            hint="8 letters or numbers, or more"
                            type={type}
                            name="password"
                            autoComplete="new-password"
                            passwordrules={passwordRules}
                            required
                            value={form.data.password}
                            error={form.errors.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                        />
                    )}
                </ShowPassword>
                <Button type="submit" big full disabled={form.processing}>
                    {access ? 'Join the store' : 'Join the team'}
                </Button>
            </form>
            {access && (
                <Note tone="info" className="mt-6">
                    <b>What you will be able to do</b>
                    <p>
                        See prices, fill the cart and place orders.{' '}
                        {access === 'owner'
                            ? 'You can also invite and remove people.'
                            : 'Only the owner of the store can invite or remove people.'}
                    </p>
                </Note>
            )}
        </AuthLayout>
    );
}
