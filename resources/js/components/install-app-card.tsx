import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { X } from 'lucide-react';
import { installCardDone, markInstallCardDone, promptInstall, useInstallState } from '@/lib/pwa-install';
import { WAZELY_LOGO as wazelyLogo } from '@/lib/wazely-logo';

/**
 * First-time "install as an app" card, top right. Shown once: after Install or the close button it never
 * comes back. Later installs go through Settings > Install app.
 */
export function InstallAppCard() {
    const { t } = useTranslation();
    const state = useInstallState();
    const [done, setDone] = useState(installCardDone);

    if (done || state !== 'available') return null;

    const finish = () => {
        markInstallCardDone();
        setDone(true);
    };

    return (
        <div
            role="dialog"
            aria-label={t('Install Wazely ERP')}
            className="fixed end-4 top-20 z-40 flex w-[calc(100%-2rem)] max-w-[400px] items-center gap-4 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-[0_18px_50px_-18px_rgba(15,23,42,0.35)] animate-in fade-in-0 slide-in-from-top-2 dark:border-white/10 dark:bg-slate-900"
        >
            <img src={wazelyLogo} alt="" className="h-11 w-11 shrink-0 rounded-xl border border-slate-200/80 bg-white object-contain p-1.5 dark:border-white/10" />
            <div className="min-w-0 flex-1">
                <p className="text-[15px] font-medium text-slate-900 dark:text-white">Wazely ERP</p>
                <p className="text-sm text-slate-500 dark:text-slate-400">{t('Install it as an app on this device')}</p>
            </div>
            <button
                type="button"
                onClick={async () => {
                    finish();
                    await promptInstall();
                }}
                className="inline-flex h-9 shrink-0 items-center rounded-full bg-primary px-4 text-sm font-medium text-primary-foreground transition hover:opacity-90 active:scale-[0.98]"
            >
                {t('Install')}
            </button>
            <button
                type="button"
                onClick={finish}
                aria-label={t('Close')}
                className="shrink-0 rounded-full p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-white/10 dark:hover:text-slate-200"
            >
                <X className="h-4 w-4" />
            </button>
        </div>
    );
}
