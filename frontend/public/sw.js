// Shows the notifications of AMANA, also when the site is closed. Registered when somebody turns them on
// (src/features/push/push.ts). It does nothing else: pages and files always come from the network.

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

const windows = () => self.clients.matchAll({ type: 'window', includeUncontrolled: true });

/** The open back office plays its own sound (src/hooks/use-live-admin.ts). No answer means no. */
function willRing(client) {
    return new Promise((answer) => {
        const channel = new MessageChannel();
        channel.port1.onmessage = (event) => answer(event.data === true);
        client.postMessage({ type: 'will-you-ring' }, [channel.port2]);
        setTimeout(() => answer(false), 300);
    });
}

async function show(event) {
    let message = {};
    try {
        message = event.data.json();
    } catch {
        // A browser insists on a notification for every message, so an unreadable one still shows something.
    }
    const ringing = await Promise.all((await windows()).map(willRing));

    await self.registration.showNotification(message.title || 'AMANA', {
        body: message.body,
        tag: message.tag,
        data: message.data,
        icon: '/favicon-192.png',
        silent: ringing.includes(true),
    });
}

async function open(path) {
    // Never another site, whatever the message says.
    const url = new URL(path || '/', self.location.origin);
    const target = url.origin === self.location.origin ? url.pathname + url.search : '/';

    const [client] = await windows();
    if (client) {
        client.postMessage({ type: 'open', url: target });
        await client.focus();
    } else {
        await self.clients.openWindow(target);
    }
}

self.addEventListener('push', (event) => event.waitUntil(show(event)));
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil(open(event.notification.data?.url));
});
