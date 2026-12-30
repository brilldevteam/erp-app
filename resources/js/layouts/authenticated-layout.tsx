import { PropsWithChildren, ReactNode, Fragment, useEffect, useState } from "react";
import {AppSidebar} from "@/components/app-sidebar";
import {SidebarInset, SidebarProvider, SidebarTrigger} from "@/components/ui/sidebar";
import {Separator} from "@/components/ui/separator";
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbLink,
    BreadcrumbSeparator,
} from "@/components/ui/breadcrumb";
import { AppearancePanel } from "@/components/appearance-panel";
import { ActiveStatusButton } from "@/components/active-status";
import { LanguageSwitcher } from "@/components/language-switcher";
import { useWorkspaceMode } from "@/hooks/use-workspace";
import { AppSwitcher } from "@/components/workspace/app-switcher";
import { homeHref } from "@/utils/workspace/modules";
import { CommandPalette } from "@/components/workspace/command-palette";
import { HeaderRecentPages } from "@/components/header-recent-pages";
import { HeaderCalculator } from "@/components/header-calculator";
import { HeaderMessenger } from "@/components/header-messenger";
import { NavigationSpinner } from "@/components/navigation-spinner";
import { WhatsNewPopup } from "@/components/whats-new/whats-new-popup";
import { InstallAppCard } from "@/components/install-app-card";
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";
import { usePage, Head, Link, router } from "@inertiajs/react";
import { PageProps } from "@/types";
import { BrandProvider, useBrand } from "@/contexts/brand-context";
import CookieConsent from "@/components/cookie-consent";
import { useFavicon } from "@/hooks/use-favicon";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { UserX, Bot, Maximize, Minimize } from "lucide-react";
import { useFormFields } from '@/hooks/useFormFields';
import { getImagePath } from '@/utils/helpers';
import { SessionRevocationProvider } from '@/contexts/session-revocation-context';
import HelpdeskPopupNotifications from '@/components/helpdesk-popup-notifications';

const headerIconClass = "h-8 w-8 shrink-0 rounded-lg text-muted-foreground hover:bg-accent hover:text-foreground";

