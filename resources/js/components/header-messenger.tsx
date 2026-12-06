import { useEffect, useState } from "react";
import { Link, usePage } from "@inertiajs/react";
import { useTranslation } from "react-i18next";
import axios from "axios";
import { MessageCircle } from "lucide-react";
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";
import { cn } from "@/lib/utils";

const POLL_MS = 60000;

// Every Inertia page renders its own layout, so this component mounts again on
// each visit. The count is kept here at module level and only fetched again once
// it is older than POLL_MS, so moving between pages does not call the API.
let cachedCount = 0;
let lastFetched = 0;
let inFlight: Promise<void> | null = null;

const refreshCount = (force = false): Promise<void> => {
    if (document.hidden) return Promise.resolve();
    if (!force && Date.now() - lastFetched < POLL_MS) return Promise.resolve();
    if (!inFlight) {
        inFlight = axios.get(route('messenger.unread-count'))
            .then((res) => { cachedCount = Number(res.data?.count) || 0; })
            .catch(() => {})
            .finally(() => {
                lastFetched = Date.now();
                inFlight = null;
            });
    }
    return inFlight;
};

// Messenger shortcut with the unread count, polled while the tab is visible.
export function HeaderMessenger({ triggerClassName }: { triggerClassName: string }) {
    const { t } = useTranslation();
    const { auth } = usePage<any>().props;
    const canUse = !!auth?.user?.permissions?.includes('manage-messenger');
    const [count, setCount] = useState(cachedCount);

    useEffect(() => {
        if (!canUse) return;

        const load = (force = false) => refreshCount(force).then(() => setCount(cachedCount));
        const poll = () => load(true);
        const onVisible = () => load();

        load();
        const timer = setInterval(poll, POLL_MS);
        document.addEventListener('visibilitychange', onVisible);
        return () => {
            clearInterval(timer);
            document.removeEventListener('visibilitychange', onVisible);
        };
    }, [canUse]);

    if (!canUse) return null;

    const label = count > 0 ? `${t('Messenger')} (${count})` : t('Messenger');

    return (
        <Tooltip delayDuration={0}>
            <TooltipTrigger asChild>
                <Link
                    href={route('messenger.index')}
                    className={cn("relative inline-flex items-center justify-center transition-colors", triggerClassName)}
                    aria-label={label}
                >
                    <MessageCircle className="h-4 w-4" />
                    {count > 0 && (
                        <span className="absolute -top-1.5 -end-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-semibold leading-none text-white ring-2 ring-background tabular-nums">
                            {count > 99 ? '99+' : count}
                        </span>
                    )}
                </Link>
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}
