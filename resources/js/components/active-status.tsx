import { Check } from "lucide-react";
import { useTranslation } from "react-i18next";
import { Button } from "@/components/ui/button";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";
import { PresenceStatus, useBrand } from "@/contexts/brand-context";
import { cn } from "@/lib/utils";

export const ACTIVE_STATUSES: { id: PresenceStatus; label: string; dot: string; halo: string; pill: string }[] = [
    { id: "available", label: "Available", dot: "bg-emerald-500", halo: "bg-emerald-500/25", pill: "border-emerald-500/25 bg-emerald-500/10 text-emerald-700 hover:bg-emerald-500/15 dark:text-emerald-300" },
    { id: "away", label: "Away", dot: "bg-amber-500", halo: "bg-amber-500/25", pill: "border-amber-500/25 bg-amber-500/10 text-amber-700 hover:bg-amber-500/15 dark:text-amber-300" },
    { id: "busy", label: "Busy", dot: "bg-red-500", halo: "bg-red-500/25", pill: "border-red-500/25 bg-red-500/10 text-red-700 hover:bg-red-500/15 dark:text-red-300" },
];

/** Status dot with a soft halo; the halo pulses gently only while available. */
function StatusDot({ status, className }: { status: (typeof ACTIVE_STATUSES)[number]; className?: string }) {
    return (
        <span className={cn("relative flex h-2.5 w-2.5 shrink-0", className)} aria-hidden="true">
            {status.id === "available" && (
                <span className={cn("absolute inline-flex h-full w-full rounded-full opacity-75 motion-safe:animate-ping", status.halo)} />
            )}
            <span className={cn("relative inline-flex h-2.5 w-2.5 rounded-full ring-2 ring-background", status.dot)} />
        </span>
    );
}

export const presenceDotClass = (status: PresenceStatus) =>
    ACTIVE_STATUSES.find((s) => s.id === status)?.dot || "bg-emerald-500";

/** Header button: shows the user's status and lets them change it. */
export function ActiveStatusButton(_props: { triggerClassName?: string }) {
    const { t } = useTranslation();
    const { presence, updatePresence } = useBrand();
    const current = ACTIVE_STATUSES.find((s) => s.id === presence) || ACTIVE_STATUSES[0];

    return (
        <DropdownMenu>
            <Tooltip delayDuration={0}>
                <TooltipTrigger asChild>
                    <DropdownMenuTrigger asChild>
                        <Button
                            variant="ghost"
                            className={cn(
                                "h-8 shrink-0 gap-2 rounded-full border px-2.5 text-xs font-medium transition-colors active:scale-[0.98]",
                                current.pill,
                            )}
                        >
                            <StatusDot status={current} />
                            <span className="hidden sm:inline">{t(current.label)}</span>
                            <span className="sr-only sm:hidden">{t("Active status")}: {t(current.label)}</span>
                        </Button>
                    </DropdownMenuTrigger>
                </TooltipTrigger>
                <TooltipContent>{t("Active status")}: {t(current.label)}</TooltipContent>
            </Tooltip>
            <DropdownMenuContent align="end" className="w-48 rounded-xl">
                <DropdownMenuLabel className="text-xs font-medium text-muted-foreground">{t("Active status")}</DropdownMenuLabel>
                {ACTIVE_STATUSES.map((status) => (
                    <DropdownMenuItem key={status.id} className="cursor-pointer" onSelect={() => updatePresence(status.id)}>
                        <StatusDot status={status} className="me-2" />
                        {t(status.label)}
                        {presence === status.id && <Check className="ms-auto h-4 w-4 text-primary" />}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
