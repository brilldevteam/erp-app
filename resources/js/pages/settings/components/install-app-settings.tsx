import { useTranslation } from 'react-i18next';
import { CheckCircle2, Download, MonitorDown } from 'lucide-react';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { promptInstall, useInstallState } from '@/lib/pwa-install';
import { WAZELY_LOGO as wazelyLogo } from '@/lib/wazely-logo';

/** Settings > Install app: install the ERP as an app on this device at any time. Per device, nothing is saved. */
export default function InstallAppSettings() {
    const { t } = useTranslation();
    const state = useInstallState();

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <MonitorDown className="h-5 w-5" />
                    {t('Install app')}
                </CardTitle>
                <CardDescription>{t('Install Wazely ERP as an app on this device. It opens in its own window and gets an icon on your desktop or home screen.')}</CardDescription>
            </CardHeader>
            <CardContent>
                <div className="flex flex-col gap-4 rounded-xl border border-slate-200/80 p-4 sm:flex-row sm:items-center dark:border-white/10">
                    <img src={wazelyLogo} alt="" className="h-12 w-12 shrink-0 rounded-xl border border-slate-200/80 bg-white object-contain p-1.5 dark:border-white/10" />
                    <div className="min-w-0 flex-1">
                        <p className="font-medium text-slate-900 dark:text-white">Wazely ERP</p>
                        {state === 'installed' && (
                            <p className="mt-0.5 flex items-center gap-1.5 text-sm text-emerald-600 dark:text-emerald-400">
                                <CheckCircle2 className="h-4 w-4" />
                                {t('Installed on this device')}
                            </p>
                        )}
                        {state === 'available' && <p className="mt-0.5 text-sm text-muted-foreground">{t('Ready to install on this device')}</p>}
                        {state === 'unavailable' && (
                            <p className="mt-0.5 text-sm text-muted-foreground">
                                {t('Already installed, or this browser cannot install apps. In Chrome or Edge, open the browser menu and choose Install Wazely ERP.')}
                            </p>
                        )}
                    </div>
                    {state === 'available' && (
                        <Button onClick={() => promptInstall()} className="shrink-0">
                            <Download className="me-2 h-4 w-4" />
                            {t('Install')}
                        </Button>
                    )}
                </div>
            </CardContent>
        </Card>
    );
}
