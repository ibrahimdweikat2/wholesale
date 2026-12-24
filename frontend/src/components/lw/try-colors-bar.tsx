import { useState } from 'react';
import { useAppDispatch } from '@/app/hooks';
import { Button } from '@/components/lw/kit';
import { saveAppearance } from '@/features/admin/adminThunks';
import { stopTrying, triedColors } from '@/features/session/tryColors';
import { useSession } from '@/hooks/use-session';
import { useVisit } from '@/hooks/use-visit';

/** Over the store while the owner tries other colors. Nobody else sees them. */
export function TryColorsBar() {
    const trial = triedColors();
    const { theme } = useSession();
    const dispatch = useAppDispatch();
    const go = useVisit();
    const [busy, setBusy] = useState(false);
    if (!trial) {
        return null;
    }

    const back = () => {
        stopTrying(theme.vars);
        go('/admin/appearance');
    };
    const use = () => {
        setBusy(true);
        void dispatch(saveAppearance({ palette: trial.key }))
            .unwrap()
            .then(() => {
                stopTrying(trial.vars);
                go('/admin/appearance');
            })
            .catch(() => setBusy(false));
    };

    return (
        <div
            className="sticky top-0 z-20 border-b-2 border-ink bg-canvas"
            role="region"
            aria-label="You are trying colors"
        >
            <div className="page-wrap row spread gap-3 py-2.5">
                <p>
                    <b>You are trying “{trial.name}”.</b> Nobody else sees it.
                </p>
                <div className="row gap-2">
                    <Button className="small" disabled={busy} onClick={use}>
                        Use these colors
                    </Button>
                    <Button className="small" kind="secondary" onClick={back}>
                        Stop trying
                    </Button>
                </div>
            </div>
        </div>
    );
}
