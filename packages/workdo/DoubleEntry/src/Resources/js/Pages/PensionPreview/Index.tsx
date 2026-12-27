import { Head, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { CountrySelect } from '@/components/country-select';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface Settings { nationalities: string[] | null; employee_rate: number | null; employer_rate: number | null }

/** Shakir Step 5 stage S6 (PROVISIONAL): pension scope and rates for the preview. Nothing is posted, no payable, no payroll change. */
export default function Index({ enabled, settings }: { enabled: boolean; settings: Settings }) {
    const { t, i18n } = useTranslation();
    useFlashMessages();
    const form = useForm<any>({ nationalities: settings.nationalities ?? [], employee_rate: settings.employee_rate ?? '', employer_rate: settings.employer_rate ?? '' });
    const [previewDate, setPreviewDate] = useState('');
    const [picker, setPicker] = useState('');
    const errors: any = form.errors;
    const error = (key: string) => errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>;
    const input = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
    const countryName = (code: string) => { try { return new Intl.DisplayNames([i18n.resolvedLanguage || 'en'], { type: 'region' }).of(code) || code; } catch { return code; } };
    const addCode = (code: string) => { if (code && !form.data.nationalities.includes(code)) form.setData('nationalities', [...form.data.nationalities, code]); setPicker(''); };

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('Pension') }]} pageTitle={t('Pension')}>
        <Head title={t('Pension')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: this is not a Qatar legal calculation. Scope, rates and salary basis are waiting for validation by the accounts team. The settings feed only the Pension Contribution Preview report. Nothing is posted, no payable is created and payroll is not changed.')}
            </p>

            <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{enabled ? t('The pension preview is switched on.') : t('The pension preview is switched off.')}</p>
                    {!enabled && <p className="text-sm text-muted-foreground">{t('While it is off, the settings cannot be changed and the preview report is empty.')}</p>}</div>
                <Button variant={enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.pension.switch'), { enabled: !enabled }, { preserveScroll: true })}>
                    {enabled ? t('Switch off') : t('Switch on')}
                </Button>
            </CardContent></Card>

            <Card>
                <CardHeader><CardTitle>{t('Pension scope and rates')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <p className="text-sm text-muted-foreground">{t('Contribution = monthly basic salary x rate, for employees whose nationality on the employee record is in scope. Leave a field empty if it is not agreed: the preview then shows the contribution as Unknown, not 0.')}</p>
                    <form className="space-y-4" onSubmit={e => { e.preventDefault(); form.put(route('double-entry.pension.settings'), { preserveScroll: true }); }}>
                        <fieldset className="text-sm"><legend>{t('Nationalities in scope')}</legend>
                            <div className="flex flex-wrap gap-2 pt-1">
                                {form.data.nationalities.length === 0 && <span className="text-muted-foreground">{t('Not set')}</span>}
                                {form.data.nationalities.map((code: string) => <span key={code} className="flex items-center gap-1 rounded border px-2 py-1">
                                    {countryName(code)} ({code})
                                    {enabled && <button type="button" className="text-red-600" aria-label={t('Remove') + ' ' + code} onClick={() => form.setData('nationalities', form.data.nationalities.filter((x: string) => x !== code))}>×</button>}
                                </span>)}
                            </div>
                            {enabled && <div className="mt-2 max-w-sm"><CountrySelect id="pension_nationality" value={picker} onChange={(country) => addCode(country.code)} /></div>}
                            {error('nationalities')}{Object.keys(errors).filter(k => k.startsWith('nationalities.')).map(k => <span key={k} className="block text-xs text-red-600 dark:text-red-300">{errors[k]}</span>)}
                        </fieldset>
                        <div className="grid gap-3 md:grid-cols-3 md:items-end">
                            <label className="text-sm">{t('Employee rate (%)')}<input className={input} type="number" step="0.0001" min="0" max="100" disabled={!enabled} aria-label={t('Employee rate (%)')}
                                value={form.data.employee_rate} onChange={e => form.setData('employee_rate', e.target.value)} />{error('employee_rate')}</label>
                            <label className="text-sm">{t('Employer rate (%)')}<input className={input} type="number" step="0.0001" min="0" max="100" disabled={!enabled} aria-label={t('Employer rate (%)')}
                                value={form.data.employer_rate} onChange={e => form.setData('employer_rate', e.target.value)} />{error('employer_rate')}</label>
                            <Button type="submit" disabled={!enabled || form.processing}>{t('Save settings')}</Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            <Card><CardContent className="flex flex-wrap items-end gap-3 p-5">
                <label className="text-sm">{t('As of date')}<input className={input} type="date" value={previewDate} onChange={e => setPreviewDate(e.target.value)} aria-label={t('Preview date')} /></label>
                <Button variant="outline" disabled={!previewDate} onClick={() => window.open(route('double-entry.reports.finance.print', { report: 'pension-preview', as_of_date: previewDate }), '_blank')}>{t('Open the preview')}</Button>
                <p className="text-sm text-muted-foreground">{t('The preview is also in Reports, Finance Reports, Pension Contribution Preview (Provisional).')}</p>
            </CardContent></Card>
        </div>
    </AuthenticatedLayout>;
}
