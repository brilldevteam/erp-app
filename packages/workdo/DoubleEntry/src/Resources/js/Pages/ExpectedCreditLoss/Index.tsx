import { Head, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

/** Shakir Step 5 stage S4 (PROVISIONAL): loss rates for the expected credit loss preview. Nothing is posted. */
export default function Index({ enabled, buckets, rates }: {
    enabled: boolean; buckets: { key: string; label: string }[]; rates: Record<string, number | null>;
}) {
    const { t } = useTranslation();
    useFlashMessages();
    const form = useForm<any>({ rates: Object.fromEntries(buckets.map(b => [b.key, rates[b.key] ?? ''])) });
    const [previewDate, setPreviewDate] = useState('');
    const errors: any = form.errors;
    const input = 'h-9 w-full rounded-md border bg-background px-3 text-sm';

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('Expected Credit Loss') }]} pageTitle={t('Expected Credit Loss')}>
        <Head title={t('Expected Credit Loss')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: the loss rates and method are waiting for approval by the accounts team. The rates feed only the Expected Credit Loss Preview report. Nothing is posted, and no balance or journal changes.')}
            </p>

            <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{enabled ? t('The expected credit loss preview is switched on.') : t('The expected credit loss preview is switched off.')}</p>
                    {!enabled && <p className="text-sm text-muted-foreground">{t('While it is off, the rates cannot be changed and the preview report is empty.')}</p>}</div>
                <Button variant={enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.ecl.switch'), { enabled: !enabled }, { preserveScroll: true })}>
                    {enabled ? t('Switch off') : t('Switch on')}
                </Button>
            </CardContent></Card>

            <Card>
                <CardHeader><CardTitle>{t('Loss rates by overdue bucket')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <p className="text-sm text-muted-foreground">{t('Enter the expected loss as a percentage of the open balance, from 0 to 100. Leave a bucket empty if no rate is agreed: the preview then shows its loss as Unknown, not 0.')}</p>
                    <form className="grid gap-3 md:grid-cols-6 md:items-end" onSubmit={e => { e.preventDefault(); form.put(route('double-entry.ecl.rates'), { preserveScroll: true }); }}>
                        {buckets.map(b => <label key={b.key} className="text-sm">{b.label}
                            <input className={input} type="number" step="0.0001" min="0" max="100" disabled={!enabled} aria-label={b.label}
                                value={form.data.rates[b.key]} onChange={e => form.setData('rates', { ...form.data.rates, [b.key]: e.target.value })} />
                            {errors[`rates.${b.key}`] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[`rates.${b.key}`]}</span>}
                        </label>)}
                        <Button type="submit" disabled={!enabled || form.processing}>{t('Save rates')}</Button>
                    </form>
                </CardContent>
            </Card>

            <Card><CardContent className="flex flex-wrap items-end gap-3 p-5">
                <label className="text-sm">{t('As of date')}<input className={input} type="date" value={previewDate} onChange={e => setPreviewDate(e.target.value)} aria-label={t('Preview date')} /></label>
                <Button variant="outline" disabled={!previewDate} onClick={() => window.open(route('double-entry.reports.finance.print', { report: 'ecl-provision-preview', as_of_date: previewDate }), '_blank')}>{t('Open the preview')}</Button>
                <p className="text-sm text-muted-foreground">{t('The preview is also in Reports, Finance Reports, Expected Credit Loss Preview (Provisional).')}</p>
            </CardContent></Card>
        </div>
    </AuthenticatedLayout>;
}
