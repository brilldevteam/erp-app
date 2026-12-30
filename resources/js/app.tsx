import "./bootstrap";
// Listen for the browser's install offer from the first moment, so the install card and Settings can use it.
import "./lib/pwa-install";
import "@fontsource/instrument-sans/400.css";
import "@fontsource/instrument-sans/500.css";
import "@fontsource/instrument-sans/600.css";
import "@fontsource/instrument-sans/700.css";
import "@fontsource/archivo/500.css";
import "@fontsource/archivo/600.css";
import "@fontsource/archivo/700.css";
import "@fontsource/jetbrains-mono/400.css";
import "@fontsource/jetbrains-mono/500.css";
import "@fontsource/jetbrains-mono/600.css";
import "../css/app.css";
import "../css/rtl.css";
import "./i18n";

import { createRoot } from "react-dom/client";
import { createInertiaApp, router } from "@inertiajs/react";
import { resolvePageComponent } from "laravel-vite-plugin/inertia-helpers";
import { ThemeProvider } from "@/components/theme-provider";
import { Toaster } from "sonner";
import { CircleCheck, CircleX, Info, Loader2, TriangleAlert } from "lucide-react";
import { Suspense, useEffect, useState } from "react";
import { TOAST_POSITION_EVENT } from "@/contexts/brand-context";
import axios from "axios";

const notifySessionRevoked = (payload?: { reason?: string }) => {
    window.dispatchEvent(new CustomEvent('erp:session-revoked', { detail: payload || {} }));
};

const parseSessionRevokedResponse = async (response: Response) => {
    if (response.status !== 401) {
        return null;
    }

    try {
        const payload = await response.clone().json();
        return payload?.code === 'SESSION_REVOKED' ? payload : null;
    } catch {
        return null;
    }
};

// Toast look: a card with a border and icon tile in the type's colour (--toast-accent)
const toastClassNames = {
    toast: "flex items-start gap-3 rounded-[0.875rem] border-[1.5px] border-[color:var(--toast-accent)] bg-popover py-3.5 ps-3.5 pe-11 text-sm text-popover-foreground shadow-[0_12px_32px_-12px_rgb(0_0_0/0.22),0_2px_6px_-2px_rgb(0_0_0/0.08)] [--toast-accent:hsl(var(--primary))] min-[601px]:w-[var(--width)]"
        // data-type variants so they outrank the defaults above
        + " data-[type=success]:[--toast-accent:hsl(152_62%_40%)] data-[type=error]:[--toast-accent:hsl(var(--destructive))] data-[type=warning]:[--toast-accent:hsl(36_92%_48%)] data-[type=info]:[--toast-accent:hsl(214_88%_55%)]"
        // Loading toasts have no close button: drop its reserved space
        + " data-[type=loading]:pe-3.5",
    icon: "flex size-8 shrink-0 items-center justify-center rounded-[0.625rem] bg-[color-mix(in_srgb,var(--toast-accent)_14%,transparent)] text-[color:var(--toast-accent)] [&_svg]:size-[18px]",
    content: "flex min-w-0 flex-1 flex-col gap-0.5 self-center",
    title: "font-semibold leading-snug",
    description: "text-[13px] leading-[1.45] text-muted-foreground",
    actionButton: "h-[30px] shrink-0 cursor-pointer self-center rounded-lg bg-primary px-3 text-xs font-semibold text-primary-foreground",
    cancelButton: "h-[30px] shrink-0 cursor-pointer self-center rounded-lg bg-muted px-3 text-xs font-semibold text-foreground",
    closeButton: "absolute end-2.5 top-2.5 flex size-6 cursor-pointer items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground [&_svg]:size-3.5",
};

// Silent CSRF token refresh
const refreshToken = async () => {
    try {
        const response = await fetch(window.location.href, { method: 'GET' });
        const html = await response.text();
        const parser = new DOMParser();
        const doc = parser.parseFromString(html, 'text/html');
        const newToken = doc.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (newToken) {
            document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', newToken);
            axios.defaults.headers.common['X-CSRF-TOKEN'] = newToken;
        }
    } catch (e) {}
};

router.on('before', (event) => {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if (!token) {
        refreshToken();
    }
});

router.on('error', async (event) => {
    const errors = event.detail.errors;
    if (errors && Object.values(errors).some(e => String(e).includes('SESSION_REVOKED'))) {
        notifySessionRevoked();
        return;
    }

    if (errors && (errors[419] || errors['419'] || Object.values(errors).some(e => String(e).includes('419')))) {
        await refreshToken();
    }
});

