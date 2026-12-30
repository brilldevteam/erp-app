import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, usePage } from '@inertiajs/react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import { ArrowRight, Sparkles } from 'lucide-react';
import { WHATS_NEW } from '@/data/whats-new';
import { IconTile, WHATS_NEW_SEEN_KEY } from '@/components/whats-new/icon-tile';

function readSeen(): string {
    try {
        return window.localStorage.getItem(WHATS_NEW_SEEN_KEY) || '';
    } catch {
        return '';
    }
}

function markSeen(date: string) {
    try {
        window.localStorage.setItem(WHATS_NEW_SEEN_KEY, date);
    } catch {
        // storage blocked: the popup then shows again next time, which is harmless
    }
}

/**
 * Shown once after sign-in when there is a release the user has not seen yet (classic and workspace menu alike).
 * "Got it" or "See all" marks the newest release as seen; opening the What's new page does the same.
 */
export function WhatsNewPopup() {
    const { t, i18n } = useTranslation();
    const { url, props } = usePage<{ auth?: { user?: { type?: string } } }>();
    const latest = WHATS_NEW[0];
    const isSuperAdmin = props.auth?.user?.type === 'superadmin';
    const [open, setOpen] = useState(false);

    useEffect(() => {
        if (!latest || isSuperAdmin || url.startsWith('/whats-new')) return;
        if (readSeen() < latest.date) setOpen(true);
    }, [latest, isSuperAdmin, url]);

    if (!latest) return null;

    const close = () => {
        markSeen(latest.date);
        setOpen(false);
    };
    const highlights = latest.features.slice(0, 3);
    const date = new Date(`${latest.date}T00:00:00`).toLocaleDateString(i18n.language || 'en', { day: 'numeric', month: 'long', year: 'numeric' });

    return (
        <DialogPrimitive.Root open={open} onOpenChange={(next) => (next ? setOpen(true) : close())}>
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-slate-950/40 backdrop-blur-[2px] data-[state=open]:animate-in data-[state=open]:fade-in-0" />
                <DialogPrimitive.Content className="fixed left-1/2 top-1/2 z-50 w-[calc(100%-2rem)] max-w-[540px] -translate-x-1/2 -translate-y-1/2 overflow-hidden rounded-[28px] bg-white shadow-[0_30px_80px_-20px_rgba(15,23,42,0.45)] outline-none data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95 dark:bg-slate-900">
                    {/* Same fixed mint-to-sky wash and icon tiles as the What's new page. */}
                    <div
                        className="relative flex h-[210px] items-center justify-center [--wn-base:#ffffff] dark:[--wn-base:#0f172a]"
                        style={{ background: 'linear-gradient(in oklch 180deg, color-mix(in oklab, #9fe6c8 55%, var(--wn-base)) 0%, color-mix(in oklab, #a9d4f5 55%, var(--wn-base)) 100%)' }}
                    >
                        <span className="absolute start-6 top-6 inline-flex items-center gap-1.5 rounded-full bg-white/85 px-3 py-1 text-xs font-medium text-slate-800 shadow-sm dark:bg-slate-900/80 dark:text-slate-100">
                            <Sparkles className="h-3.5 w-3.5 text-amber-500" />
                            {latest.version ? t('New in :version').replace(':version', latest.version) : t('New')}
                        </span>
                        <div className="relative h-28 w-60">
                            {highlights.map((feature, i) => (
                                <div key={feature.title} className={`absolute ${['left-0 top-5 -rotate-6', 'left-1/2 top-0 -translate-x-1/2', 'right-0 top-6 rotate-6'][i]}`}>
                                    <IconTile
                                        icon={feature.icon}
                                        box="h-[78px] w-[78px]"
                                        glyph="h-7 w-7"
                                        radius="rounded-[24px]"
                                        edge="border-[12px] shadow-[0_16px_36px_-16px_rgba(15,23,42,0.45)]"
                                    />
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className="px-8 pb-8 pt-7">
                        <p className="text-sm text-slate-500 dark:text-slate-400">{latest.version ? `${t('Version')} ${latest.version} · ${date}` : date}</p>
                        <DialogPrimitive.Title className="mt-1.5 [font-family:inherit] text-[26px] font-medium tracking-normal text-slate-950 dark:text-white">
                            {t("What's new")}
                        </DialogPrimitive.Title>
                        <DialogPrimitive.Description className="mt-2 text-[15px] leading-[1.7] text-slate-500 dark:text-slate-300">
                            {latest.headline}
                        </DialogPrimitive.Description>

                        <ul className="mt-6 grid gap-5">
                            {highlights.map((feature) => (
                                <li key={feature.title} className="flex gap-4">
                                    <IconTile icon={feature.icon} box="h-10 w-10" glyph="h-[18px] w-[18px]" edge="border-0" />
                                    <div className="min-w-0">
                                        <p className="text-[15px] font-medium text-slate-900 dark:text-slate-100">{feature.title}</p>
                                        <p className="mt-0.5 line-clamp-2 text-sm leading-[1.65] text-slate-500 dark:text-slate-400">{feature.body}</p>
                                    </div>
                                </li>
                            ))}
                        </ul>

                        <div className="mt-8 flex items-center justify-between gap-4">
                            <Link
                                href={route('whats-new')}
                                onClick={close}
                                className="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 hover:text-slate-950 dark:text-slate-300 dark:hover:text-white"
                            >
                                {t('See all :count features').replace(':count', String(latest.features.length))}
                                <ArrowRight className="h-4 w-4" />
                            </Link>
                            <button
                                type="button"
                                onClick={close}
                                className="inline-flex h-11 items-center rounded-full bg-slate-950 px-6 text-sm font-medium text-white transition hover:bg-slate-800 active:scale-[0.98] dark:bg-white dark:text-slate-950 dark:hover:bg-slate-200"
                            >
                                {t('Got it')}
                            </button>
                        </div>
                    </div>
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}
