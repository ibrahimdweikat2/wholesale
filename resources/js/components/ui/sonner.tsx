import { Toaster as Sonner, type ToasterProps } from 'sonner';
import { useFlashToast } from '@/hooks/use-flash-toast';

function Toaster({ ...props }: ToasterProps) {
    useFlashToast();

    return (
        <Sonner
            theme="light"
            className="toaster group"
            position="bottom-right"
            richColors
            closeButton
            style={
                {
                    '--normal-bg': '#ffffff',
                    '--normal-text': '#111111',
                    '--normal-border': '#e6e6e2',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
