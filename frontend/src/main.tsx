import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { Provider } from 'react-redux';
import { RouterProvider } from 'react-router/dom';
import { store } from '@/app/store';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { openFromNotifications, resumePush } from '@/features/push/push';
import { keepSessionFresh } from '@/features/session/keepSessionFresh';
import { sessionEnded } from '@/features/session/sessionSlice';
import { fetchSession } from '@/features/session/sessionThunks';
import { configureHttp } from '@/lib/http';
import { setNavigator } from '@/lib/navigation';
import { router } from '@/router';
import { toast } from 'sonner';
import './index.css';

setNavigator((to, options) => void router.navigate(to, options));
configureHttp({ onUnauthenticated: () => store.dispatch(sessionEnded()) });

/**
 * Start-up: the session (who is signed in, theme, cart badge) and the data of
 * the first screen load at the same time. Until the session arrives, the
 * layouts show skeletons where they depend on it (header buttons, side menus).
 * The XSRF-TOKEN cookie comes with the session answer (src/lib/http.ts).
 */
// The link in the verification email comes back here with ?verified=1 (backend config/fortify.php).
const justVerified = new URLSearchParams(window.location.search).get('verified') === '1';

void store.dispatch(fetchSession()).then(() => {
    void resumePush(store.getState().session.data).catch(() => undefined);
    if (justVerified && store.getState().session.data.auth.user?.emailVerified) {
        toast.success('Your email address is verified.');
    }
});
keepSessionFresh(store);
openFromNotifications();

createRoot(document.getElementById('app')!).render(
    <StrictMode>
        <Provider store={store}>
            <TooltipProvider delayDuration={0}>
                <RouterProvider router={router} />
                <Toaster />
            </TooltipProvider>
        </Provider>
    </StrictMode>,
);
