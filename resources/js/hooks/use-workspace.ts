import { useEffect, useMemo, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { allMenuItems } from '@/utils/menu';
import { buildWorkspace, currentLocation, type WorkspaceLeaf, type WorkspaceModule } from '@/utils/workspace/modules';

/*
 * The workspace navigation. Each person can choose it for themselves (stored in this browser); a person who has not
 * chosen gets the company default (set by a company admin, shared from the server). `?nav=workspace` or `?nav=classic`
 * in the address switches it. The classic menu is always available.
 */

export type NavMode = 'classic' | 'workspace';

const MODE_KEY = 'wazely-nav-mode';
const RECENT_KEY = 'wazely-recent-pages';
const CHANGED = 'wazely-nav-changed';

/** The person's own choice, or null when they have not made one. */
function readChoice(): NavMode | null {
    try {
        const value = window.localStorage.getItem(MODE_KEY);
        return value === 'workspace' || value === 'classic' ? value : null;
    } catch {
        return null;
    }
}

function store(mode: NavMode) {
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
