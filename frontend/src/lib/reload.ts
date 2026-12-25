import { toast } from 'sonner';

const KEY = 'amana.reloadedAt';

/** Whether the site itself answers: its status, or 0 without a connection. Not the API, which is another server. */
export async function siteStatus(): Promise<number> {
    try {
        const answer = await fetch('/', { method: 'HEAD', cache: 'no-store', signal: AbortSignal.timeout(8000) });

        return answer.status;
    } catch {
        return 0;
    }
}

/** "Try again" on an error page. Without a connection the page stays: loading it would end on the error page of the browser. */
export async function loadAgain(): Promise<void> {
    if ((await siteStatus()) === 0) {
        toast.error('We still cannot reach the server. Check your internet connection and try again.');

        return;
    }
    window.location.reload();
}

/** Loads the site again by itself, at most once a minute, so a page that always fails does not load for ever. */
export function reloadOnce(): boolean {
    try {
        if (Date.now() - Number(sessionStorage.getItem(KEY) ?? 0) < 60_000) {
            return false;
        }
        sessionStorage.setItem(KEY, String(Date.now()));
    } catch {
        // storage unavailable: nothing would stop it from loading again and again
        return false;
    }
    window.location.reload();

    return true;
}
