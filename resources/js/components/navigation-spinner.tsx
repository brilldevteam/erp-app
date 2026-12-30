import { useSyncExternalStore } from "react";
import { router } from "@inertiajs/react";

// Page-load spinner drawn inside the top bar (replaces the floating Inertia/NProgress spinner,
// which sat over the bar's rounded corner). The thin progress bar at the top of the page stays.
//
// Each page mounts its own layout, so the loading state lives here once for the whole app:
// a newly mounted top bar reads the same state, and it is cleared as soon as the new page shows.
let loading = false;
const listeners = new Set<() => void>();
const setLoading = (value: boolean) => {
    if (loading === value) return;
    loading = value;
    listeners.forEach((notify) => notify());
};
// Background partial reloads (router.reload({ only: [...] })) are not page changes: no spinner.
router.on("start", (event) => {
    if (event.detail.visit.only?.length) return;
    setLoading(true);
});
router.on("navigate", () => setLoading(false));
router.on("finish", () => setLoading(false));

const subscribe = (notify: () => void) => {
    listeners.add(notify);
    return () => listeners.delete(notify);
};

export function NavigationSpinner({ className = "" }: { className?: string }) {
    const isLoading = useSyncExternalStore(subscribe, () => loading, () => false);
    if (!isLoading) return null;
    return (
        // The outer span carries the positioning (it may use translate); the inner one spins.
        // animate-spin sets `transform`, so on one element it would wipe out the translate and the
        // circle would drift down while it spins.
        <span role="status" aria-label="Loading" className={`pointer-events-none h-4 w-4 ${className}`}>
            <span className="h-4 w-4 animate-spin rounded-full border-2 border-primary/25 border-t-primary motion-reduce:animate-none" />
        </span>
    );
}
