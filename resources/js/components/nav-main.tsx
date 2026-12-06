import { Link, usePage } from '@inertiajs/react';
import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuItem, SidebarMenuButton, SidebarMenuSub, SidebarMenuSubItem, SidebarMenuSubButton } from '@/components/ui/sidebar';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { ChevronDown } from 'lucide-react';
import { NavItem } from '@/types';
import { useBrand } from '@/contexts/brand-context';
import { cn } from '@/lib/utils';
import { cva } from 'class-variance-authority';
import { useEffect, useState } from 'react';

/*
 * Menu look.
 * tone "tinted" = colored / gradient sidebar style: white ink on the brand colour.
 * ui/sidebar.tsx paints every active button bg-primary, so the data-[active=true] classes replace it.
 */

const menuButton = cva(
    [
        'group/navbtn h-10 gap-2.5 rounded-xl px-2 py-1.5 font-medium',
        'transition-[background-color,color,box-shadow]',
        'data-[active=true]:font-semibold data-[active=true]:shadow-none',
    ],
    {
        variants: {
            tone: {
                plain: 'text-sidebar-foreground/85 hover:bg-primary/10 hover:text-primary data-[state=open]:hover:bg-primary/10 data-[state=open]:hover:text-primary',
                tinted: 'text-white/90 hover:bg-white/10 hover:text-white data-[state=open]:hover:bg-white/10 data-[state=open]:hover:text-white',
            },
            // page: links to a page / section: opens a group of pages
            kind: { page: '', section: '' },
            active: { true: '', false: '' },
        },
        compoundVariants: [
            // Standalone current page: use the same clear active highlight as a section.
            {
                kind: 'page', tone: 'plain',
                class: 'data-[active=true]:bg-primary/10 data-[active=true]:text-primary data-[active=true]:hover:bg-primary/10 data-[active=true]:hover:text-primary',
            },
            {
                kind: 'page', tone: 'tinted',
                class: 'data-[active=true]:bg-white/15 data-[active=true]:font-bold data-[active=true]:text-white data-[active=true]:hover:bg-white/15 data-[active=true]:hover:text-white',
            },
            // Section that holds the current page: light tint behind the label
            {
                kind: 'section', tone: 'plain', active: true,
                class: 'data-[active=true]:bg-primary/10 data-[active=true]:text-primary data-[active=true]:hover:bg-primary/10 data-[active=true]:hover:text-primary data-[state=open]:hover:bg-primary/10',
            },
            {
                kind: 'section', tone: 'tinted', active: true,
                class: 'data-[active=true]:bg-white/15 data-[active=true]:text-white data-[active=true]:hover:bg-white/15 data-[active=true]:hover:text-white data-[state=open]:hover:bg-white/15',
            },
        ],
    }
);

const iconChip = cva(
    [
        'inline-flex size-7 shrink-0 items-center justify-center rounded-lg [&>svg]:size-4',
        'transition-[background-color,color,transform] group-hover/navbtn:scale-[1.06]',
        // Icon-only (collapsed) sidebar: the button itself is the chip
        'group-data-[collapsible=icon]:size-auto group-data-[collapsible=icon]:!scale-100 group-data-[collapsible=icon]:!bg-transparent group-data-[collapsible=icon]:!text-inherit group-data-[collapsible=icon]:!shadow-none',
    ],
    {
        variants: {
            tone: { plain: '', tinted: '' },
            active: { true: '', false: '' },
        },
        compoundVariants: [
            { tone: 'plain', active: false, class: 'text-sidebar-foreground/70 group-hover/navbtn:text-primary' },
            { tone: 'plain', active: true, class: 'text-primary' },
            { tone: 'tinted', active: false, class: 'bg-white/15 text-white group-hover/navbtn:bg-white/25' },
            { tone: 'tinted', active: true, class: 'bg-white text-primary shadow-[0_4px_10px_-4px_rgba(0,0,0,0.3)]' },
        ],
    }
);

// An open section and its sub menu read as one card
const groupCard = cva('rounded-[0.875rem] transition-[background-color,box-shadow] data-[state=open]:pb-1.5', {
    variants: {
        tone: {
            plain: 'data-[state=open]:bg-sidebar-accent/60 data-[state=open]:shadow-[inset_0_0_0_1px_hsl(var(--sidebar-border)/0.7)]',
            tinted: 'data-[state=open]:bg-white/10 data-[state=open]:shadow-[inset_0_0_0_1px_rgba(255,255,255,0.14)]',
        },
    },
});

