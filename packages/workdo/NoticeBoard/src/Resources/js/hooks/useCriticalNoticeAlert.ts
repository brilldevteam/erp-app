import { useState, useEffect } from 'react';
import { usePage } from '@inertiajs/react';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { getAdminSetting } from '@/utils/helpers';

export interface CriticalNoticeAlert {
    id: number;
    title: string;
    priority: string;
    description: string;
    attachments: string[];
    require_acknowledgment: boolean;
}

// Module-scoped session cache to avoid resurrecting dismissed/acknowledged notices
const getDismissedNoticeIds = (): Set<number> => {
    try {
        const stored = sessionStorage.getItem('critical_notice_dismissed_ids');
        return stored ? new Set(JSON.parse(stored)) : new Set();
    } catch {
        return new Set();
    }
};

const addDismissedNoticeId = (id: number) => {
    try {
        const set = getDismissedNoticeIds();
        set.add(id);
        sessionStorage.setItem('critical_notice_dismissed_ids', JSON.stringify(Array.from(set)));
    } catch {
        // fallback
    }
};

// Module-scoped cache with 10-minute cooldown across Inertia page transitions
let lastNoticeFetchTime = 0;
const NOTICE_FETCH_COOLDOWN_MS = 10 * 60 * 1000; // 10 minutes
let globalNotices: CriticalNoticeAlert[] = [];

export const useCriticalNoticeAlert = () => {
    const pageProps = usePage().props as any;
    const auth = pageProps.auth;

    const [alerts, setAlerts] = useState<CriticalNoticeAlert[]>(() => {
        const dismissed = getDismissedNoticeIds();
        return globalNotices.filter((a) => !dismissed.has(a.id));
    });

    // 1. Fetch existing unread critical notices on mount and periodically every 10 minutes (preserving remaining countdown across page changes)
    useEffect(() => {
        if (!auth?.user?.id) return;

        let timer: ReturnType<typeof setTimeout> | null = null;
        let interval: ReturnType<typeof setInterval> | null = null;

        const fetchCriticalAlerts = () => {
            lastNoticeFetchTime = Date.now();
            fetch(route('notice-board.critical-alerts'), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            })
                .then((res) => res.json())
                .then((data: CriticalNoticeAlert[]) => {
                    if (!Array.isArray(data)) return;
                    const dismissed = getDismissedNoticeIds();
                    const active = data.filter((a) => !dismissed.has(a.id));
                    globalNotices = active;
                    setAlerts(active);
                })
                .catch(() => { });
        };

        const timeSinceLastFetch = Date.now() - lastNoticeFetchTime;
        const remainingTime = Math.max(0, NOTICE_FETCH_COOLDOWN_MS - timeSinceLastFetch);

        if (remainingTime === 0 || lastNoticeFetchTime === 0) {
            fetchCriticalAlerts();
            interval = setInterval(fetchCriticalAlerts, NOTICE_FETCH_COOLDOWN_MS);
        } else {
            // Wait for the exact remaining time so page changes don't reset the countdown to 0
            timer = setTimeout(() => {
                fetchCriticalAlerts();
                interval = setInterval(fetchCriticalAlerts, NOTICE_FETCH_COOLDOWN_MS);
            }, remainingTime);
        }

        return () => {
            if (timer) clearTimeout(timer);
            if (interval) clearInterval(interval);
        };
    }, [auth?.user?.id]);

    // 2. Listen via Pusher for new critical notices in real-time
    useEffect(() => {
        if (!auth?.user?.id) return;

        const pusherKey = getAdminSetting('pusher_app_key', pageProps);
        const pusherCluster = getAdminSetting('pusher_app_cluster', pageProps) || 'mt1';

        if (!pusherKey) return;

        try {
            const pusher = new Pusher(pusherKey, { cluster: pusherCluster, forceTLS: true });
            const echo = new Echo({ broadcaster: 'pusher', client: pusher });

            echo.channel(`notice.${auth.user.id}`).listen('.CriticalNoticePublished', (e: CriticalNoticeAlert) => {
                if (!e || !e.id) return;
                const dismissed = getDismissedNoticeIds();
                if (dismissed.has(e.id)) return;

                setAlerts((prev) => {
                    const clean = prev.filter((a) => a.id !== e.id && !dismissed.has(a.id));
                    // Place newest real-time notice at front so it displays immediately
                    const updated = [e, ...clean];
                    globalNotices = updated;
                    return updated;
                });
            });

            return () => {
                echo.leaveChannel(`notice.${auth.user.id}`);
            };
        } catch {
            // Silently fail — initial fetch still works without Pusher
        }
    }, [auth?.user?.id]);

    const removeNotice = (noticeId: number) => {
        addDismissedNoticeId(noticeId);
        globalNotices = globalNotices.filter((a) => a.id !== noticeId);
        setAlerts((prev) => prev.filter((a) => a.id !== noticeId));
    };

    const dismiss = (noticeId: number) => {
        fetch(route('notice-board.mark-read', noticeId), {
            method: 'PATCH',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
        }).catch(() => { });

        removeNotice(noticeId);
    };

    const acknowledge = (noticeId: number) => {
        fetch(route('notice-board.acknowledge', noticeId), {
            method: 'PATCH',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
        }).catch(() => { });

        removeNotice(noticeId);
    };

    return { alerts, dismiss, acknowledge };
};
