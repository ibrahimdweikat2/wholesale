import { Check, Circle } from 'lucide-react';
import type { ComponentProps } from 'react';
import { TextField } from '@/components/lw/kit';
import { useSession } from '@/hooks/use-session';
import { cn } from '@/lib/utils';

type Rule = { text: string; ok: (password: string) => boolean };

/** The words for Laravel's rules. Each test is the one that Illuminate\Validation\Rules\Password does. */
const REQUIRED: Record<string, Rule> = {
    lower: { text: 'A small letter, like a', ok: (p) => /\p{Ll}/u.test(p) },
    upper: { text: 'A capital letter, like A', ok: (p) => /\p{Lu}/u.test(p) },
    digit: { text: 'A number, like 7', ok: (p) => /\p{N}/u.test(p) },
    special: { text: 'A sign, like ! or ?', ok: (p) => /[\p{Z}\p{S}\p{P}]/u.test(p) },
};

/** "minlength: 12; required: lower; …" (GET /api/session): the screens never ask for something else than the server. */
function readRules(rules: string): Rule[] {
    return rules.split(';').flatMap((part): Rule[] => {
        const [name, value = ''] = part.split(':').map((s) => s.trim());
        if (name === 'minlength') {
            return [
                { text: `${value} letters, numbers and signs, or more`, ok: (p) => [...p].length >= Number(value) },
            ];
        }

        return name === 'required' && REQUIRED[value] ? [REQUIRED[value]] : [];
    });
}

/** The box for a password that somebody makes. What it needs is written above it and gets a tick while typing. */
export function NewPasswordField({
    value,
    ...rest
}: { value: string } & Omit<ComponentProps<typeof TextField>, 'hint'>) {
    const { passwordRules } = useSession();

    return (
        <TextField
            autoComplete="new-password"
            passwordrules={passwordRules}
            required
            value={value}
            hint={
                <span className="password-rules">
                    {readRules(passwordRules).map(({ text, ok }) => {
                        const done = ok(value);
                        const Icon = done ? Check : Circle;

                        return (
                            <span key={text} className={cn(done && 'done')}>
                                <Icon size={18} aria-hidden />
                                {text}
                                {done && <span className="sr-only"> (done)</span>}
                            </span>
                        );
                    })}
                </span>
            }
            {...rest}
        />
    );
}
