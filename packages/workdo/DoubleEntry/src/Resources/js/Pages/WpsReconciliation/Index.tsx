import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

/** Shakir Step 5 stage S7 (PROVISIONAL): read-only payroll-to-bank check. No WPS file, no payroll change, no payment. */
export default function Index({ enabled }: { enabled: boolean }) {
    const { t } = useTranslation();
    useFlashMessages();
    const [from, setFrom] = useState('');
    const [to, setTo] = useState('');
    const input = 'h-9 w-full rounded-md border bg-background px-3 text-sm';

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('WPS') }]} pageTitle={t('WPS')}>
        <Head title={t('WPS')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: a read-only check of payroll against the bank payments recorded in the ERP. No WPS (SIF) file is made, payroll is not changed and no payment is posted. The bank file format is waiting for validation.')}
            </p>

            <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{enabled ? t('The WPS reconciliation preview is switched on.') : t('The WPS reconciliation preview is switched off.')}</p>
                    {!enabled && <p className="text-sm text-muted-foreground">{t('While it is off, the reconciliation report is empty.')}</p>}</div>
                <Button variant={enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.wps.switch'), { enabled: !enabled }, { preserveScroll: true })}>
                    {enabled ? t('Switch off') : t('Switch on')}
                </Button>
            </CardContent></Card>

            <Card><CardContent className="flex flex-wrap items-end gap-3 p-5">
                <label className="text-sm">{t('From')}<input className={input} type="date" value={from} onChange={e => setFrom(e.target.value)} aria-label={t('From')} /></label>
                <label className="text-sm">{t('To')}<input className={input} type="date" value={to} onChange={e => setTo(e.target.value)} aria-label={t('To')} /></label>
                <Button variant="outline" disabled={!from || !to} onClick={() => window.open(route('double-entry.reports.finance.print', { report: 'wps-reconciliation', from_date: from, to_date: to }), '_blank')}>{t('Open the preview')}</Button>
                <p className="text-sm text-muted-foreground">{t('The preview is also in Reports, Finance Reports, Payroll to Bank (WPS) Reconciliation (Provisional).')}</p>
            </CardContent></Card>
        </div>
    </AuthenticatedLayout>;
}
