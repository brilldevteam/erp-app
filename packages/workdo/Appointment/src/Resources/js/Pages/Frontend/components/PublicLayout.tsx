import { ReactNode, useEffect } from 'react';
import { Head, usePage } from '@inertiajs/react';
import Header from './Header';
import Footer from './Footer';
import { getImagePath } from '@/utils/helpers';

interface AppointmentSettings {
    title_text?: string;
    favicon?: string;
    [key: string]: unknown;
}

interface SharedProps {
    appointmentSettings: AppointmentSettings;
    [key: string]: unknown;
}

interface PublicLayoutProps {
    children: ReactNode;
    title: string;
    showSearchButton?: boolean;
}

export default function PublicLayout({
    children,
    title,
    showSearchButton = true
}: PublicLayoutProps) {
    const { appointmentSettings } = usePage<SharedProps>().props;
    const pageTitle = `${appointmentSettings?.title_text || 'MeetSpace'} - ${title}`;

    useEffect(() => {
        const styleId = 'appointment-frontend-toast-style';
        const style = document.createElement('style');
        style.id = styleId;
        style.textContent = `
            [data-sonner-toaster] {
                --viewport-padding: 16px !important;
                top: 16px !important;
                right: 16px !important;
                left: auto !important;
                bottom: auto !important;
                transform: none !important;
            }
            [data-sonner-toast][data-type='success'] {
                background: linear-gradient(to right, #10b981, #16a34a) !important;
                color: #fff !important;
                border: none !important;
                box-shadow: 0 10px 25px rgba(16,185,129,0.35) !important;
            }
            [data-sonner-toast][data-type='error'] {
                background: linear-gradient(to right, #ef4444, #e11d48) !important;
                color: #fff !important;
                border: none !important;
                box-shadow: 0 10px 25px rgba(239,68,68,0.35) !important;
            }
            [data-sonner-toast][data-type='info'] {
                background: linear-gradient(to right, #3b82f6, #4f46e5) !important;
                color: #fff !important;
                border: none !important;
                box-shadow: 0 10px 25px rgba(59,130,246,0.35) !important;
            }
            [data-sonner-toast][data-type='warning'] {
                background: linear-gradient(to right, #f59e0b, #f97316) !important;
                color: #fff !important;
                border: none !important;
                box-shadow: 0 10px 25px rgba(245,158,11,0.35) !important;
            }
            [data-sonner-toast] [data-title] { color: #fff !important; font-weight: 600 !important; }
            [data-sonner-toast] [data-description] { color: rgba(255,255,255,0.9) !important; }
            [data-sonner-toast] [data-icon] svg { color: #fff !important; }
        `;
        document.head.appendChild(style);

        return () => {
            document.getElementById(styleId)?.remove();
        };
    }, []);

    return (
        <div className="min-h-screen bg-white dark:bg-card flex flex-col">
            <Head title={pageTitle}>
                {appointmentSettings?.favicon && <link rel="icon" href={getImagePath(appointmentSettings.favicon)} />}
            </Head>

            <Header showSearchButton={showSearchButton} />

            <div className="flex-1 flex flex-col">
                {children}
            </div>

            <Footer />
        </div>
    );
}
