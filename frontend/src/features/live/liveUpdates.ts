import type Pusher from 'pusher-js';
import { send } from '@/lib/http';
import type { Live } from '@/types';

/** An alert for the admins (backend: App\Events\AdminAlerted). */
export type Alert = { title: string; body: string; url: string; tag: string };

/**
 * The WebSocket of the back office (Laravel Reverb speaks the protocol of Pusher). "change" only says that
 * something is different: the screen asks the API again. It is also called after each (new) connection, because
 * something may have happened in between. pusher-js connects again by itself.
 */
export function connectLive(live: Live, on: { change: () => void; alert: (alert: Alert) => void }): () => void {
    let pusher: Pusher | undefined;
    let left = false;

    // Its own file: the storefront never downloads it.
    void import('pusher-js')
        .then(({ default: Client }) => {
            if (left) {
                return;
            }
            pusher = new Client(live.key, {
                cluster: '',
                wsHost: live.host,
                wsPort: live.port,
                wssPort: live.port,
                forceTLS: live.scheme === 'https',
                enabledTransports: ['ws', 'wss'],
                channelAuthorization: {
                    customHandler: ({ socketId, channelName }, done) => {
                        send<{ auth: string }>(
                            'post',
                            '/api/broadcasting/auth',
                            { socket_id: socketId, channel_name: channelName },
                            { quiet: true, skipRedirect: true },
                        ).then(
                            (answer) => done(null, answer),
                            (error: Error) => done(error, null),
                        );
                    },
                },
            });
            pusher
                .subscribe('private-staff')
                .bind('changed', on.change)
                .bind('pusher:subscription_succeeded', on.change);
            if (live.alerts) {
                pusher.subscribe('private-admin-alerts').bind('alert', on.alert);
            }
        })
        .catch(() => undefined); // Without it the back office works as before, without live updates.

    return () => {
        left = true;
        pusher?.disconnect();
    };
}
