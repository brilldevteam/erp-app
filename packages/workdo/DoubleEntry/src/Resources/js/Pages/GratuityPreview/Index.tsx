import { Head, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface Formula { days_per_year: number | null; divisor: string | null; minimum_years: number | null; partial_years: string | null; types: string[] | null }

/** Shakir Step 5 stage S5 (PROVISIONAL): gratuity formula for the preview. Nothing is posted, no payable, no payroll change. */
export default function Index({ enabled, formula, employmentTypes }: { enabled: boolean; formula: Formula; employmentTypes: string[] }) {
    const { t } = useTranslation();
    useFlashMessages();
    const form = useForm<any>({
        days_per_year: formula.days_per_year ?? '', divisor: formula.divisor ?? '', minimum_years: formula.minimum_years ?? '',
        partial_years: formula.partial_years ?? '', types: formula.types ?? [],
    });
    const [previewDate, setPreviewDate] = useState('');
    const errors: any = form.errors;
    const error = (key: string) => errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>;
    const input = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
    const toggleType = (type: string) => form.setData('types', form.data.types.includes(type) ? form.data.types.filter((x: string) => x !== type) : [...form.data.types, type]);

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('Gratuity') }]} pageTitle={t('Gratuity')}>
        <Head title={t('Gratuity')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: this is not a Qatar legal calculation. The formula, salary basis and scope are waiting for validation by the accounts team. The formula feeds only the Gratuity Preview report. Nothing is posted, no payable is created and payroll is not changed.')}
            </p>

            <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{enabled ? t('The gratuity preview is switched on.') : t('The gratuity preview is switched off.')}</p>
                    {!enabled && <p className="text-sm text-muted-foreground">{t('While it is off, the formula cannot be changed and the preview report is empty.')}</p>}</div>
                <Button variant={enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.gratuity.switch'), { enabled: !enabled }, { preserveScroll: true })}>
                    {enabled ? t('Switch off') : t('Switch on')}
                </Button>
            </CardContent></Card>

            <Card>
                <CardHeader><CardTitle>{t('Gratuity formula')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <p className="text-sm text-muted-foreground">{t('Gratuity = daily rate x gratuity days per year x years of service. The daily rate comes from the monthly basic salary on the employee record. Leave a field empty if it is not agreed: the preview then shows the gratuity as Unknown, not 0.')}</p>
                    <form className="grid gap-3 md:grid-cols-4 md:items-end" onSubmit={e => { e.preventDefault(); form.put(route('double-entry.gratuity.formula'), { preserveScroll: true }); }}>
                        <label className="text-sm">{t('Gratuity days per year')}<input className={input} type="number" step="0.0001" min="0" max="365" disabled={!enabled} aria-label={t('Gratuity days per year')}
                            value={form.data.days_per_year} onChange={e => form.setData('days_per_year', e.target.value)} />{error('days_per_year')}</label>
                        <label className="text-sm">{t('Daily rate')}<select className={input} disabled={!enabled} aria-label={t('Daily rate')} value={form.data.divisor} onChange={e => form.setData('divisor', e.target.value)}>
                            <option value="">{t('Not set')}</option><option value="30">{t('monthly basic salary / 30')}</option><option value="365">{t('monthly basic salary x 12 / 365')}</option></select>{error('divisor')}</label>
                        <label className="text-sm">{t('Minimum service (years)')}<input className={input} type="number" step="0.0001" min="0" max="50" disabled={!enabled} aria-label={t('Minimum service (years)')}
                            value={form.data.minimum_years} onChange={e => form.setData('minimum_years', e.target.value)} />{error('minimum_years')}</label>
                        <label className="text-sm">{t('Part years')}<select className={input} disabled={!enabled} aria-label={t('Part years')} value={form.data.partial_years} onChange={e => form.setData('partial_years', e.target.value)}>
                            <option value="">{t('Not set')}</option><option value="prorate">{t('part years pro-rated')}</option><option value="completed">{t('completed years only')}</option></select>{error('partial_years')}</label>
                        <fieldset className="text-sm md:col-span-3"><legend>{t('Employment types in scope')}</legend>
                            {employmentTypes.length === 0 ? <p className="text-muted-foreground">{t('No employment types on employee records yet.')}</p> :
                                <div className="flex flex-wrap gap-4 pt-1">{employmentTypes.map(type => <label key={type} className="flex items-center gap-2">
                                    <input type="checkbox" disabled={!enabled} checked={form.data.types.includes(type)} onChange={() => toggleType(type)} />{type}</label>)}</div>}
                            {error('types')}{Object.keys(errors).filter(k => k.startsWith('types.')).map(k => <span key={k} className="block text-xs text-red-600 dark:text-red-300">{errors[k]}</span>)}
                        </fieldset>
                        <Button type="submit" disabled={!enabled || form.processing}>{t('Save formula')}</Button>
                    </form>
                </CardContent>
            </Card>

            <Card><CardContent className="flex flex-wrap items-end gap-3 p-5">
                <label className="text-sm">{t('As of date')}<input className={input} type="date" value={previewDate} onChange={e => setPreviewDate(e.target.value)} aria-label={t('Preview date')} /></label>
                <Button variant="outline" disabled={!previewDate} onClick={() => window.open(route('double-entry.reports.finance.print', { report: 'gratuity-preview', as_of_date: previewDate }), '_blank')}>{t('Open the preview')}</Button>
                <p className="text-sm text-muted-foreground">{t('The preview is also in Reports, Finance Reports, Gratuity Preview (Provisional).')}</p>
            </CardContent></Card>
        </div>
    </AuthenticatedLayout>;
}
