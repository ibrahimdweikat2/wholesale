import { useEffect } from 'react';
import { toast } from 'sonner';
import { useAppDispatch } from '@/app/hooks';
import { connectLive } from '@/features/live/liveUpdates';
import type { Alert } from '@/features/live/liveUpdates';
import { canRing, prepareSound, ring } from '@/features/live/sound';
import { pushState } from '@/features/push/push';
import { refreshScreen } from '@/features/screens/screenThunks';
import { fetchAdminCounts } from '@/features/session/sessionThunks';
import { useSession } from '@/hooks/use-session';
import { navigateTo } from '@/lib/navigation';
import type { Live } from '@/types';

const visible = () => document.visibilityState === 'visible';

/** Keeps the open back office up to date, and tells the admins about new orders with a message and a sound. */
export function useLiveAdmin(): void {
    const dispatch = useAppDispatch();
    const { live, auth } = useSession();
    const userId = auth.user?.id;
    // The session loads again and again; only another address or role needs another connection.
    const config = live ? JSON.stringify(live) : null;

    useEffect(() => {
        if (!config || !userId) {
            return;
        }
        const live = JSON.parse(config) as Live;

        // Several changes at once (an order and its payment) are one refresh.
        let soon: ReturnType<typeof setTimeout> | undefined;
        const change = () => {
            clearTimeout(soon);
            soon = setTimeout(() => {
                void dispatch(refreshScreen());
                void dispatch(fetchAdminCounts());
            }, 200);
        };

        const alert = async ({ title, body, url, tag }: Alert) => {
            toast(title, {
                id: tag,
                description: body,
                duration: 20_000,
                // Not over the buttons of the open order, which are at the bottom.
                position: 'top-right',
                action: { label: 'Open', onClick: () => navigateTo(url) },
            });
            // In a tab that nobody sees, the notification of the device makes the sound.
            if (visible() || (await pushState(userId)) !== 'on') {
                ring();
            }
        };

        // public/sw.js asks, so that the notification and this page do not make a sound together.
        const answer = (event: MessageEvent<{ type?: string }>) => {
            if (event.data?.type === 'will-you-ring') {
                event.ports[0]?.postMessage(live.alerts && visible() && canRing());
            }
        };

        const quiet = live.alerts ? prepareSound() : undefined;
        const disconnect = connectLive(live, { change, alert: (a) => void alert(a) });
        navigator.serviceWorker?.addEventListener('message', answer);

        return () => {
            clearTimeout(soon);
            quiet?.();
            disconnect();
            navigator.serviceWorker?.removeEventListener('message', answer);
        };
    }, [config, userId, dispatch]);
}
