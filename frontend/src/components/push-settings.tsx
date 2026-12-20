import { Bell, X } from 'lucide-react';
import { useState } from 'react';
import { Btn, Switch } from '@/components/lw/ui';
import { usePush } from '@/hooks/use-push';
import { cn } from '@/lib/utils';

type Topics = ReturnType<typeof usePush>['topics'];

function about(topics: Topics): string {
    const what = topics.includes('store')
        ? 'New orders and account applications'
        : topics.includes('offers')
          ? 'The tracking number when your order ships, and new offers'
          : 'The tracking number when your order ships';

    return `${what}, also when this site is closed.`;
}

function InstallSteps() {
    return (
        <ol className="mt-2 list-decimal pl-5 text-[13px] leading-relaxed">
            <li>Open this site in Safari, tap Share and choose Add to Home Screen.</li>
            <li>Open AMANA from its new icon and sign in.</li>
            <li>Turn notifications on there. This needs iOS 16.4 or newer.</li>
        </ol>
    );
}

/** The switch, with help for each device. Shows nothing to people who have no notifications. */
export function PushSettings({ className }: { className?: string }) {
    const { state, busy, set, topics } = usePush();
    if (!state) {
        return null;
    }

    return (
        <section id="notifications" className={cn('scroll-mt-6', className)}>
            <h2 className="text-lg font-semibold">Notifications on this device</h2>
            <p className="mt-1 text-sm text-mute">{about(topics)}</p>
            {(state === 'on' || state === 'off') && (
                <div className={cn('mt-2', busy && 'pointer-events-none opacity-60')} aria-busy={busy}>
                    <Switch
                        checked={state === 'on'}
                        onChange={set}
                        label="Notifications"
                        hint={busy ? 'One moment…' : undefined}
                    />
                    {topics.includes('store') && (
                        <p className="text-xs text-mute">
                            The open back office also plays a sound. After you load it, click anywhere once, or the
                            browser keeps it silent.
                        </p>
                    )}
                </div>
            )}
            {state === 'blocked' && (
                <p className="mt-2 text-sm">
                    This browser blocks notifications from AMANA. Allow them in its settings for this site, then load
                    the page again.
                </p>
            )}
            {state === 'install' && <InstallSteps />}
            {state === 'unsupported' && <p className="mt-2 text-sm">This browser cannot show notifications.</p>}
        </section>
    );
}

const LATER = 'amana.push.later';

/** Offers to turn notifications on, until somebody does or says not now. */
export function PushInvite({ className }: { className?: string }) {
    const { state, busy, set, topics } = usePush();
    const [later, setLater] = useState(() => localStorage.getItem(LATER) === '1');
    const [steps, setSteps] = useState(false);
    if (later || (state !== 'off' && state !== 'install')) {
        return null;
    }

    const dismiss = () => {
        localStorage.setItem(LATER, '1');
        setLater(true);
    };

    return (
        <aside
            aria-label="Notifications"
            className={cn(
                'flex flex-wrap items-center gap-x-4 gap-y-3 rounded-[20px] bg-[#D3E6F7] px-5 py-4 text-[#111]',
                className,
            )}
        >
            <Bell className="size-5 shrink-0" aria-hidden />
            <div className="min-w-0 flex-[1_1_220px]">
                <div className="text-[15px] font-semibold">
                    {topics.includes('store') ? 'Know about every order at once' : 'Know when your order ships'}
                </div>
                <div className="text-[13px]">{about(topics)}</div>
                {steps && <InstallSteps />}
            </div>
            <div className="flex items-center gap-2">
                {!steps && (
                    <Btn size="sm" disabled={busy} onClick={() => (state === 'install' ? setSteps(true) : set(true))}>
                        {state === 'install' ? 'Show me how' : busy ? 'One moment…' : 'Turn on'}
                    </Btn>
                )}
                <button
                    type="button"
                    onClick={dismiss}
                    aria-label="Not now"
                    title="Not now"
                    className="btn flex size-9 items-center justify-center rounded-full"
                >
                    <X className="size-4" aria-hidden />
                </button>
            </div>
        </aside>
    );
}
