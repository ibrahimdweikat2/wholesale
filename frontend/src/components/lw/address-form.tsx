import type { FormEvent } from 'react';
import { Button, CheckRow, SelectField, TextField } from '@/components/lw/kit';
import type { useThunkForm } from '@/hooks/use-thunk-form';

export type AddressFields = {
    label: string;
    recipient: string;
    line1: string;
    line2: string;
    city: string;
    state: string;
    zip: string;
    phone: string;
    is_default: boolean;
};

export const NO_ADDRESS: AddressFields = {
    label: '',
    recipient: '',
    line1: '',
    line2: '',
    city: '',
    state: '',
    zip: '',
    phone: '',
    is_default: false,
};

/** One address in the US. The same form at checkout and in the account. */
export function AddressForm({
    form,
    states,
    onSubmit,
    onCancel,
    canBeMain,
    save = 'Save this address',
}: {
    form: ReturnType<typeof useThunkForm<AddressFields>>;
    states: string[];
    onSubmit: () => void;
    onCancel?: () => void;
    canBeMain?: boolean;
    save?: string;
}) {
    const text = (key: Exclude<keyof AddressFields, 'is_default'>) => ({
        value: form.data[key],
        error: form.errors[key],
        onChange: (e: { target: { value: string } }) => form.setData(key, e.target.value),
    });

    return (
        <form
            className="stack gap-6"
            onSubmit={(e: FormEvent) => {
                e.preventDefault();
                onSubmit();
            }}
        >
            <div className="form-grid">
                <TextField
                    label="Name on the address"
                    hint="Your store or the person who receives the boxes"
                    autoComplete="organization"
                    required
                    {...text('recipient')}
                />
                <TextField label="What do you call it?" hint="For example: second store" optional {...text('label')} />
                <TextField
                    box="span-all"
                    label="Street address"
                    autoComplete="address-line1"
                    required
                    {...text('line1')}
                />
                <TextField
                    box="span-all"
                    label="Suite, unit or floor"
                    optional
                    autoComplete="address-line2"
                    {...text('line2')}
                />
                <TextField label="City" autoComplete="address-level2" required {...text('city')} />
                <SelectField label="State" autoComplete="address-level1" required {...text('state')}>
                    <option value="">Choose a state</option>
                    {states.map((s) => (
                        <option key={s}>{s}</option>
                    ))}
                </SelectField>
                <TextField
                    label="ZIP code"
                    hint="5 digits"
                    inputMode="numeric"
                    autoComplete="postal-code"
                    required
                    {...text('zip')}
                />
                <TextField label="Phone" type="tel" optional autoComplete="tel" {...text('phone')} />
                {canBeMain && (
                    <CheckRow
                        className="span-all"
                        checked={form.data.is_default}
                        onChange={(e) => form.setData('is_default', e.target.checked)}
                    >
                        Send my orders to this address first
                    </CheckRow>
                )}
            </div>
            <div className="row gap-3">
                <Button type="submit" disabled={form.processing}>
                    {save}
                </Button>
                {onCancel && (
                    <Button kind="quiet" onClick={onCancel}>
                        Cancel
                    </Button>
                )}
            </div>
        </form>
    );
}
