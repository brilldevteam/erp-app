import { useEffect, useState } from "react";
import { Link, usePage } from "@inertiajs/react";
import { useTranslation } from "react-i18next";
import { ArrowRight, History, Trash2 } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";

interface RecentPage {
    url: string;
    title: string;
    at: number;
}

const MAX_PAGES = 8;

const read = (key: string): RecentPage[] => {
    try {
        return JSON.parse(localStorage.getItem(key) || '[]');
    } catch {
        return [];
    }
};

const write = (key: string, pages: RecentPage[]) => {
    try {
        localStorage.setItem(key, JSON.stringify(pages));
    } catch {
        // Storage blocked or full: the list just won't persist
    }
};

// Pages the user opened recently, newest first. Kept per user in this browser.
export function HeaderRecentPages({ currentTitle, triggerClassName }: { currentTitle?: string; triggerClassName: string }) {
    const { t, i18n } = useTranslation();
    const { url, props } = usePage<any>();
    const storageKey = `recent-pages-${props.auth?.user?.id ?? 'guest'}`;
    const [pages, setPages] = useState<RecentPage[]>(() => read(storageKey));

    // Record every visit; the same path is kept once, at its latest position
    useEffect(() => {
        if (!currentTitle) return;
        const path = url.split('?')[0];
        const next = [
            { url, title: currentTitle, at: Date.now() },
            ...read(storageKey).filter((p) => p.url.split('?')[0] !== path),
        ].slice(0, MAX_PAGES);
        write(storageKey, next);
        setPages(next);
    }, [url, currentTitle, storageKey]);

    const relative = new Intl.RelativeTimeFormat(i18n.language || 'en', { numeric: 'auto' });
    const timeAgo = (at: number) => {
        const minutes = Math.round((Date.now() - at) / 60000);
        if (minutes < 60) return relative.format(-minutes, 'minute');
        const hours = Math.round(minutes / 60);
        if (hours < 24) return relative.format(-hours, 'hour');
        return relative.format(-Math.round(hours / 24), 'day');
    };

    const clear = () => {
        write(storageKey, []);
        setPages([]);
    };

    // The page being viewed is always first in the list; show the rest
    const others = pages.filter((p) => p.url.split('?')[0] !== url.split('?')[0]);

    return (
        <Popover>
            <Tooltip delayDuration={0}>
                <TooltipTrigger asChild>
                    <PopoverTrigger asChild>
                        <Button variant="ghost" size="icon" className={triggerClassName}>
                            <History className="h-4 w-4" />
                            <span className="sr-only">{t('Recent Pages')}</span>
                        </Button>
                    </PopoverTrigger>
                </TooltipTrigger>
                <TooltipContent>{t('Recent Pages')}</TooltipContent>
            </Tooltip>
            <PopoverContent align="end" collisionPadding={12} className="w-[calc(100vw-1.5rem)] max-w-80 rounded-xl p-0">
                <div className="flex items-center justify-between border-b px-4 py-3">
                    <p className="text-sm font-semibold">{t('Recent Pages')}</p>
                    {others.length > 0 && (
                        <button
                            type="button"
                            onClick={clear}
                            className="flex items-center gap-1 text-xs text-muted-foreground transition-colors hover:text-destructive"
                        >
                            <Trash2 className="h-3.5 w-3.5" />
                            {t('Clear')}
                        </button>
                    )}
                </div>
                {others.length === 0 ? (
                    <p className="px-4 py-8 text-center text-sm text-muted-foreground">{t('Pages you open will appear here.')}</p>
                ) : (
                    <ul className="max-h-80 overflow-y-auto px-2 py-2">
                        {others.map((page, index) => (
                            <li key={page.url} className="relative ps-5">
                                {/* Timeline: a line through every entry, a dot per page */}
                                <span
                                    className={`absolute start-[7px] w-px bg-border ${index === 0 ? 'top-1/2' : 'top-0'} ${index === others.length - 1 ? 'h-1/2' : 'bottom-0'}`}
                                />
                                <span
                                    className={`absolute start-[4px] top-1/2 h-[7px] w-[7px] -translate-y-1/2 rounded-full ring-2 ring-background ${index === 0 ? 'bg-primary' : 'bg-muted-foreground/40'}`}
                                />
                                <Link
                                    href={page.url}
                                    className="group flex items-center gap-2 rounded-lg px-2.5 py-2 transition-colors hover:bg-muted"
                                >
                                    <span className="min-w-0 flex-1 truncate text-sm font-medium group-hover:text-primary">{page.title}</span>
                                    <span className="shrink-0 rounded-full bg-muted px-2 py-0.5 text-[11px] text-muted-foreground group-hover:bg-background">
                                        {timeAgo(page.at)}
                                    </span>
                                    <ArrowRight className="h-3.5 w-3.5 shrink-0 text-primary opacity-0 transition-opacity group-hover:opacity-100 rtl:rotate-180" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </PopoverContent>
        </Popover>
    );
}
