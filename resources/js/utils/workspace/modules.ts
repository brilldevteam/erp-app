import {
    BarChart3, Boxes, Calculator, CalendarDays, FolderKanban, LifeBuoy, Receipt, ShoppingCart, SlidersHorizontal, Store, Target, UsersRound, Wrench, Landmark,
    type LucideIcon,
} from 'lucide-react';
import type { NavItem } from '@/types';
import data from './module-rules.json';
import { pageIcon, sectionIcon } from './page-icons';

/*
 * The workspace navigation: every menu page belongs to one app (module). The grouping lives in module-rules.json;
 * this file turns the user's permission-filtered menu into apps with sections. No page or URL moves.
 */

export type Tone = 'blue' | 'amber' | 'emerald' | 'violet' | 'teal' | 'rose' | 'slate';

interface ModuleDef {
    id: string;
    name: string;
    blurb: string;
    icon: string;
    tone: Tone;
    groups: string[];
    hidden?: boolean;
}

type Rule = [prefix: string, moduleId: string, group: string];

const icons: Record<string, LucideIcon> = {
    Receipt, ShoppingCart, Boxes, Store, Landmark, Calculator, BarChart3, UsersRound, Target, FolderKanban, CalendarDays, LifeBuoy, SlidersHorizontal, Wrench,
};

/** Icon tile colours per tone (literal classes so Tailwind keeps them). */
export const toneClasses: Record<Tone, string> = {
    blue: 'bg-blue-50 text-blue-600 dark:bg-blue-950/50 dark:text-blue-300',
    amber: 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300',
    emerald: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/50 dark:text-emerald-300',
    violet: 'bg-violet-50 text-violet-600 dark:bg-violet-950/50 dark:text-violet-300',
    teal: 'bg-teal-50 text-teal-700 dark:bg-teal-950/50 dark:text-teal-300',
    rose: 'bg-rose-50 text-rose-600 dark:bg-rose-950/50 dark:text-rose-300',
    slate: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
};

const MODULES = data.modules as ModuleDef[];
const DASHBOARDS = new Set<string>(data.dashboards);
/** Dashboards of apps that have no menu entry of their own (Sales, Purchases, Inventory): added to the app when the user may open them. */
const DASHBOARD_PAGES = data.dashboardPages as Record<string, { route: string; path: string; permissions: string[] }>;
// Longest prefix first, so '/account/customers' wins over '/account'.
const RULES = [...(data.rules as Rule[])].sort((a, b) => b[0].length - a[0].length);

export interface WorkspaceLeaf {
    title: string;
    href: string;
    path: string;
    moduleId: string;
    group: string | null;
    isDashboard: boolean;
}

export interface WorkspaceSection {
    /** Untranslated section name, e.g. "Setup". */
    key: string;
    label: string;
    icon: LucideIcon;
    items: WorkspaceLeaf[];
}

export interface WorkspaceModule {
    id: string;
    name: string;
    blurb: string;
    icon: LucideIcon;
    tone: Tone;
    hidden: boolean;
    dashboard: WorkspaceLeaf | null;
    sections: WorkspaceSection[];
    /** Every page of the app, dashboard first. */
    pages: WorkspaceLeaf[];
    /** Where the app opens: its dashboard, otherwise its first page. */
    href: string;
}

/**
 * Home of the workspace. Opening it yourself always shows Home; only the sign-in landing (`landing=1`) sends a person
 * who can only use one app straight into that app.
 */
export const homeHref = () => route('workspace.home');

/** The path of a menu link on this site, or null for an external link. */
export function pathOf(href?: string): string | null {
    if (!href) return null;
    try {
        const url = new URL(href, window.location.origin);
        if (url.origin !== window.location.origin) return null;
        return url.pathname.replace(/\/+$/, '') || '/';
    } catch {
        return null;
    }
}

const matches = (path: string, prefix: string) => path === prefix || path.startsWith(prefix + '/');

/** Which app (and group) a page belongs to, from its URL. */
export function ruleFor(path: string): { moduleId: string; group: string | null; isDashboard: boolean } | null {
    const rule = RULES.find(([prefix]) => matches(path, prefix));
    if (!rule) return null;

    return { moduleId: rule[1], group: DASHBOARDS.has(path) ? null : rule[2], isDashboard: DASHBOARDS.has(path) };
}

function flatten(items: NavItem[], out: NavItem[] = []): NavItem[] {
    items.forEach(item => {
        if (item.href) out.push(item);
        if (item.children?.length) flatten(item.children, out);
    });
    return out;
}

/** Turns the user's permission-filtered menu into apps. Pages the rules do not know about go to Admin, under More. */
export interface IndustryView {
    key: string;
    /** App ids this industry shows; null = every app. */
    apps: string[] | null;
    /** URL prefixes removed from the menu. */
    hiddenPages: string[];
    /** Words shown instead of the default ones (English key). */
    labels: Record<string, string>;
}

