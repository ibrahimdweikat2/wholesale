import { send } from '@/lib/http';
import { navigateTo, ownPath } from '@/lib/navigation';
import type { SessionData } from '@/types';

/**
 * Notifications on this device, also when the site is closed (Web Push). The browser keeps a subscription
 * and the API its address; public/sw.js shows what arrives.
 */
export type PushState =
    | 'on'
    | 'off'
    /** The person said no before. Only the settings of the browser can change that. */
    | 'blocked'
    /** iPhone and iPad: only for a site on the Home Screen. */
    | 'install'
    | 'unsupported';

/** Who turned it on here. Somebody else who signs in on this device does not get it by itself. */
const OWNER = 'amana.push.user';

/** What the API knows of this device already, so that not every page load has to tell it again. */
const KNOWN = 'amana.push.known';
const KNOWN_FOR_MS = 12 * 3600 * 1000;

const supported = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

const apple = () =>
    /iPhone|iPad|iPod/.test(navigator.userAgent) ||
    (navigator.userAgent.includes('Macintosh') && navigator.maxTouchPoints > 1);

async function subscription(): Promise<PushSubscription | null> {
    if (!supported()) {
        return null;
    }
    const worker = await navigator.serviceWorker.getRegistration();

    return (await worker?.pushManager.getSubscription()) ?? null;
}

export async function pushState(userId: number): Promise<PushState> {
    if (!supported()) {
        return apple() && !window.matchMedia('(display-mode: standalone)').matches ? 'install' : 'unsupported';
    }
    if (Notification.permission === 'denied') {
        return 'blocked';
    }

    const mine = Notification.permission === 'granted' && localStorage.getItem(OWNER) === String(userId);

    return mine && (await subscription()) ? 'on' : 'off';
}

/** Call it straight from a click: browsers only ask for permission then. */
export async function turnPushOn(key: string, userId: number): Promise<void> {
    if ((await Notification.requestPermission()) !== 'granted') {
        return;
    }
    await subscribe(key, userId, true);
    localStorage.setItem(OWNER, String(userId));
}

export async function turnPushOff(): Promise<void> {
    const current = await subscription();
    localStorage.removeItem(OWNER);
    localStorage.removeItem(KNOWN);
    if (current) {
        // First here: then nothing arrives any more, also when the API cannot be reached now.
        await current.unsubscribe();
        await send(
            'delete',
            '/api/push-subscription',
            { endpoint: current.endpoint },
            { quiet: true, skipRedirect: true },
        ).catch(() => undefined); // The push service tells the API later that this address is gone.
    }
}

/**
 * The address of this device, for the request that signs out: that ends the notifications too. One request for both,
 * so that nothing can turn them on again in between. They come back when the same person signs in here again.
 */
export async function pushEndpoint(): Promise<string | undefined> {
    return (await subscription())?.endpoint;
}

/**
 * On each page load, because browsers may change the address. After signing in or with a new password the API has
 * forgotten this device: then `again` tells it in any case.
 */
export async function resumePush({ auth, push }: SessionData, again = false): Promise<void> {
    if (push && auth.user && supported() && Notification.permission === 'granted') {
        if (localStorage.getItem(OWNER) === String(auth.user.id)) {
            await subscribe(push.key, auth.user.id, again);
        }
    }
}

async function subscribe(key: string, userId: number, again: boolean): Promise<void> {
    await navigator.serviceWorker.register('/sw.js');
    const worker = await navigator.serviceWorker.ready;
    const wanted = bytes(key);

    let current = await worker.pushManager.getSubscription();
    const used = current?.options.applicationServerKey;
    if (current && (!used || !same(new Uint8Array(used), wanted))) {
        await current.unsubscribe(); // made with an older key of the server
        current = null;
    }
    current ??= await inTime(worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: wanted }));

    const { endpoint, keys } = current.toJSON();
    const device = `${userId} ${endpoint}`;
    const [time, known] = (localStorage.getItem(KNOWN) ?? '').split('|');
    if (!again && known === device && Date.now() - Number(time) < KNOWN_FOR_MS) {
        return;
    }
    await send('post', '/api/push-subscription', { endpoint, keys }, { quiet: true, skipRedirect: true });
    localStorage.setItem(KNOWN, `${Date.now()}|${device}`);
}

/** The browser asks its push service (Google, Apple, …) here. Now and then that never answers: then somebody can try again. */
function inTime<T>(answer: Promise<T>): Promise<T> {
    return Promise.race([
        answer,
        new Promise<never>((_, reject) =>
            setTimeout(() => reject(new Error('The push service does not answer.')), 20_000),
        ),
    ]);
}

function bytes(base64url: string): Uint8Array<ArrayBuffer> {
    const text = atob(base64url.replace(/-/g, '+').replace(/_/g, '/'));

    return Uint8Array.from(text, (letter) => letter.charCodeAt(0));
}

const same = (a: Uint8Array, b: Uint8Array) => a.length === b.length && a.every((byte, i) => byte === b[i]);

/** A click on a notification opens its screen here, without loading the app again (public/sw.js). */
export function openFromNotifications(): void {
    navigator.serviceWorker?.addEventListener('message', (event: MessageEvent<{ type?: string; url?: string }>) => {
        const path = event.data?.type === 'open' ? ownPath(event.data.url ?? null) : null;
        if (path) {
            navigateTo(path);
        }
    });
}