// Global fetch interceptor
const originalFetch = window.fetch;
window.fetch = async (...args) => {
    const [url, options] = args;

    // Ensure fresh token before request
    if (options && options.method && options.method !== 'GET') {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (!token) {
            await refreshToken();
        }
        // Update token in headers
        const newToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (newToken && options.headers) {
            (options.headers as any)['X-CSRF-TOKEN'] = newToken;
        }
    }

    const response = await originalFetch(...args);
    const revokedPayload = await parseSessionRevokedResponse(response);

    if (revokedPayload) {
        notifySessionRevoked({ reason: revokedPayload.reason });
        return response;
    }

    // Fallback: retry on 419 error
    if (response.status === 419) {
        await refreshToken();
        if (options && options.headers) {
            const newToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            if (newToken) {
                (options.headers as any)['X-CSRF-TOKEN'] = newToken;
            }
        }
        return originalFetch(...args);
    }
    return response;
};

/** Toasts appear where the user chose in the header Appearance panel (default top center). */
function AppToaster({ initial }: { initial?: string }) {
    const [toastPosition, setToastPosition] = useState<any>(initial || "top-center");
    useEffect(() => {
        const onChange = (event: Event) => setToastPosition((event as CustomEvent).detail || "top-center");
        window.addEventListener(TOAST_POSITION_EVENT, onChange);
        return () => window.removeEventListener(TOAST_POSITION_EVENT, onChange);
    }, []);

    return (
        <Toaster
            position={toastPosition}
            expand={true}
            closeButton
            className="!font-[inherit]"
            toastOptions={{ unstyled: true, classNames: toastClassNames }}
            icons={{
                success: <CircleCheck />,
                error: <CircleX />,
                warning: <TriangleAlert />,
                info: <Info />,
                loading: <Loader2 className="animate-spin" />,
            }}
        />
    );
}

createInertiaApp({
    title: (title) => {
        const initialPage = JSON.parse(
            document.getElementById("app")?.dataset.page || "{}"
        );
        const pageProps = initialPage?.props ?? {};
        let customTitle;
        if (pageProps?.auth?.user?.type === "superadmin") {
            customTitle = pageProps?.adminAllSetting?.titleText;
        } else if (pageProps?.auth?.user?.type) {
            customTitle = pageProps?.companyAllSetting?.titleText;
        } else {
            customTitle = pageProps?.adminAllSetting?.titleText;
        }
        const appName = customTitle || import.meta.env.VITE_APP_NAME || "Laravel";
        return `${title} - ${appName}`;
    },
    resolve: (name) => {
        const allPages = {
            ...import.meta.glob('./pages/**/*.tsx'),
            ...import.meta.glob('../../packages/workdo/*/src/Resources/js/Pages/**/*.tsx')
        };

        // Try pages directory (lowercase p)
        const lowerPagePath = `./pages/${name}.tsx`;
        if (allPages[lowerPagePath]) {
            return allPages[lowerPagePath]();
        }

        // Try package pages
        const [packageName, ...pagePath] = name.split('/');
        const packagePagePath = `../../packages/workdo/${packageName}/src/Resources/js/Pages/${pagePath.join('/')}.tsx`;
        if (allPages[packagePagePath]) {
            return allPages[packagePagePath]();
        }

        throw new Error(`Page not found: ${name}`);
    },
    setup({ el, App, props }) {
        // Make props globally available
        (window as any).page = props;
        // Industry wording for t(): see the post-processor in i18n.js.
        (window as any).__industryLabels = (props as any)?.initialPage?.props?.industry?.labels ?? null;
        const root = createRoot(el);

        root.render(
            <ThemeProvider
                attribute="class"
                defaultTheme="light"
                enableSystem
                disableTransitionOnChange
            >
                <Suspense fallback={null}>
                    <App {...props} />
                </Suspense>
                <AppToaster initial={(props as any)?.initialPage?.props?.auth?.user?.ui_preferences?.toastPosition} />
            </ThemeProvider>
        );

    },
    // Show the top loading bar straight away (no delay) so every click gives
    // instant feedback while the next page loads.
    progress: {
        delay: 0,
        // Inertia drops this into its stylesheet, so the CSS variable follows the theme colour
        color: "hsl(var(--primary))",
        includeCSS: true,
        // The spinner is drawn inside the top bar instead (components/navigation-spinner.tsx).
        showSpinner: false,
    },
});

// Busy cursor + slightly thicker bar while a page visit is in flight.
router.on("navigate", (event) => {
    (window as any).__industryLabels = (event.detail.page.props as any)?.industry?.labels ?? null;
});
router.on("start", () => document.documentElement.classList.add("is-navigating"));
router.on("finish", () => document.documentElement.classList.remove("is-navigating"));
