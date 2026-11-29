import { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowLeft, ChevronDown, Home, LayoutDashboard, Search } from 'lucide-react';
import {
    SidebarGroup, SidebarMenu, SidebarMenuButton, SidebarMenuItem, SidebarMenuSub, SidebarMenuSubButton, SidebarMenuSubItem, useSidebar,
} from '@/components/ui/sidebar';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { useWorkspace } from '@/hooks/use-workspace';
import { toneClasses, type WorkspaceModule, homeHref } from '@/utils/workspace/modules';
import { pageIcon } from '@/utils/workspace/page-icons';

export const openPalette = () => window.dispatchEvent(new Event('wazely-open-palette'));

function AppTile({ module, className = '' }: { module: WorkspaceModule; className?: string }) {
    const Icon = module.icon;
    return <span className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-lg ${toneClasses[module.tone]} ${className}`}><Icon className="h-4 w-4" /></span>;
}

/** The sidebar of the workspace navigation: the pages of the app you are in, or the list of apps. */
export function WorkspaceNav() {
    const { t } = useTranslation();
    const { state } = useSidebar();
    const { visibleModules, here } = useWorkspace();
    const { url } = usePage();
    const [open, setOpen] = useState<Record<string, boolean>>({});

    const searchButton = (
        <SidebarMenu>
            <SidebarMenuItem>
                <SidebarMenuButton tooltip={t('Search')} onClick={openPalette} className="h-10 rounded-xl px-3 text-sm text-slate-500 dark:text-slate-400">
                    <Search className="h-4 w-4" />
                    <span>{t('Search pages')}</span>
                    <kbd className="ms-auto rounded border border-slate-200 dark:border-white/10 px-1.5 text-[10px] font-semibold text-slate-400 group-data-[collapsible=icon]:hidden">Ctrl K</kbd>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    );

    // On Home the apps are already shown as cards in the middle of the page, so the sidebar does not repeat them.
    if (state !== 'collapsed' && !here && url.split('?')[0] === homeHref().replace(/^https?:\/\/[^/]+/, '').split('?')[0]) {
        return (
            <SidebarGroup className="gap-1 p-0">
                {searchButton}
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton asChild isActive tooltip={t('Home')} className="h-10 rounded-xl px-3 text-sm font-medium">
                            <Link href={homeHref()} aria-current="page"><Home className="h-4 w-4" /><span>{t('Home')}</span></Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <p className="px-3 pt-2 text-xs text-muted-foreground">{t('Choose an app on the right. Its pages will appear here.')}</p>
            </SidebarGroup>
        );
    }

    // Collapsed to icons, or not inside an app: show the apps.
    if (state === 'collapsed' || !here) {
        return (
            <SidebarGroup className="gap-1 p-0">
                {searchButton}
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton asChild tooltip={t('Home')} className="h-10 rounded-xl px-3 text-sm font-medium">
                            <Link href={homeHref()}><Home className="h-4 w-4" /><span>{t('Home')}</span></Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                    {visibleModules.map(module => (
                        <SidebarMenuItem key={module.id}>
                            <SidebarMenuButton asChild tooltip={module.name} isActive={here?.module.id === module.id} className="h-10 rounded-xl px-2 text-sm font-medium">
                                <Link href={module.href}><AppTile module={module} className="h-7 w-7" /><span className="min-w-0 truncate">{module.name}</span></Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    ))}
                </SidebarMenu>
            </SidebarGroup>
        );
    }

    const { module, leaf } = here;
    const dashboard = module.dashboard;

    return (
        <SidebarGroup className="gap-1 p-0">
            {searchButton}
            <Link href={homeHref()} className="mt-1 flex items-center gap-2 rounded-lg px-3 py-1.5 text-xs font-medium text-slate-500 dark:text-slate-400 outline-none hover:text-primary focus-visible:ring-2 focus-visible:ring-primary">
                <ArrowLeft className="h-3.5 w-3.5 rtl:rotate-180" />{t('All apps')}
            </Link>
            <div className="flex items-center gap-3 px-3 pb-2 pt-1">
                <AppTile module={module} className="h-9 w-9" />
                <span className="min-w-0 truncate text-base font-semibold text-slate-900 dark:text-white" title={module.name}>{module.name}</span>
            </div>
            <SidebarMenu>
                {dashboard && (
                    <SidebarMenuItem>
                        <SidebarMenuButton asChild isActive={leaf?.href === dashboard.href} className="h-9 rounded-xl px-3 text-sm font-medium data-[active=true]:bg-primary/10 data-[active=true]:text-primary">
                            <Link href={dashboard.href} aria-current={leaf?.href === dashboard.href ? 'page' : undefined}><LayoutDashboard className="h-4 w-4" /><span className="min-w-0 truncate">{dashboard.title}</span></Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                )}
                {module.sections.map((section, index) => {
                    const key = `${module.id}|${section.label}`;
                    const active = section.items.some(item => item.href === leaf?.href);
                    const isOpen = active || (open[key] ?? (index < 2 || module.sections.length <= 3));
                    return (
                        <Collapsible key={key} open={isOpen} onOpenChange={value => setOpen(current => ({ ...current, [key]: value }))} className="group/collapsible">
                            <SidebarMenuItem>
                                <CollapsibleTrigger asChild>
                                    <SidebarMenuButton className="mt-1 h-8 rounded-lg px-3 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-400 hover:bg-transparent hover:text-slate-600 dark:hover:text-slate-300">
                                        <section.icon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                        <span className="min-w-0 truncate">{section.label}</span>
                                        <ChevronDown className="ms-auto shrink-0 h-3.5 w-3.5 transition-transform group-data-[state=closed]/collapsible:-rotate-90" />
                                    </SidebarMenuButton>
                                </CollapsibleTrigger>
                                <CollapsibleContent>
                                    <SidebarMenuSub className="ms-5 me-0 gap-0.5 border-s border-slate-200 ps-2 pe-0 dark:border-slate-700">
                                        {section.items.map(item => {
                                            const ItemIcon = pageIcon(item.path);
                                            return (
                                                <SidebarMenuSubItem key={item.path} className="before:hidden after:hidden">
                                                    <SidebarMenuSubButton asChild isActive={leaf?.href === item.href} className="h-8 gap-2 rounded-lg px-2.5 text-[13px] text-slate-600 dark:text-slate-300 data-[active=true]:bg-primary/10 data-[active=true]:font-semibold data-[active=true]:text-primary">
                                                        <Link href={item.href} title={item.title} aria-current={leaf?.href === item.href ? 'page' : undefined}>
                                                            <ItemIcon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                                            <span className="min-w-0 truncate">{item.title}</span>
                                                        </Link>
                                                    </SidebarMenuSubButton>
                                                </SidebarMenuSubItem>
                                            );
                                        })}
                                    </SidebarMenuSub>
                                </CollapsibleContent>
                            </SidebarMenuItem>
                        </Collapsible>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
