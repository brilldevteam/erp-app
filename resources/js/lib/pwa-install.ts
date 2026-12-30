import { useSyncExternalStore } from 'react';

// Install-as-app support (Chrome, Edge and other Chromium browsers).
// The browser fires `beforeinstallprompt` once it decides the site can be installed; we keep that event so the
// install card and the Settings section can open the browser's own install dialog later.

type InstallPromptEvent = Event & { prompt: () => Promise<void>; userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }> };

export type InstallState = 'installed' | 'available' | 'unavailable';

/** localStorage key: set once the first-time install card was answered (installed or closed). */
export const INSTALL_CARD_DONE_KEY = 'wazely-install-card-done';

let deferred: InstallPromptEvent | null = null;
let installed = false;
const listeners = new Set<() => void>();
const notify = () => listeners.forEach((fn) => fn());

if (typeof window !== 'undefined') {
    installed = window.matchMedia?.('(display-mode: standalone)').matches || (window.navigator as any).standalone === true;
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault(); // we show our own card instead of the browser's mini bar
        deferred = event as InstallPromptEvent;
        notify();
    });
    window.addEventListener('appinstalled', () => {
        installed = true;
        deferred = null;
        notify();
    });
}

function current(): InstallState {
    if (installed) return 'installed';
    return deferred ? 'available' : 'unavailable';
}

export function useInstallState(): InstallState {
    return useSyncExternalStore(
        (fn) => {
            listeners.add(fn);
            return () => listeners.delete(fn);
        },
        current,
        () => 'unavailable' as InstallState,
    );
}

/** Opens the browser's install dialog. Resolves true when the user accepted. */
export async function promptInstall(): Promise<boolean> {
    if (!deferred) return false;
    const event = deferred;
    deferred = null; // a prompt event can be used only once
    notify();
    await event.prompt();
    const { outcome } = await event.userChoice;
    return outcome === 'accepted';
}

export function installCardDone(): boolean {
    try {
        return window.localStorage.getItem(INSTALL_CARD_DONE_KEY) === '1';
    } catch {
        return false;
    }
}

export function markInstallCardDone() {
    try {
        window.localStorage.setItem(INSTALL_CARD_DONE_KEY, '1');
    } catch {
        // storage blocked: the card may show again next visit
    }
}