function AuthenticatedLayoutContent({
    header,
    children,
    breadcrumbs,
    hideBreadcrumbs = false,
    pageTitle,
    pageActions
}: PropsWithChildren<{
    header?: ReactNode;
    breadcrumbs?: Array<{label: string, url?: string}>;
    hideBreadcrumbs?: boolean;
    pageTitle?: string;
    pageActions?: ReactNode;
    className?: string;
}>) {
    const { t } = useTranslation();
    const { auth, companyAllSetting, adminAllSetting } = usePage<PageProps>().props as any;
    const { settings, getLogoSrc, getPreviewUrl } = useBrand();
    const logoUrl = getLogoSrc() ? getPreviewUrl(getLogoSrc()) : '';
    useFavicon();
    const workspaceOn = useWorkspaceMode().mode === 'workspace';
    // Home of the workspace menu is the place to choose an app, so it has no sidebar at all.
    const { url } = usePage();
    const homeOnly = workspaceOn && url.split('?')[0] === new URL(route('workspace.home'), window.location.origin).pathname;

    const generalAlerts = useFormFields('generalAlert', {}, () => {}, {});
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

    // Check if current page is AI Agent chat page
    const isAIAgentPage = window.location.pathname.includes('/ai-agent/chat');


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
            className={`${settings.layoutDirection === 'rtl' ? 'rtl' : 'ltr'} max-w-full overflow-x-hidden`}
            data-theme={settings.themeMode}
            dir={settings.layoutDirection === 'rtl' ? 'rtl' : 'ltr'}
            style={{
                direction: settings.layoutDirection === 'rtl' ? 'rtl' : 'ltr',
                // Wazely style: frosted panels over the logo gradient, cyan on the left to purple on the right.
                ...(settings.sidebarVariant === 'wazely' && { background: 'linear-gradient(90deg, rgba(25, 227, 255, 0.22) 0%, rgba(140, 170, 255, 0.16) 50%, rgba(214, 140, 255, 0.24) 100%)' }),
                // Glass style: a soft tinted backdrop so the frosted sidebar and header show through.
                ...(settings.sidebarVariant === 'glass' && { background: 'radial-gradient(circle at 15% 10%, hsl(var(--primary) / 0.14), transparent 45%), radial-gradient(circle at 85% 90%, hsl(var(--primary) / 0.10), transparent 50%)' }),
            }}
        >
        <SidebarProvider defaultOpen={true}>
            {!homeOnly && <AppSidebar />}

            <SidebarInset className={`max-w-full overflow-x-hidden overflow-y-visible ${settings.sidebarVariant === 'glass' || settings.sidebarVariant === 'wazely' ? 'bg-transparent' : 'bg-slate-50/70 dark:bg-slate-950'}`}
                style={{ direction: settings.layoutDirection === 'rtl' ? 'rtl' : 'ltr' }}
                dir={settings.layoutDirection === 'rtl' ? 'rtl' : 'ltr'}
            >
                <header
                    className={`sticky top-0 z-30 mb-2 flex h-12 min-w-0 shrink-0 items-center justify-between gap-1 border-b border-slate-200/80 px-2 py-2 backdrop-blur-xl sm:h-14 sm:gap-2 sm:px-4 md:ps-6 md:pe-11 dark:border-slate-800 ${settings.sidebarVariant === 'minimal'
                        ? 'w-full bg-white/90 shadow-[0_1px_8px_rgba(15,23,42,0.035)] dark:bg-slate-950/90'
                        // Floating and Glass: the header is a card that matches the sidebar (border, rounded corners, shadow),
                        // with the same side margin as the page content (main md:px-6) so their edges line up.
                        : `w-auto md:top-2 md:mx-6 md:mt-2 md:rounded-lg md:border md:shadow ${settings.sidebarVariant === 'glass' || settings.sidebarVariant === 'wazely'
                            ? 'bg-white/55 md:border-white/70 dark:bg-slate-950/55 md:dark:border-white/10'
                            : 'bg-white/95 dark:bg-slate-950/95'}`}`}
                    >
                    {/* Sidebar + Breadcrumb */}
                    <div className={`flex min-w-0 flex-1 items-center gap-1 sm:gap-2 ${ settings.layoutDirection === "rtl" ? "order-2 flex-row-reverse" : "order-1" }`} >
                        {/* SidebarTrigger */}
                        {!homeOnly && <SidebarTrigger className={`-ml-1 ${ settings.layoutDirection === "rtl" ? "order-3" : "order-1" }`} />}

                        {homeOnly && (
                            <Link href={homeHref()} className={`me-2 flex shrink-0 items-center ${ settings.layoutDirection === "rtl" ? "order-3" : "order-1" }`} aria-label={t('Home')}>
                                {logoUrl
                                    ? <img src={logoUrl} alt={settings.titleText || 'Logo'} className="h-8 w-auto max-w-32" />
                                    : <span className="text-lg font-bold tracking-[-0.045em] text-slate-950 dark:text-white">{settings.titleText || 'Wazely ERP'}</span>}
                            </Link>
                        )}

                        {workspaceOn && <div className="order-2"><AppSwitcher /></div>}

                        {/* Separator */}
                        {!hideBreadcrumbs && <Separator orientation="vertical" className="order-2 hidden h-4 sm:block" />}

                        {/* Breadcrumb */}
                        {!hideBreadcrumbs && <Breadcrumb className={`min-w-0 flex-1 overflow-hidden ${ settings.layoutDirection === "rtl" ? "order-1" : "order-3" }`} >
                            <BreadcrumbList className={`flex-nowrap gap-1 overflow-hidden whitespace-nowrap text-xs sm:gap-2 sm:text-sm ${ settings.layoutDirection === "rtl" ? "justify-end" : "justify-start" }`} >
                            <BreadcrumbItem className="shrink-0">
                                <BreadcrumbLink asChild>
                                    <Link href={workspaceOn ? homeHref() : route("dashboard")}>{workspaceOn ? t('Home') : t('Dashboard')}</Link>
                                </BreadcrumbLink>
                            </BreadcrumbItem>
                            {breadcrumbs?.map((crumb, index) => (
                                <Fragment key={index}>
                                <BreadcrumbSeparator className={`${index < (breadcrumbs?.length || 0) - 1 ? 'hidden sm:block' : 'shrink-0'} ${settings.layoutDirection === 'rtl' ? 'rotate-180' : ''}`} />
                                <BreadcrumbItem className={index < (breadcrumbs?.length || 0) - 1 ? 'hidden shrink-0 sm:inline-flex' : 'min-w-0'}>
                                    {crumb.url ? (
                                    <BreadcrumbLink asChild className="truncate">
                                        <Link href={crumb.url}>{crumb.label}</Link>
                                    </BreadcrumbLink>
                                    ) : (
                                    <BreadcrumbPage className="truncate">{crumb.label}</BreadcrumbPage>
                                    )}
                                </BreadcrumbItem>
                                </Fragment>
                            ))}
                            </BreadcrumbList>
                        </Breadcrumb>}
                    </div>

                    {/* NavUser */}
                    <div
                        className={`flex shrink-0 items-center gap-1 sm:gap-2 md:gap-3 ${
                        settings.layoutDirection === "rtl" ? "order-1 flex-row-reverse" : "order-2"
                        }`}
                    >
                        <ActiveStatusButton triggerClassName={headerIconClass} />
                        <LanguageSwitcher header />
                        <HeaderMessenger triggerClassName={headerIconClass} />
                        <HeaderRecentPages
                            currentTitle={breadcrumbs?.[breadcrumbs.length - 1]?.label}
                            triggerClassName={headerIconClass}
                        />
                        <HeaderCalculator triggerClassName={headerIconClass} />
                        <AppearancePanel triggerClassName={headerIconClass} />
                        <Tooltip delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button variant="ghost" size="icon" onClick={toggleFullscreen} className={`hidden md:inline-flex ${headerIconClass}`}>
                                    {isFullscreen ? <Minimize className="h-4 w-4" /> : <Maximize className="h-4 w-4" />}
                                    <span className="sr-only">{isFullscreen ? t('Exit Fullscreen') : t('Fullscreen')}</span>
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>{isFullscreen ? t('Exit Fullscreen') : t('Fullscreen')}</TooltipContent>
                        </Tooltip>
                        {/* Leave Impersonation Button */}
                        {auth.impersonating && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => router.post(route('users.leave-impersonation'))}
                                className="text-orange-600 dark:text-orange-300 border-orange-600 hover:bg-transparent hover:text-orange-600 dark:hover:text-orange-300"
                            >
                                <UserX className="h-4 w-4 mr-2" />
                                {t('Leave Login As User')}
                            </Button>
                        )}
                    </div>
                    {/* Sits in the extra right padding (md:pe-11), centred on the bar. */}
                    <NavigationSpinner className="absolute end-3.5 top-1/2 hidden -translate-y-1/2 md:flex" />
                </header>
                <WhatsNewPopup />
                <InstallAppCard />

                <main className="h-full min-w-0 max-w-full overflow-x-hidden p-3 sm:p-5 md:px-6 md:pb-6 md:pt-2">
                    {(pageTitle || pageActions) && (
                        <div className="mb-5 flex flex-wrap items-center gap-3" dir={settings.layoutDirection}>
                            <h1 className="flex-1 text-xl font-semibold text-slate-950 dark:text-white">{pageTitle}</h1>
                            <div className="min-w-0 max-w-full">{pageActions}</div>
                        </div>
                    )}
                    {children}
                </main>
            </SidebarInset>
        </SidebarProvider>
        <CookieConsent settings={adminAllSetting || {}} />
        {workspaceOn && <CommandPalette />}
        <HelpdeskPopupNotifications />
        {generalAlerts.map((alert) => (
            <div key={alert.id}>{alert.component}</div>
        ))}
        
        {/* Floating AI Agent Button */}
        {auth.user?.permissions?.includes('manage-ai-agent') && !isAIAgentPage && (
            <div className="fixed bottom-8 right-8 z-50 animate-bounce" style={{ animationDuration: '2s' }}>
                <Button
                    onClick={() => router.visit(route('ai-agent.chat.page'))}
                    className="h-14 w-14 rounded-full shadow-lg hover:shadow-xl transition-shadow duration-200 bg-primary hover:bg-primary/90 p-0 [&_svg]:!size-7"
                >
                    <Bot className="text-primary-foreground" strokeWidth={2} />
                </Button>
            </div>
        )}
        </div>
        </>
    );
}

export default function AuthenticatedLayout(props: PropsWithChildren<{
    header?: ReactNode;
    breadcrumbs?: Array<{label: string, url?: string}>;
    hideBreadcrumbs?: boolean;
    pageTitle?: string;
    pageActions?: ReactNode;
    className?: string;
}>) {
    return (
        <BrandProvider>
            <SessionRevocationProvider>
                <AuthenticatedLayoutContent {...props} />
            </SessionRevocationProvider>
        </BrandProvider>
    );
}
