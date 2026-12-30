import { Moon, RotateCcw, Sun } from "lucide-react";
import { useTranslation } from "react-i18next";
import { Button } from "@/components/ui/button";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";
import { useBrand, UserAppearance } from "@/contexts/brand-context";
import { cn } from "@/lib/utils";
import { useWorkspaceMode, NavMode } from "@/hooks/use-workspace";

const ACCENTS: { id: NonNullable<UserAppearance["themeColor"]>; hex: string; label: string }[] = [
    { id: "blue", hex: "#3b82f6", label: "Blue" },
    { id: "purple", hex: "#8b5cf6", label: "Purple" },
    { id: "pink", hex: "#ec4899", label: "Pink" },
    { id: "red", hex: "#ef4444", label: "Red" },
    { id: "orange", hex: "#f97316", label: "Orange" },
    { id: "amber", hex: "#a16207", label: "Amber" },
    { id: "green", hex: "#10b981", label: "Green" },
    { id: "slate", hex: "#475569", label: "Slate" },
];

const SIDEBAR_VARIANTS: { id: NonNullable<UserAppearance["sidebarVariant"]>; label: string }[] = [
    { id: "floating", label: "Floating" },
    { id: "glass", label: "Glass" },
    { id: "wazely", label: "Wazely" },
    { id: "minimal", label: "Minimal" },
];

const MENU_MODES: { id: NavMode; label: string }[] = [
    { id: "classic", label: "Classic menu" },
    { id: "workspace", label: "Workspace (beta)" },
];

const TOAST_POSITIONS: { id: NonNullable<UserAppearance["toastPosition"]>; label: string }[] = [
    { id: "top-center", label: "Top center" },
    { id: "top-right", label: "Top right" },
    { id: "bottom-right", label: "Bottom right" },
];

/** Small picture of the app in light or dark, used on the theme cards. */
function ThemeThumb({ dark }: { dark: boolean }) {
    return (
        <div className={cn("flex h-full w-full", dark ? "bg-zinc-900" : "bg-white")}>
            <div className={cn("flex w-1/3 flex-col gap-1 p-1.5", dark ? "bg-zinc-950" : "bg-zinc-100")}>
                {[0, 1, 2].map((i) => (
                    <span key={i} className={cn("h-1 rounded-full", dark ? "bg-zinc-700" : "bg-zinc-300")} />
                ))}
            </div>
            <div className="flex flex-1 flex-col gap-1 p-1.5">
                <span className={cn("h-1.5 w-2/3 rounded-full", dark ? "bg-zinc-600" : "bg-zinc-300")} />
                {[0, 1, 2].map((i) => (
                    <span key={i} className={cn("h-1 rounded-full", dark ? "bg-zinc-700" : "bg-zinc-200")} />
                ))}
            </div>
        </div>
    );
}

/** Small box showing where notifications appear. */
function ToastThumb({ position }: { position: NonNullable<UserAppearance["toastPosition"]> }) {
    return (
        <span className="relative block h-4 w-6 rounded-[3px] border border-current opacity-80">
            <span
                className={cn(
                    "absolute h-1 w-2.5 rounded-[1px] bg-current",
                    position === "top-center" && "left-1/2 top-0.5 -translate-x-1/2",
                    position === "top-right" && "right-0.5 top-0.5",
                    position === "bottom-right" && "bottom-0.5 right-0.5",
                )}
            />
        </span>
    );
}

function Segmented<T extends string>({
    options,
    value,
    onChange,
    render,
}: {
    options: { id: T; label: string }[];
    value: T;
    onChange: (id: T) => void;
    render?: (id: T) => React.ReactNode;
}) {
    return (
        <div className="grid gap-1 rounded-lg bg-muted p-1" style={{ gridTemplateColumns: `repeat(${options.length}, minmax(0, 1fr))` }}>
            {options.map((option) => (
                <button
                    key={option.id}
                    type="button"
                    aria-pressed={value === option.id}
                    title={option.label}
                    onClick={() => onChange(option.id)}
                    className={cn(
                        "flex h-8 items-center justify-center rounded-md text-xs font-medium transition-colors",
                        value === option.id
                            ? "bg-background text-foreground shadow-sm"
                            : "text-muted-foreground hover:text-foreground",
                    )}
                >
                    {render ? render(option.id) : option.label}
                </button>
            ))}
        </div>
    );
}

