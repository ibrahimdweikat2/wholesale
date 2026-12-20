import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { pushState, turnPushOff, turnPushOn } from '@/features/push/push';
import type { PushState } from '@/features/push/push';
import { useSession } from '@/hooks/use-session';

/** The switch in one place (the back office) has to follow the one in another (the profile). */
const CHANGED = 'amana:push';

/** Notifications on this device. `state` is null while the browser answers, and for people who have none. */
export function usePush() {
    const { auth, push } = useSession();
    const userId = auth.user?.id;
    const key = push?.key;
    const [state, setState] = useState<PushState | null>(null);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        if (!userId || !key) {
            setState(null);

            return;
        }
        const read = () => void pushState(userId).then(setState, () => setState('unsupported'));
        read();
        window.addEventListener(CHANGED, read);

        return () => window.removeEventListener(CHANGED, read);
    }, [userId, key]);

    const set = (on: boolean) => {
        if (!userId || !key) {
            return;
        }
        setBusy(true);
        (on ? turnPushOn(key, userId) : turnPushOff())
            .catch(() => toast.error('Notifications could not be changed on this device. Please try again.'))
            .finally(() => {
                setBusy(false);
                window.dispatchEvent(new Event(CHANGED));
            });
    };

    return { state, busy, set, topics: push?.topics ?? [] };
}
