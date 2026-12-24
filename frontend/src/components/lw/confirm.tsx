import { useEffect, useRef, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { Button } from '@/components/lw/kit';

/**
 * A button for something that cannot be undone. The first press asks in the same
 * place, the second one does it: no window opens over the page.
 */
export function Confirm({
    question,
    yes,
    no = 'No, keep it',
    onYes,
    children,
    ...button
}: {
    question: ReactNode;
    yes: string;
    no?: string;
    onYes: () => void;
} & Omit<ComponentProps<typeof Button>, 'onClick' | 'type'>) {
    const [asking, setAsking] = useState(false);
    const keep = useRef<HTMLButtonElement>(null);
    const ask = useRef<HTMLButtonElement>(null);
    const asked = useRef(false);

    useEffect(() => {
        if (asking) {
            asked.current = true;
            keep.current?.focus();
        } else if (asked.current) {
            ask.current?.focus();
        }
    }, [asking]);

    return asking ? (
        <div className="confirm" role="group" aria-label="Are you sure?">
            <p role="alert">{question}</p>
            <div className="row gap-2">
                <Button
                    kind="danger"
                    className="small"
                    onClick={() => {
                        setAsking(false);
                        onYes();
                    }}
                >
                    {yes}
                </Button>
                <Button ref={keep} kind="secondary" className="small" onClick={() => setAsking(false)}>
                    {no}
                </Button>
            </div>
        </div>
    ) : (
        <Button ref={ask} {...button} onClick={() => setAsking(true)}>
            {children}
        </Button>
    );
}