export function AppearancePanel({ triggerClassName }: { triggerClassName?: string }) {
    const { t } = useTranslation();
    const { settings, appearance, updateAppearance, resetAppearance } = useBrand();

    const themeMode = (settings.themeMode || "light") as NonNullable<UserAppearance["themeMode"]>;
    const themeColor = settings.themeColor;
    const sidebarVariant = (settings.sidebarVariant || "floating") as NonNullable<UserAppearance["sidebarVariant"]>;
    const toastPosition = appearance.toastPosition || "top-center";
    const { mode: navMode, eligible, setMode: setNavMode, companyDefault } = useWorkspaceMode();
    const isDark = themeMode === "dark" || (themeMode === "system" && window.matchMedia("(prefers-color-scheme: dark)").matches);

    return (
        <Popover>
            <Tooltip delayDuration={0}>
                <TooltipTrigger asChild>
                    <PopoverTrigger asChild>
                        <Button variant="ghost" size="icon" className={triggerClassName}>
                            {isDark ? <Moon className="h-4 w-4" /> : <Sun className="h-4 w-4" />}
                            <span className="sr-only">{t("Appearance")}</span>
                        </Button>
                    </PopoverTrigger>
                </TooltipTrigger>
                <TooltipContent>{t("Appearance")}</TooltipContent>
            </Tooltip>
            <PopoverContent align="end" className="w-[340px] max-w-[calc(100vw-1rem)] space-y-4 rounded-xl p-4 pb-0">
                <p className="text-sm font-semibold">{t("Appearance")}</p>

                <section className="space-y-2">
                    <p className="text-xs font-medium text-muted-foreground">{t("Theme")}</p>
                    <div className="grid grid-cols-3 gap-2">
                        {(["light", "dark", "system"] as const).map((mode) => (
                            <button
                                key={mode}
                                type="button"
                                aria-pressed={themeMode === mode}
                                onClick={() => updateAppearance({ themeMode: mode })}
                                className="group space-y-1.5 text-center"
                            >
                                <span
                                    className={cn(
                                        "block h-14 overflow-hidden rounded-lg border-2 transition-colors",
                                        themeMode === mode ? "border-primary" : "border-border group-hover:border-muted-foreground/40",
                                    )}
                                >
                                    {mode === "system" ? (
                                        <span className="flex h-full">
                                            <span className="w-1/2 overflow-hidden"><ThemeThumb dark={false} /></span>
                                            <span className="w-1/2 overflow-hidden"><ThemeThumb dark /></span>
                                        </span>
                                    ) : (
                                        <ThemeThumb dark={mode === "dark"} />
                                    )}
                                </span>
                                <span className={cn("block text-xs", themeMode === mode ? "font-medium text-foreground" : "text-muted-foreground")}>
                                    {t(mode === "light" ? "Light" : mode === "dark" ? "Dark" : "System")}
                                </span>
                            </button>
                        ))}
                    </div>
                </section>

                <section className="space-y-2">
                    <p className="text-xs font-medium text-muted-foreground">{t("Accent")}</p>
                    <div className="flex items-center justify-between">
                        {ACCENTS.map((accent) => (
                            <button
                                key={accent.id}
                                type="button"
                                title={t(accent.label)}
                                aria-label={t(accent.label)}
                                aria-pressed={themeColor === accent.id}
                                onClick={() => updateAppearance({ themeColor: accent.id })}
                                className={cn(
                                    "h-7 w-7 rounded-full ring-offset-2 ring-offset-background transition-transform hover:scale-110",
                                    themeColor === accent.id && "ring-2 ring-foreground/70",
                                )}
                                style={{ backgroundColor: accent.hex }}
                            />
                        ))}
                    </div>
                </section>

                <section className="space-y-2">
                    <p className="text-xs font-medium text-muted-foreground">{t("Style")}</p>
                    <Segmented
                        options={SIDEBAR_VARIANTS.map((v) => ({ ...v, label: t(v.label) }))}
                        value={sidebarVariant}
                        onChange={(id) => updateAppearance({ sidebarVariant: id })}
                    />
                </section>

                {eligible && (
                    <section className="space-y-2">
                        <p className="text-xs font-medium text-muted-foreground">{t("Menu")}</p>
                        <Segmented
                            options={MENU_MODES.map((m) => ({ ...m, label: t(m.label) }))}
                            value={navMode}
                            onChange={(id) => setNavMode(id)}
                        />
                    </section>
                )}

                <section className="space-y-2">
                    <div className="flex items-center justify-between">
                        <p className="text-xs font-medium text-muted-foreground">{t("Notifications")}</p>
                        <p className="text-xs text-muted-foreground">
                            {t(TOAST_POSITIONS.find((p) => p.id === toastPosition)?.label || "Top center")}
                        </p>
                    </div>
                    <Segmented
                        options={TOAST_POSITIONS.map((p) => ({ ...p, label: t(p.label) }))}
                        value={toastPosition}
                        onChange={(id) => updateAppearance({ toastPosition: id })}
                        render={(id) => <ToastThumb position={id} />}
                    />
                </section>

                <div className="-mx-4 border-t">
                    <button
                        type="button"
                        onClick={() => {
                            resetAppearance();
                            if (eligible) setNavMode(companyDefault);
                        }}
                        className="flex w-full items-center justify-center gap-2 rounded-b-xl py-3 text-sm text-muted-foreground transition-colors hover:bg-accent hover:text-foreground active:scale-[0.99]"
                    >
                        <RotateCcw className="h-4 w-4" />
                        {t("Reset to defaults")}
                    </button>
                </div>
            </PopoverContent>
        </Popover>
    );
}
