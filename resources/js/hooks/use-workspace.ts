import { useEffect, useMemo, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { allMenuItems } from '@/utils/menu';
import { buildWorkspace, currentLocation, type WorkspaceLeaf, type WorkspaceModule } from '@/utils/workspace/modules';

/*
 * The workspace navigation is an opt-in preview. Each person chooses it for themselves (stored in this browser),
 * and the classic menu stays the default. `?nav=workspace` or `?nav=classic` in the address switches it.
 */

export type NavMode = 'classic' | 'workspace';

const MODE_KEY = 'wazely-nav-mode';
const RECENT_KEY = 'wazely-recent-pages';
const CHANGED = 'wazely-nav-changed';

function readMode(): NavMode {
    try {
        return window.localStorage.getItem(MODE_KEY) === 'workspace' ? 'workspace' : 'classic';
    } catch {
        return 'classic';
    }
}

function writeMode(mode: NavMode) {
    try {
        window.localStorage.setItem(MODE_KEY, mode);
    } catch {
        // storage can be blocked; the choice then lasts until the page is reloaded
    }
    window.dispatchEvent(new Event(CHANGED));
}

export function useWorkspaceMode() {
    const { auth } = usePage<{ auth: { user?: { roles?: string[] } } }>().props;
    // Platform admins have their own menu, so the workspace is for company users only.
    const eligible = !auth?.user?.roles?.includes('superadmin');
    const [mode, setMode] = useState<NavMode>(() => {
        if (typeof window === 'undefined') return 'classic';
        const wanted = new URLSearchParams(window.location.search).get('nav');
        if (wanted === 'workspace' || wanted === 'classic') writeMode(wanted);
        return readMode();
    });

    useEffect(() => {
        const sync = () => setMode(readMode());
        window.addEventListener(CHANGED, sync);
        window.addEventListener('storage', sync);
        return () => {
            window.removeEventListener(CHANGED, sync);
            window.removeEventListener('storage', sync);
        };
    }, []);

    return { mode: eligible ? mode : ('classic' as NavMode), eligible, setMode: writeMode };
}

export interface RecentPage {
    title: string;
    href: string;
    moduleId: string;
}

/** The apps the user may open, the app and page they are on, and the pages they opened last. */
export function useWorkspace() {
    const { t } = useTranslation();
    const { url, props } = usePage<{ auth?: { user?: { permissions?: string[] } } }>();
    const menu = allMenuItems();
    const permissions = props.auth?.user?.permissions;

    const modules: WorkspaceModule[] = useMemo(() => buildWorkspace(menu, t, permissions ?? []), [menu, t, permissions]);
    const pathname = url.split('?')[0];
    const here = useMemo(() => currentLocation(modules, pathname), [modules, pathname]);

    const [recent, setRecent] = useState<RecentPage[]>(() => {
        try {
            return JSON.parse(window.localStorage.getItem(RECENT_KEY) ?? '[]') as RecentPage[];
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
                window.localStorage.setItem(RECENT_KEY, JSON.stringify(next));
            } catch {
                // best effort only
            }
            return next;
        });
    }, [here?.leaf?.href]);

    return { modules, visibleModules: modules.filter(m => !m.hidden), here, recent };
}