export function buildWorkspace(menu: NavItem[], t: (key: string) => string, permissions: string[] = [], industry: IndustryView | null = null): WorkspaceModule[] {
    const relabel = (text: string) => industry?.labels?.[text] ?? text;
    const hiddenPages = industry?.hiddenPages ?? [];
    const seen = new Set<string>();
    const byModule = new Map<string, WorkspaceLeaf[]>();

    flatten(menu).forEach(item => {
        const path = pathOf(item.href);
        if (!path || path === '/dashboard' || seen.has(path)) return;
        if (hiddenPages.some(prefix => matches(path, prefix))) return;
        seen.add(path);

        const rule = ruleFor(path);
        const leaf: WorkspaceLeaf = {
            title: rule?.isDashboard ? t('Dashboard') : relabel(item.title),
            href: item.href as string,
            path,
            moduleId: rule?.moduleId ?? 'admin',
            group: rule ? rule.group : 'More',
            isDashboard: Boolean(rule?.isDashboard),
        };
        if (!rule && import.meta.env?.DEV) {
            console.warn('[workspace] No app rule for', path, '- shown under Admin > More. Add it to module-rules.json.');
        }
        byModule.set(leaf.moduleId, [...(byModule.get(leaf.moduleId) ?? []), leaf]);
    });

    // The classic menu has no Dashboard entry for these apps, so it is added here (workspace mode only).
    Object.entries(DASHBOARD_PAGES).forEach(([moduleId, page]) => {
        const leaves = byModule.get(moduleId);
        if (!leaves || leaves.some(l => l.isDashboard) || !page.permissions.some(p => permissions.includes(p))) return;
        leaves.unshift({ title: t('Dashboard'), href: route(page.route), path: page.path, moduleId, group: null, isDashboard: true });
    });

    const shown = industry?.apps ? new Set(industry.apps) : null;

    return MODULES.filter(def => byModule.has(def.id) && (!shown || shown.has(def.id))).map(def => {
        const leaves = byModule.get(def.id) as WorkspaceLeaf[];
        const dashboard = leaves.find(l => l.isDashboard) ?? null;
        const labels = [...def.groups, ...leaves.map(l => l.group).filter((g): g is string => Boolean(g))];
        const sections = Array.from(new Set(labels))
            .map(label => ({ key: label, label: t(label), icon: sectionIcon(label), items:leaves.filter(l => !l.isDashboard && l.group === label) }))
            .filter(section => section.items.length > 0);
        const pages = [...(dashboard ? [dashboard] : []), ...sections.flatMap(s => s.items)];

        return {
            id: def.id,
            name: t(def.name),
            blurb: t(def.blurb),
            icon: icons[def.icon] ?? Boxes,
            tone: def.tone,
            hidden: Boolean(def.hidden),
            dashboard,
            sections,
            pages,
            // Open the app on a page with the sidebar: a full-screen "create" page (e.g. the POS till) is skipped when another page exists.
            href: (dashboard ?? pages.find(page => !page.path.endsWith('/create')) ?? pages[0]).href,
        };
    });
}

/** The app and page the current URL belongs to. Pages that are not in the menu still resolve through the rules. */
export function currentLocation(modules: WorkspaceModule[], pathname: string): { module: WorkspaceModule; leaf: WorkspaceLeaf | null } | null {
    const path = pathname.replace(/\/+$/, '') || '/';
    let best: { module: WorkspaceModule; leaf: WorkspaceLeaf } | null = null;

    modules.forEach(module => module.pages.forEach(leaf => {
        if (matches(path, leaf.path) && (!best || leaf.path.length > best.leaf.path.length)) best = { module, leaf };
    }));
    if (best) return best;

    const rule = ruleFor(path);
    const module = rule ? modules.find(m => m.id === rule.moduleId) : undefined;

    return module ? { module, leaf: null } : null;
}

/**
 * The classic sidebar follows the industry too: pages of apps the industry does not use, and hidden pages, are removed,
 * a section left with no pages disappears, and the industry's words replace the default ones. Pages no rule knows about stay.
 */
export function applyIndustryToMenu(items: NavItem[], industry: IndustryView | null | undefined): NavItem[] {
    if (!industry) return items;
    const shown = industry.apps ? new Set(industry.apps) : null;
    const hidden = industry.hiddenPages ?? [];
    if (!shown && hidden.length === 0 && Object.keys(industry.labels ?? {}).length === 0) return items;
    const relabel = (text: string) => industry.labels?.[text] ?? text;

    const walk = (list: NavItem[]): NavItem[] =>
        list.flatMap(item => {
            const path = pathOf(item.href);
            if (path) {
                if (hidden.some(prefix => matches(path, prefix))) return [];
                const rule = shown ? ruleFor(path) : null;
                if (shown && rule && !shown.has(rule.moduleId)) return [];
            }
            if (item.children?.length) {
                const children = walk(item.children);
                if (children.length === 0 && !path) return [];
                return [{ ...item, title: relabel(item.title), children }];
            }
            return [{ ...item, title: relabel(item.title) }];
        });

    return walk(items);
}
