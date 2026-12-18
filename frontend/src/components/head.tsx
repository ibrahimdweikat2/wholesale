const appName = import.meta.env.VITE_APP_NAME || 'AMANA';

/** The browser tab title of a screen. React 19 moves <title> into <head>. */
export function Head({ title }: { title?: string }) {
    return <title>{title ? `${title} · ${appName}` : appName}</title>;
}
