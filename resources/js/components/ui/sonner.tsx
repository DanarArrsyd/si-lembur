import { useFlashToast } from '@/hooks/use-flash-toast';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

function Toaster({ ...props }: ToasterProps) {
    useFlashToast();

    return (
        <Sonner
            theme="light"
            className="toaster group"
            position="bottom-right"
            style={
                {
                    '--normal-bg': 'var(--surface)',
                    '--normal-text': 'var(--ink)',
                    '--normal-border': 'var(--line)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
