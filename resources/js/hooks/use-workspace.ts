import { useEffect, useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { allMenuItems } from '@/utils/menu';
import { buildWorkspace, currentLocation, type IndustryView, type WorkspaceLeaf, type WorkspaceModule } from '@/utils/workspace/modules';

/*
 * The workspace navigation. Each person can choose it for themselves (stored in this browser); a person who has not
 * chosen gets the company default (set by a company admin, shared from the server). `?nav=workspace` or `?nav=classic`
 * in the address switches it. The classic menu is always available.
 */

export type NavMode = 'classic' | 'workspace';

const MODE_KEY = 'wazely-nav-mode';
const RECENT_KEY = 'wazely-recent-pages';
const CHANGED = 'wazely-nav-changed';
export const COOKIE_KEY = 'wazely_nav';

/** The person's own choice, or null when they have not made one. */
function readChoice(): NavMode | null {
    try {
        const value = window.localStorage.getItem(MODE_KEY);
        return value === 'workspace' || value === 'classic' ? value : null;
    } catch {
        return null;
    }
}

/** The choice is also kept in a small plain cookie so the server can send a person who chose classic straight to the classic dashboard at sign-in (no Home page in between). It holds one word and nothing else. */
function storeCookie(mode: NavMode) {
    try {
        document.cookie = `${COOKIE_KEY}=${mode}; path=/; max-age=31536000; SameSite=Lax`;
    } catch {
        // cookies can be blocked; sign-in then falls back to the hop from Home
    }
}

function store(mode: NavMode) {
    storeCookie(mode);
    try {
        window.localStorage.setItem(MODE_KEY, mode);
    } catch {
        // storage can be blocked; the choice then lasts until the page is reloaded
    }
}

function writeMode(mode: NavMode) {
    store(mode);
    window.dispatchEvent(new Event(CHANGED));
}

export function useWorkspaceMode() {
    const { auth, workspaceNav } = usePage<{ auth: { user?: { roles?: string[] } }; workspaceNav?: { default?: NavMode; canManage?: boolean } }>().props;
    // Platform admins have their own menu, so the workspace is for company users only.
    const eligible = !auth?.user?.roles?.includes('superadmin');
    const companyDefault: NavMode = workspaceNav?.default === 'workspace' ? 'workspace' : 'classic';
    const [choice, setChoice] = useState<NavMode | null>(() => {
        if (typeof window === 'undefined') return null;
        const wanted = new URLSearchParams(window.location.search).get('nav');
        if (wanted === 'workspace' || wanted === 'classic') store(wanted); // no event here: other components are rendering
        return readChoice();
    });

    // Choices made before the cookie existed are copied to it once, so the next sign-in needs no hop.
    useEffect(() => {
        const saved = readChoice();
        if (saved) storeCookie(saved);
    }, []);

    useEffect(() => {
        const sync = () => setChoice(readChoice());
        window.addEventListener(CHANGED, sync);
        window.addEventListener('storage', sync);
        return () => {
            window.removeEventListener(CHANGED, sync);
            window.removeEventListener('storage', sync);
        };
    }, []);

    const mode: NavMode = choice ?? companyDefault;
    return { mode: eligible ? mode : ('classic' as NavMode), eligible, setMode: writeMode, companyDefault, hasOwnChoice: choice !== null, canManageDefault: !!workspaceNav?.canManage };
}

/**
 * Opens a page from an effect that runs as soon as a page loads. On a fresh load Inertia has not always registered the
 * page yet, and a visit made then carries no page version: the server answers 409 and the browser reloads everything.
 * This waits (a second at most) until the page is registered; if it never is, a plain redirect is used. Returns a cancel function.
 */
export function visitWhenReady(href: string): () => void {
    let tries = 0;
    let timer: number | undefined;
    const attempt = () => {
        if ((router as unknown as { page?: { version?: string } }).page?.version) router.visit(href, { replace: true });
        else if (tries++ > 40) window.location.replace(href);
        else timer = window.setTimeout(attempt, 25);
    };
    attempt();
    return () => window.clearTimeout(timer);
}

export interface RecentPage {
    title: string;
    href: string;
    moduleId: string;
}

/** The apps the user may open, the app and page they are on, and the pages they opened last. */
export function useWorkspace() {
    const { t } = useTranslation();
    const { url, props } = usePage<{ auth?: { user?: { id?: number; permissions?: string[] } }; industry?: IndustryView | null }>();
    const menu = allMenuItems();
    const permissions = props.auth?.user?.permissions;
    const industry = props.industry ?? null;
    // Recent pages are kept per person: several people can share one browser (a till, an office PC).
    const storageKey = `${RECENT_KEY}:${props.auth?.user?.id ?? 'guest'}`;

    const modules: WorkspaceModule[] = useMemo(() => buildWorkspace(menu, t, permissions ?? [], industry), [menu, t, permissions, industry]);
    const pathname = url.split('?')[0];
    const here = useMemo(() => currentLocation(modules, pathname), [modules, pathname]);

    const [stored, setRecent] = useState<RecentPage[]>(() => {
        try {
            return JSON.parse(window.localStorage.getItem(storageKey) ?? '[]') as RecentPage[];
        } catch {
            return [];
        }
    });

    useEffect(() => {
        const leaf: WorkspaceLeaf | null = here?.leaf ?? null;
        if (!leaf || leaf.isDashboard) return;
        setRecent(current => {
            const next = [{ title: leaf.title, href: leaf.href, moduleId: leaf.moduleId }, ...current.filter(r => r.href !== leaf.href)].slice(0, 8);
            try {
                window.localStorage.setItem(storageKey, JSON.stringify(next));
            } catch {
                // best effort only
            }
            return next;
        });
    }, [here?.leaf?.href]);

    // Only pages this person can open today are listed (a role may have changed since the page was visited).
    // Title and app come from today's menu, so a page that moved app (e.g. bank pages to Banking) shows its new app.
    const recent = useMemo(() => {
        const current = new Map(modules.flatMap(module => module.pages.map(page => [page.href, page] as const)));
        return stored.flatMap(page => {
            const leaf = current.get(page.href);
            return leaf ? [{ ...page, title: leaf.title, moduleId: leaf.moduleId }] : [];
        });
    }, [stored, modules]);

    return { modules, visibleModules: modules.filter(m => !m.hidden), here, recent };
}