const subMenu = cva('sidebar-submenu-tree mx-0 me-2 gap-0.5', {
    variants: {
        tone: { plain: '', tinted: 'border-white/25' },
        nested: { true: 'sidebar-submenu-nested ms-3.5', false: 'ms-[1.375rem]' },
    },
    defaultVariants: { nested: false },
});

// Each sub entry hangs off the tree line with a dot; the current one is filled
const subItemDot = cva(
    [
        "relative before:absolute before:z-[1] before:content-['']",
        'before:start-[-14px] before:top-4 before:size-[7px] before:-translate-y-1/2 before:rounded-full',
        'before:transition-[background-color,box-shadow]',
    ],
    {
        variants: {
            tone: { plain: '', tinted: '' },
            active: { true: '', false: '' },
        },
        compoundVariants: [
            { tone: 'plain', active: false, class: 'before:bg-sidebar before:shadow-[0_0_0_1.5px_hsl(var(--sidebar-border))] hover:before:shadow-[0_0_0_1.5px_hsl(var(--primary)/0.6)]' },
            { tone: 'plain', active: true, class: 'before:bg-primary before:shadow-[0_0_0_1.5px_hsl(var(--primary))]' },
            { tone: 'tinted', active: false, class: 'before:bg-primary before:shadow-[0_0_0_1.5px_rgba(255,255,255,0.45)] hover:before:shadow-[0_0_0_1.5px_#fff]' },
            { tone: 'tinted', active: true, class: 'before:bg-white before:shadow-[0_0_0_3px_rgba(255,255,255,0.3)]' },
        ],
    }
);

const subButton = cva(
    [
        'h-8 rounded-lg transition-colors [&>svg]:text-inherit',
        'data-[active=true]:bg-transparent data-[active=true]:font-semibold data-[active=true]:hover:bg-transparent',
    ],
    {
        variants: {
            tone: {
                plain: 'text-sidebar-foreground/75 hover:bg-primary/10 hover:text-primary data-[active=true]:text-primary data-[active=true]:hover:text-primary',
                tinted: 'text-white/80 hover:bg-white/15 hover:text-white data-[active=true]:text-white data-[active=true]:hover:text-white',
            },
            // Current page (not a section that holds it)
            current: { true: '', false: '' },
        },
        compoundVariants: [
            { tone: 'tinted', current: true, class: 'data-[active=true]:font-bold' },
        ],
        defaultVariants: { current: false },
    }
);

