"use client"

import * as React from "react"
import {
  Command,
  Frame, Home,
  LifeBuoy,
  Send,
  SquareTerminal,
  Search,
} from "lucide-react"

import { NavMain } from "@/components/nav-main"
import { NavSecondary } from "@/components/nav-secondary"
import { NavUser } from "@/components/nav-user"
import {
  Sidebar,
  SidebarContent,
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
import { useTranslation } from 'react-i18next';
import { useBrand } from "@/contexts/brand-context";
import { cn } from "@/lib/utils";



export function AppSidebar({ ...props }: React.ComponentProps<typeof Sidebar>) {
    const { auth } = usePage<PageProps>().props;
    const { t } = useTranslation();
    const { settings, getCompleteSidebarProps, getLogoSrc } = useBrand();
    const [searchQuery, setSearchQuery] = React.useState("");
    const scrollRef = React.useRef<HTMLDivElement>(null);
    const searchRef = React.useRef<HTMLInputElement>(null);
    const { isMobile, state, setOpen, setOpenMobile } = useSidebar();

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

    // Focus the menu search, opening the sidebar first when it is collapsed or
    // (on mobile) closed; the input only exists once the sidebar has opened.
    const focusSearch = React.useCallback(() => {
        const needsOpen = isMobile || state === 'collapsed';
        if (isMobile) setOpenMobile(true);
        else if (state === 'collapsed') setOpen(true);
        setTimeout(() => searchRef.current?.focus(), needsOpen ? 250 : 0);
    }, [isMobile, state, setOpen, setOpenMobile]);

    // "/" focuses the menu search from anywhere except while typing
    React.useEffect(() => {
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
    }, [focusSearch]);

    const sidebarProps = getCompleteSidebarProps();
    // Colored / gradient styles sit on the brand colour (inline style), so they use white ink
    const tinted = settings.sidebarStyle !== 'plain';

    return (
    <Sidebar
        variant={settings.sidebarVariant as any}
        side={settings.layoutDirection === 'rtl' ? 'right' : 'left'}
        collapsible="icon"
        className={sidebarProps.className}
        {...props}
    >
      {/* Shell carries the brand background so it also applies in the mobile sheet */}
      <div
        className={cn(
          "relative flex h-full min-h-0 w-full flex-col overflow-hidden",
          tinted ? "text-white" : "bg-sidebar text-sidebar-foreground",
          "group-data-[variant=inset]:rounded-2xl group-data-[variant=inset]:border group-data-[variant=inset]:border-sidebar-border group-data-[variant=inset]:shadow-[0_1px_2px_rgba(0,0,0,0.04),0_8px_24px_-12px_rgba(0,0,0,0.12)]",
          "group-data-[variant=floating]:rounded-[calc(0.5rem-1px)]"
        )}
        data-style={settings.sidebarStyle}
        style={sidebarProps.style}
      >
      <SidebarHeader className="gap-3 pb-1">
        <SidebarMenu>
          <SidebarMenuItem>
            <SidebarMenuButton size="lg" asChild className="hover:bg-transparent">
              <Link href={route('dashboard')} className="flex items-center justify-center">
                {/* Logo for expanded sidebar */}
                <div className="group-data-[collapsible=icon]:hidden flex min-w-0 w-full items-center justify-center">
                  {(() => {
                    const { getPreviewUrl } = useBrand();
                    const displayUrl = getLogoSrc() ? getPreviewUrl(getLogoSrc()) : '';

                    return displayUrl ? (
                      <img
                        src={displayUrl}
                        alt="Logo"
                        className="h-8 w-60 max-w-full object-contain transition-all duration-200"
                      />
                    ) : (
                      <div className={cn("font-semibold flex items-center text-lg tracking-tight", tinted ? "text-white" : "text-foreground")}>
                        {settings.titleText || 'WorkDo'}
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
                        className="h-8 w-8 object-contain transition-all duration-200"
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
        <div className="relative px-1 group-data-[collapsible=icon]:hidden">
          <Search className={cn("absolute start-3.5 top-1/2 h-4 w-4 -translate-y-1/2", tinted ? "text-white/75" : "text-muted-foreground")} />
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
            className={cn(
              "h-9 rounded-xl ps-9 pe-9 transition-[border-color,box-shadow,background-color] focus-visible:ring-[3px]",
              tinted
                ? "border-white/20 bg-white/15 text-white placeholder:text-white/70 focus-visible:border-white/60 focus-visible:bg-white/20 focus-visible:ring-white/15"
                : "border-sidebar-border bg-background/75 focus-visible:border-primary focus-visible:bg-background focus-visible:ring-primary/15"
            )}
          />
          <kbd className={cn(
            "pointer-events-none absolute end-3 top-1/2 inline-flex h-5 min-w-5 -translate-y-1/2 items-center justify-center rounded-md border px-1 font-[inherit] text-[11px] leading-none",
            tinted ? "border-white/25 bg-white/10 text-white/85" : "border-sidebar-border bg-sidebar-accent text-muted-foreground"
          )}>/</kbd>
        </div>
        <div className={cn("mx-2 h-px", tinted ? "bg-white/25" : "bg-sidebar-border")} />
      </SidebarHeader>
      {/* Thin scrollbar that only shows while hovering the menu */}
      <SidebarContent
        ref={scrollRef}
        onScroll={handleScroll}
        className={cn(
          "pb-3 [scrollbar-color:transparent_transparent] [scrollbar-width:thin]",
          tinted ? "hover:[scrollbar-color:rgba(255,255,255,0.3)_transparent]" : "hover:[scrollbar-color:hsl(var(--sidebar-foreground)/0.2)_transparent]"
        )}
      >
        <NavMain items={allMenuItems()} searchQuery={searchQuery} />
      </SidebarContent>
      </div>
    </Sidebar>
  )
}
