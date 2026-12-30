"use client"

import * as React from "react"
import {
  Search,
} from "lucide-react"
import { useTranslation } from "react-i18next"

import { NavMain } from "@/components/nav-main"
import { NavUser } from "@/components/nav-user"
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarHeader,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  SidebarInput,
  useSidebar,
} from "@/components/ui/sidebar"
import {Link, usePage} from "@inertiajs/react";
import {PageProps} from "@/types";
import { allMenuItems } from "@/utils/menu";
import { useBrand } from "@/contexts/brand-context";
import { useWorkspaceMode } from "@/hooks/use-workspace";
import { homeHref } from "@/utils/workspace/modules";
import { WorkspaceNav } from "@/components/workspace/workspace-nav";



export function AppSidebar({ ...props }: React.ComponentProps<typeof Sidebar>) {
    const { auth } = usePage<PageProps>().props;
    const { settings, getCompleteSidebarProps, getLogoSrc } = useBrand();
    const [searchQuery, setSearchQuery] = React.useState("");
    const { mode } = useWorkspaceMode();
    const { t } = useTranslation();
    // allMenuItems() uses hooks, so it must run on every render (not only in classic mode) or switching menus breaks the hook order.
    const menuItems = allMenuItems();
    const workspace = mode === 'workspace';
    const scrollRef = React.useRef<HTMLDivElement>(null);
    const searchRef = React.useRef<HTMLInputElement>(null);
    const { isMobile, state, setOpen, setOpenMobile } = useSidebar();

    // Focus the menu search, opening the sidebar first when it is collapsed or
    // (on mobile) closed; the input only exists once the sidebar has opened.
    const focusSearch = React.useCallback(() => {
        const needsOpen = isMobile || state === 'collapsed';
        if (isMobile) setOpenMobile(true);
        else if (state === 'collapsed') setOpen(true);
        setTimeout(() => searchRef.current?.focus(), needsOpen ? 250 : 0);
    }, [isMobile, state, setOpen, setOpenMobile]);

    // "/" focuses the menu search from anywhere except while typing (classic menu only)
    React.useEffect(() => {
        if (workspace) return;
        const onKeyDown = (e: KeyboardEvent) => {
            // defaultPrevented: a widget such as the header calculator already used the key
            if (e.key !== '/' || e.defaultPrevented || e.ctrlKey || e.metaKey || e.altKey) return;
            const target = e.target as HTMLElement;
            if (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)) return;
            e.preventDefault();
            focusSearch();
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [focusSearch, workspace]);

    // Preserve scroll position on navigation
    React.useEffect(() => {
        const savedScroll = sessionStorage.getItem('sidebar-scroll');
        if (savedScroll && scrollRef.current) {
            scrollRef.current.scrollTop = parseInt(savedScroll);
        }
    }, []);

    const handleScroll = () => {
        if (scrollRef.current) {
            sessionStorage.setItem('sidebar-scroll', scrollRef.current.scrollTop.toString());
        }
    };

    const sidebarProps = getCompleteSidebarProps();

    return (
    <Sidebar
        variant={(settings.sidebarVariant === 'glass' || settings.sidebarVariant === 'wazely' ? 'floating' : settings.sidebarVariant) as any}
        side={settings.layoutDirection === 'rtl' ? 'right' : 'left'}
        collapsible="icon"
        // Floating and Glass: the outer strip stays transparent (no white edge beside the card); only the card is filled.
        className={`${sidebarProps.className || ''} modern-app-sidebar ${settings.sidebarVariant === 'glass' || settings.sidebarVariant === 'wazely'
            ? 'border-0 bg-transparent [&_[data-sidebar=sidebar]]:border-white/70 [&_[data-sidebar=sidebar]]:bg-white/55 [&_[data-sidebar=sidebar]]:shadow-lg [&_[data-sidebar=sidebar]]:backdrop-blur-xl dark:[&_[data-sidebar=sidebar]]:border-white/10 dark:[&_[data-sidebar=sidebar]]:bg-slate-950/55'
            : settings.sidebarVariant === 'floating'
                ? 'border-0 bg-transparent [&_[data-sidebar=sidebar]]:bg-white dark:[&_[data-sidebar=sidebar]]:bg-slate-950'
                : 'border-r border-slate-200/80 bg-white dark:border-slate-800 dark:bg-slate-950'}`}
        style={sidebarProps.style}
        {...props}
    >
      <SidebarHeader className="gap-5 px-4 pb-4 pt-5 group-data-[collapsible=icon]:px-2">
        <SidebarMenu>
          <SidebarMenuItem>
            <SidebarMenuButton size="lg" asChild className="h-12 rounded-xl hover:bg-slate-50 group-data-[collapsible=icon]:justify-center dark:hover:bg-slate-900">
              <Link href={workspace ? homeHref() : route('dashboard')} className="flex items-center justify-start px-1">
                {/* Logo for expanded sidebar */}
                <div className="group-data-[collapsible=icon]:hidden flex items-center">
                  {(() => {
                    const { getPreviewUrl } = useBrand();
                    const displayUrl = getLogoSrc() ? getPreviewUrl(getLogoSrc()) : '';

                    return displayUrl ? (
                      <img
                        src={displayUrl}
                        alt="Logo"
                        className="w-auto max-w-32 transition-all duration-200"
                      />
                    ) : (
                      <div className="flex items-center text-xl font-bold tracking-[-0.045em] text-slate-950 dark:text-white">
                        {settings.titleText || 'Wazely ERP'}
                      </div>
                    );
                  })()}
                </div>

                {/* Icon for collapsed sidebar */}
                <div className="h-8 w-8 hidden group-data-[collapsible=icon]:block">
                  {(() => {
                    const { getPreviewUrl } = useBrand();
                    const displayFavicon = settings.favicon ? getPreviewUrl(settings.favicon) : '';

                    return displayFavicon ? (
                      <img
                        src={displayFavicon}
                        alt="Icon"
                        className="h-8 w-8 transition-all duration-200"
                      />
                    ) : (
                      <div className="h-8 w-8 bg-primary text-white rounded flex items-center justify-center font-bold shadow-sm">
                        W
                      </div>
                    );
                  })()}
                </div>
              </Link>
            </SidebarMenuButton>
          </SidebarMenuItem>
        </SidebarMenu>
        {!workspace && <div className="px-2 group-data-[collapsible=icon]:px-2">
          <div className="relative">
            <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400 group-data-[collapsible=icon]:hidden" />
            <SidebarInput
              ref={searchRef}
              placeholder={t("Search menu...")}
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === 'Escape') {
                  setSearchQuery('');
                  e.currentTarget.blur();
                }
              }}
              className="h-10 rounded-xl border-slate-200 bg-slate-50/80 pl-9 text-sm shadow-none placeholder:text-slate-400 focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/10 group-data-[collapsible=icon]:hidden dark:border-slate-800 dark:bg-slate-900/70"
            />
          </div>
        </div>}
      </SidebarHeader>
      <SidebarContent ref={scrollRef} onScroll={handleScroll} className="px-2 pb-4">
        {workspace ? <WorkspaceNav /> : <NavMain items={menuItems} searchQuery={searchQuery} />}
      </SidebarContent>
      <SidebarFooter className="border-t border-slate-200/80 px-3 py-3 group-data-[collapsible=icon]:px-2 dark:border-slate-800">
        <NavUser user={auth.user} />
      </SidebarFooter>
    </Sidebar>
  )
}