export function NavMain({ items = [], searchQuery = "" }: { items: NavItem[], searchQuery?: string }) {
    const page = usePage();
    const { settings } = useBrand();
    const tone = settings.sidebarStyle === 'plain' ? 'plain' : 'tinted';

    // Filter items based on search query
    const filterItems = (items: NavItem[], query: string): NavItem[] => {
        if (!query) return items;

        return items.reduce((acc, item) => {
            const matchesTitle = item.title.toLowerCase().includes(query.toLowerCase());
            const filteredChildren = item.children ? filterItems(item.children, query) : [];

            if (matchesTitle || filteredChildren.length > 0) {
                acc.push({
                    ...item,
                    children: filteredChildren.length > 0 ? filteredChildren : item.children
                });
            }
            return acc;
        }, [] as NavItem[]);
    };

    const filteredItems = filterItems(items, searchQuery);

    // Top-level icons sit inside a chip
    const renderIcon = (Icon: NavItem['icon'] | undefined, active: boolean) => Icon && (
        <span className={iconChip({ tone, active })}><Icon /></span>
    );

    // Helper function to check if URL matches (exact or starts with for detail pages)
    const isUrlActive = (itemPath: string): boolean => {
        const currentPath = page.url.split('?')[0];
        return currentPath === itemPath || currentPath.startsWith(itemPath + '/');
    };

    // Helper function to check if any child is active (recursive for nested children)
    const isChildActive = (children: NavItem[]): boolean => {
        return children.some(child => {
            if (child.href) {
                const childPath = new URL(child.href, window.location.origin).pathname;
                return isUrlActive(childPath);
            }
            if (child.children) {
                return isChildActive(child.children);
            }
            return false;
        });
    };

    // Keep the main navigation accordion in sync with the current route. Only
    // one top-level card should be expanded; the section containing the active
    // System Setup page always wins after an Inertia navigation.
    const activeSectionKey = filteredItems.find((item) => {
        const itemPath = item.href ? new URL(item.href, window.location.origin).pathname : '';
        return (itemPath && isUrlActive(itemPath)) || (item.children && isChildActive(item.children));
    })?.title ?? null;
    const [openSection, setOpenSection] = useState<string | null>(activeSectionKey);

    useEffect(() => {
        if (activeSectionKey) {
            setOpenSection(activeSectionKey);
        }
    }, [activeSectionKey, page.url]);

    return (
        <SidebarGroup>
            <SidebarMenu>
                {filteredItems.map((item) => {
                  const itemPath = item.href ? new URL(item.href, window.location.origin).pathname : '';
                  const isActive = !!(itemPath && isUrlActive(itemPath));

                  // Check if any child is active for parent menus
                  const hasActiveChild = item.children ? isChildActive(item.children) : false;
                  const shouldBeActive = isActive || hasActiveChild;
                    if (item.children && item.children.length > 0) {
                        return (
                            <SidebarMenuItem key={item.title}>
                                {/* Expanded sidebar - use collapsible */}
                                <Collapsible
                                    asChild
                                    open={openSection === item.title}
                                    onOpenChange={(isOpen) => setOpenSection(isOpen ? item.title : null)}
                                    className={cn(groupCard({ tone }), "group/collapsible group-data-[collapsible=icon]:hidden")}
                                >
                                    <div>
                                        <CollapsibleTrigger asChild>
                                            <SidebarMenuButton tooltip={item.title} isActive={shouldBeActive} data-parent="true" className={menuButton({ tone, kind: 'section', active: shouldBeActive })}>
                                                {renderIcon(item.icon, shouldBeActive)}
                                                <span className="truncate">{item.title}</span>
                                                <ChevronDown className="ms-auto h-4 w-4 transition-transform group-data-[state=open]/collapsible:rotate-180" />
                                            </SidebarMenuButton>
                                        </CollapsibleTrigger>
                                        <CollapsibleContent>
                                            <SidebarMenuSub className={subMenu({ tone })}>
                                                {item.children.map((subItem) => {
                                                    const subItemActive = !!(subItem.href && isUrlActive(new URL(subItem.href, window.location.origin).pathname));
                                                    const hasActiveSubChild = subItem.children ? isChildActive(subItem.children) : false;
                                                    const subItemShouldBeActive = subItemActive || hasActiveSubChild;

                                                    if (subItem.children && subItem.children.length > 0) {
                                                        return (
                                                            <SidebarMenuSubItem key={subItem.title} className={subItemDot({ tone, active: subItemShouldBeActive })}>
                                                                <Collapsible asChild defaultOpen={subItemShouldBeActive} className="group/subcollapsible">
                                                                    <div>
                                                                        <CollapsibleTrigger asChild>
                                                                            <SidebarMenuSubButton isActive={subItemShouldBeActive} data-parent="true" className={subButton({ tone })}>
                                                                                {subItem.icon && <subItem.icon className="h-4 w-4" />}
                                                                                <span>{subItem.title}</span>
                                                                                <ChevronDown className="ms-auto h-3 w-3 transition-transform group-data-[state=open]/subcollapsible:rotate-180" />
                                                                            </SidebarMenuSubButton>
                                                                        </CollapsibleTrigger>
                                                                        <CollapsibleContent>
                                                                            <SidebarMenuSub className={subMenu({ tone, nested: true })}>
                                                                                {subItem.children.map((subSubItem) => {
                                                                                    const subSubItemActive = !!(subSubItem.href && isUrlActive(new URL(subSubItem.href, window.location.origin).pathname));
                                                                                    return (
                                                                                    <SidebarMenuSubItem key={subSubItem.title} className={subItemDot({ tone, active: subSubItemActive })}>
                                                                                        <SidebarMenuSubButton
                                                                                            asChild
                                                                                            isActive={subSubItemActive}
                                                                                            className={cn(subButton({ tone, current: subSubItemActive }), "text-sm")}
                                                                                        >
                                                                                            <Link href={subSubItem.href!}>
                                                                                                {subSubItem.icon && <subSubItem.icon className="h-3 w-3" />}
                                                                                                <span>{subSubItem.title}</span>
                                                                                            </Link>
                                                                                        </SidebarMenuSubButton>
                                                                                    </SidebarMenuSubItem>
                                                                                    );
                                                                                })}
                                                                            </SidebarMenuSub>
                                                                        </CollapsibleContent>
                                                                    </div>
                                                                </Collapsible>
                                                            </SidebarMenuSubItem>
                                                        );
                                                    }

                                                    return (
                                                        <SidebarMenuSubItem key={subItem.title} className={subItemDot({ tone, active: subItemActive })}>
                                                            <SidebarMenuSubButton
                                                                asChild
                                                                isActive={subItemActive}
                                                                className={subButton({ tone, current: subItemActive })}
                                                            >
                                                                <Link href={subItem.href!}>
                                                                    {subItem.icon && <subItem.icon className="h-4 w-4" />}
                                                                    <span>{subItem.title}</span>
                                                                </Link>
                                                            </SidebarMenuSubButton>
                                                        </SidebarMenuSubItem>
                                                    );
                                                })}
                                            </SidebarMenuSub>
                                        </CollapsibleContent>
                                    </div>
                                </Collapsible>

                                {/* Collapsed sidebar - use dropdown */}
                                <div className="hidden group-data-[collapsible=icon]:block" onMouseEnter={(e) => e.stopPropagation()} onMouseLeave={(e) => e.stopPropagation()}>
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <SidebarMenuButton
                                                tooltip={item.title}
                                                isActive={shouldBeActive}
                                                className={menuButton({ tone, kind: 'section', active: shouldBeActive })}
                                            >
                                                {renderIcon(item.icon, shouldBeActive)}
                                                <span>{item.title}</span>
                                            </SidebarMenuButton>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent side="right" align="start" className="w-48">
                                            {item.children.map((subItem) => {
                                                if (subItem.children && subItem.children.length > 0) {
                                                    return (
                                                        <DropdownMenu key={subItem.title}>
                                                            <DropdownMenuTrigger asChild>
                                                                <DropdownMenuItem className="flex items-center gap-2 cursor-pointer focus:bg-primary/10 focus:text-primary">
                                                                    {subItem.icon && <subItem.icon className="h-4 w-4" />}
                                                                    <span>{subItem.title}</span>
                                                                    <ChevronDown className="ms-auto h-3 w-3" />
                                                                </DropdownMenuItem>
                                                            </DropdownMenuTrigger>
                                                            <DropdownMenuContent side="right" align="start" className="w-44">
                                                                {subItem.children.map((subSubItem) => (
                                                                    <DropdownMenuItem key={subSubItem.title} asChild className="focus:bg-primary/10 focus:text-primary">
                                                                        <Link href={subSubItem.href!} className="flex items-center gap-2">
                                                                            {subSubItem.icon && <subSubItem.icon className="h-3 w-3" />}
                                                                            <span className="text-sm">{subSubItem.title}</span>
                                                                        </Link>
                                                                    </DropdownMenuItem>
                                                                ))}
                                                            </DropdownMenuContent>
                                                        </DropdownMenu>
                                                    );
                                                }

                                                return (
                                                    <DropdownMenuItem key={subItem.title} asChild className="focus:bg-primary/10 focus:text-primary">
                                                        <Link href={subItem.href!} className="flex items-center gap-2">
                                                            {subItem.icon && <subItem.icon className="h-4 w-4" />}
                                                            <span>{subItem.title}</span>
                                                        </Link>
                                                    </DropdownMenuItem>
                                                );
                                            })}
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            </SidebarMenuItem>
                        );
                    }

                    return (
                        <SidebarMenuItem key={item.title}>
                            <SidebarMenuButton
                                asChild
                                isActive={shouldBeActive}
                                tooltip={item.title}
                                className={menuButton({ tone, kind: 'page', active: shouldBeActive })}
                            >
                                <Link href={item.href!}>
                                    {renderIcon(item.icon, shouldBeActive)}
                                    <span>{item.title}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
