import { PropsWithChildren, ReactNode, useEffect, useState } from "react";
import {AppSidebar} from "@/components/app-sidebar";
import {SidebarInset, SidebarProvider, SidebarTrigger} from "@/components/ui/sidebar";
import { NavUser } from "@/components/nav-user";
import { HeaderRecentPages } from "@/components/header-recent-pages";
import { HeaderCalculator } from "@/components/header-calculator";
import { HeaderMessenger } from "@/components/header-messenger";
import { Button } from "@/components/ui/button";
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";
import { ChevronRight, Home, Maximize, Minimize, UserX } from "lucide-react";
import { usePage, Head, Link, router } from "@inertiajs/react";
import { PageProps } from "@/types";
import { BrandProvider, useBrand } from "@/contexts/brand-context";
import CookieConsent from "@/components/cookie-consent";
import { useFavicon } from "@/hooks/use-favicon";
import { useTranslation } from 'react-i18next';
import { useFormFields } from '@/hooks/useFormFields';
import { getImagePath } from '@/utils/helpers';

const iconButtonClass = "h-9 w-9 shrink-0 rounded-xl border bg-background text-muted-foreground shadow-sm hover:bg-accent hover:text-foreground";

function AuthenticatedLayoutContent({
    header,
    children,
    breadcrumbs,
    pageTitle,
    pageActions
}: PropsWithChildren<{
    header?: ReactNode;
    breadcrumbs?: Array<{label: string, url?: string}>;
    pageTitle?: string;
    pageActions?: ReactNode;
    className?: string;
}>) {
    const { t } = useTranslation();
    const { auth, companyAllSetting, adminAllSetting } = usePage<PageProps>().props as any;
    const { settings } = useBrand();
    useFavicon();

    const generalAlerts = useFormFields('generalAlert', {}, () => {}, {});
    const isRtl = settings.layoutDirection === 'rtl';
    const [isFullscreen, setIsFullscreen] = useState(false);

    useEffect(() => {
        const onChange = () => setIsFullscreen(!!document.fullscreenElement);
        document.addEventListener('fullscreenchange', onChange);
        return () => document.removeEventListener('fullscreenchange', onChange);
    }, []);

    const toggleFullscreen = () => {
        if (document.fullscreenElement) {
            document.exitFullscreen?.();
        } else {
            document.documentElement.requestFullscreen?.().catch(() => {});
        }
    };

    const separator = <ChevronRight className={`h-3.5 w-3.5 shrink-0 text-muted-foreground/60 ${isRtl ? 'rotate-180' : ''}`} />;

    return (
        <>
        <Head title={adminAllSetting?.metaTitle}>
            {adminAllSetting?.metaKeywords && (
                <meta name="keywords" content={adminAllSetting.metaKeywords} />
            )}
            {adminAllSetting?.metaDescription && (
                <meta name="description" content={adminAllSetting.metaDescription} />
            )}
            {adminAllSetting?.metaImage && (
                <meta property="og:image" content={getImagePath(adminAllSetting.metaImage)} />
            )}
        </Head>
        <div
            className={settings.layoutDirection === 'rtl' ? 'rtl' : 'ltr'}
            data-theme={settings.themeMode}
            dir={settings.layoutDirection === 'rtl' ? 'rtl' : 'ltr'}
            style={{ direction: settings.layoutDirection === 'rtl' ? 'rtl' : 'ltr' }}
        >
        <SidebarProvider defaultOpen={true}>
            <AppSidebar />

            <SidebarInset className="overflow-visible"
                style={{ direction: settings.layoutDirection === 'rtl' ? 'rtl' : 'ltr' }}
                dir={settings.layoutDirection === 'rtl' ? 'rtl' : 'ltr'}
            >
                <header className="sticky top-0 z-20 mb-3 grid min-w-0 grid-cols-[auto_minmax(0,1fr)] items-center gap-x-2 gap-y-2 border-b bg-background/95 px-3 py-3 md:rounded-t-xl md:px-5 xl:grid-cols-[minmax(0,1fr)_auto]">
                    <div className="flex min-w-0 items-center gap-2 md:gap-3 xl:col-start-1 xl:row-start-1">
                        <SidebarTrigger className={iconButtonClass} />
                    </div>

                    <nav aria-label="breadcrumb" className="col-span-2 row-start-2 min-w-0 overflow-x-auto xl:col-span-1 xl:col-start-1 xl:row-start-1 xl:ms-12">
                        <ol className="flex min-w-max items-center gap-1.5 py-1 text-sm">
                            <li className="flex shrink-0 items-center">
                                <Link href={route('dashboard')} className="flex items-center gap-1.5 rounded-sm text-muted-foreground transition-colors hover:text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary">
                                    <Home className="h-4 w-4" />
                                    <span>{t('Dashboard')}</span>
                                </Link>
                            </li>
                            {breadcrumbs?.map((crumb, index) => {
                                const isLast = index === breadcrumbs.length - 1;
                                return (
                                    <li key={index} className="flex shrink-0 items-center gap-1.5">
                                        {separator}
                                        {isLast ? (
                                            <span aria-current="page" className="font-semibold text-primary">{crumb.label}</span>
                                        ) : crumb.url ? (
                                            <Link href={crumb.url} className="rounded-sm text-muted-foreground transition-colors hover:text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary">{crumb.label}</Link>
                                        ) : (
                                            <span className="text-muted-foreground">{crumb.label}</span>
                                        )}
                                    </li>
                                );
                            })}
                        </ol>
                    </nav>

                    <div className="col-start-2 row-start-1 flex min-w-0 items-center justify-end gap-1.5 md:gap-2">
                        <HeaderMessenger triggerClassName={iconButtonClass} />

                        <HeaderRecentPages
                            currentTitle={breadcrumbs?.[breadcrumbs.length - 1]?.label}
                            triggerClassName={iconButtonClass}
                        />

                        <HeaderCalculator triggerClassName={iconButtonClass} />

                        <Tooltip delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button variant="ghost" size="icon" onClick={toggleFullscreen} className={`hidden md:inline-flex ${iconButtonClass}`}>
                                    {isFullscreen ? <Minimize className="h-4 w-4" /> : <Maximize className="h-4 w-4" />}
                                    <span className="sr-only">{isFullscreen ? t('Exit Fullscreen') : t('Fullscreen')}</span>
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>{isFullscreen ? t('Exit Fullscreen') : t('Fullscreen')}</TooltipContent>
                        </Tooltip>

                        {auth.impersonating && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => router.post(route('users.leave-impersonation'))}
                                className="h-9 shrink-0 rounded-xl text-orange-600 border-orange-600 hover:bg-transparent hover:text-orange-600"
                                title={t('Leave Login As User')}
                                aria-label={t('Leave Login As User')}
                            >
                                <UserX className="h-4 w-4 2xl:me-2" />
                                <span className="hidden 2xl:inline">{t('Leave Login As User')}</span>
                            </Button>
                        )}

                        <div className="mx-1 hidden h-6 w-px bg-border md:block" />

                        <NavUser user={auth.user} inHeader={true} />
                    </div>
                </header>

                <main className="p-4 md:pt-0 min-h-0 w-full">
                    {pageTitle && (
                        <div className="flex items-center mb-4" dir={settings.layoutDirection}>
                            <h1 className="text-xl font-semibold text-gray-900 dark:text-white flex-1">{pageTitle}</h1>
                            <div className="flex-shrink-0">{pageActions}</div>
                        </div>
                    )}
                    {children}
                </main>
            </SidebarInset>
        </SidebarProvider>
        <CookieConsent settings={adminAllSetting || {}} />
        {generalAlerts.map((alert) => (
            <div key={alert.id}>{alert.component}</div>
        ))}

        </div>
        </>
    );
}

export default function AuthenticatedLayout(props: PropsWithChildren<{
    header?: ReactNode;
    breadcrumbs?: Array<{label: string, url?: string}>;
    pageTitle?: string;
    pageActions?: ReactNode;
    className?: string;
}>) {
    return (
        <BrandProvider>
            <AuthenticatedLayoutContent {...props} />
        </BrandProvider>
    );
}
