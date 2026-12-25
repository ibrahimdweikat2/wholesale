import { useEffect, useState } from 'react';
import { useRouteError } from 'react-router';
import { reloadOnce, siteStatus } from '@/lib/reload';
import { PageCodeError } from './lazyPage';
import { ProgressBar, ScreenError } from './Screen';

/**
 * A page whose code did not arrive, or that broke while it was shown. It takes the place of React Router's own error
 * screen, which shows the text of the error to everybody.
 *
 * The code of a page is a file of one release (nginx keeps the files of the release before it too). Somebody who left the
 * store open for longer asks for a file that is gone: loading the site again brings the new release.
 */
export function PageError() {
    const error = useRouteError();
    const noCode = error instanceof PageCodeError;
    const [status, setStatus] = useState<number | null>(noCode ? null : 500);

    useEffect(() => {
        if (!noCode) {
            return;
        }
        let left = false;
        void siteStatus().then((site) => {
            if (!left && !(site === 200 && reloadOnce())) {
                setStatus(site === 0 ? 0 : 500);
            }
        });

        return () => {
            left = true;
        };
    }, [error, noCode]);

    return status === null ? <ProgressBar /> : <ScreenError status={status} />;
}
