import { useEffect, useRef, useState } from 'react';
import { whenVisible } from '@/lib/in-view';

/** True once the element came near the viewport (it stays true). `eager` skips the wait. */
export function useInView<T extends Element>(eager = false) {
    const ref = useRef<T>(null);
    const [inView, setInView] = useState(eager);

    useEffect(() => {
        if (eager || inView || !ref.current) {
            return;
        }

        return whenVisible(ref.current, () => setInView(true));
    }, [eager, inView]);

    return [ref, inView] as const;
}
