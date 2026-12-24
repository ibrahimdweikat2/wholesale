import { Pencil, Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Head } from '@/components/head';
import type { AddressFields } from '@/components/lw/address-form';
import { AddressForm, NO_ADDRESS } from '@/components/lw/address-form';
import { Confirm } from '@/components/lw/confirm';
import { Button, Status } from '@/components/lw/kit';
import { addAddress, removeAddress, updateAddress } from '@/features/account/accountThunks';
import { useThunkForm } from '@/hooks/use-thunk-form';

type Address = Omit<AddressFields, 'label' | 'line2' | 'phone'> & {
    id: number;
    label: string | null;
    line2: string | null;
    phone: string | null;
};

const fields = (a: Address): AddressFields => ({
    label: a.label ?? '',
    recipient: a.recipient,
    line1: a.line1,
    line2: a.line2 ?? '',
    city: a.city,
    state: a.state,
    zip: a.zip,
    phone: a.phone ?? '',
    is_default: a.is_default,
});

export default function Addresses({ addresses, states }: { addresses: Address[]; states: string[] }) {
    const [editing, setEditing] = useState<number | 'new' | null>(null);
    const form = useThunkForm(NO_ADDRESS);
    const dispatch = useAppDispatch();
    const box = useRef<HTMLElement>(null);

    const open = (a: Address | null) => {
        setEditing(a ? a.id : 'new');
        form.setData(a ? fields(a) : NO_ADDRESS);
        form.clearErrors();
        window.setTimeout(() => {
            box.current?.scrollIntoView({ block: 'center' });
            box.current?.querySelector('input')?.focus({ preventScroll: true });
        });
    };

    const submit = () => {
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
            <div className="row spread">
                <h1>Addresses</h1>
                <Button icon={Plus} full="phone" onClick={() => open(null)}>
                    Add an address
                </Button>
            </div>
            <p className="lead">Where we send your boxes. At checkout you choose one.</p>

            {editing !== null && (
                <section ref={box} className="card important">
                    <h2 className="mb-4">{editing === 'new' ? 'New address' : 'Change this address'}</h2>
                    <AddressForm
                        form={form}
                        states={states}
                        canBeMain
                        onSubmit={submit}
                        onCancel={() => setEditing(null)}
                    />
                </section>
            )}

            {addresses.length === 0 && editing === null && <p>You have no address yet. Add the first one.</p>}
            <ul className="grid-2 one-on-phone">
                {addresses.map((a) => {
                    const name = a.label || a.recipient;

                    return (
                        <li key={a.id} className="card stack gap-3">
                            <div className="row spread">
                                <h2 className="text-[1.3125rem]">{name}</h2>
                                {a.is_default && <Status tone="ok">Used first</Status>}
                            </div>
                            <p>
                                {a.recipient}
                                <br />
                                {a.line1}
                                {a.line2 && `, ${a.line2}`}
                                <br />
                                {a.city}, {a.state} {a.zip}
                                {a.phone && (
                                    <>
                                        <br />
                                        {a.phone}
                                    </>
                                )}
                            </p>
                            <div className="row mt-auto gap-2">
                                <Button
                                    kind="secondary"
                                    icon={Pencil}
                                    aria-label={`Change ${name}`}
                                    onClick={() => open(a)}
                                >
                                    Change
                                </Button>
                                {!a.is_default && (
                                    <>
                                        <Button
                                            kind="quiet"
                                            aria-label={`Use ${name} first`}
                                            onClick={() =>
                                                void dispatch(
                                                    updateAddress({ ...fields(a), id: a.id, is_default: true }),
                                                )
                                            }
                                        >
                                            Use first
                                        </Button>
                                        <Confirm
                                            kind="quiet"
                                            aria-label={`Remove ${name}`}
                                            question={`Remove ${name}?`}
                                            yes="Yes, remove it"
                                            onYes={() => void dispatch(removeAddress(a.id))}
                                        >
                                            Remove
                                        </Confirm>
                                    </>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ul>
        </>
    );
}
