import { Head } from '@/components/head';
import { acceptInvitation } from '@/features/auth/authThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';
import { Btn, ErrorText } from '@/components/lw/ui';

export default function Invitation({ token, email, name, joining }: { token: string; email: string; name: string | null; joining: string }) {
    const form = useThunkForm({ name: name ?? '', password: '', password_confirmation: '' });

    return (
        <>
            <Head title="Accept invitation" />
            <p className="-mt-3 mb-6 text-[15px] text-mute">
                Join <b className="text-ink">{joining}</b> as {email}.
            </p>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    void form.submit(acceptInvitation, { transform: (data) => ({ ...data, token }) });
                }}
                className="flex flex-col gap-4"
            >
                <label className="label">
                    Your name
                    <input className="field h-12" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
                    <ErrorText message={form.errors.name} />
                </label>
                <label className="label">
                    Choose a password
                    <input className="field h-12" type="password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} required autoComplete="new-password" />
                    <ErrorText message={form.errors.password} />
                </label>
                <label className="label">
                    Confirm password
                    <input className="field h-12" type="password" value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} required />
                </label>
                <Btn type="submit" size="lg" disabled={form.processing}>
                    Accept and sign in
                </Btn>
            </form>
        </>
    );
}

Invitation.layout = { title: 'You are invited', description: '' };
