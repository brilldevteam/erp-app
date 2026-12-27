import { Head, Link, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface BudgetRow { id: number; name: string; kind: string; source: string | null; year: string; status: string; approved_by: string | null; lines: number }
interface Legacy { id: number; label: string }

/** Finance phase 2, Planning B1a (Shakir #47): list of GL budgets and forecasts. */
export default function Index({ budgets, legacy, canApprove }: { budgets: BudgetRow[]; legacy: Legacy[]; canApprove: boolean }) {
    const { t } = useTranslation();
    useFlashMessages();
    const form = useForm({ name: '', fiscal_year_start: `${new Date().getFullYear()}-01`, copy_actuals: false });
    const [legacyId, setLegacyId] = useState('');
    const statusLabel = (s: string) => s === 'approved' ? t('Approved') : s === 'archived' ? t('Archived') : t('Draft');

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Accounting') }, { label: t('Budgets') }]} pageTitle={t('Budgets')}>
        <Head title={t('Budgets')} />
        <div className="space-y-6">
            <p className="text-sm text-muted-foreground">
                {t('Budget each GL account month by month, optionally per cost centre. A budget stays a draft until a second person approves it. Only approved budgets appear in the Budget vs Actual report in Finance Reports. Nothing is posted.')}
            </p>

            <Card>
                <CardHeader><CardTitle>{t('New budget')}</CardTitle></CardHeader>
                <CardContent>
                    <form className="flex flex-wrap items-end gap-3" onSubmit={e => { e.preventDefault(); form.post(route('double-entry.budgets.store')); }}>
                        <label className="text-sm">{t('Name')}
                            <input className="mt-1 block h-9 w-64 rounded-md border bg-background px-3 text-sm" value={form.data.name} maxLength={120}
                                onChange={e => form.setData('name', e.target.value)} />
                            {form.errors.name && <span className="block text-xs text-red-600 dark:text-red-300">{form.errors.name}</span>}
                        </label>
                        <label className="text-sm">{t('First month')}
                            <input type="month" className="mt-1 block h-9 rounded-md border bg-background px-3 text-sm" value={form.data.fiscal_year_start}
                                onChange={e => form.setData('fiscal_year_start', e.target.value)} />
                            {form.errors.fiscal_year_start && <span className="block text-xs text-red-600 dark:text-red-300">{form.errors.fiscal_year_start}</span>}
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={form.data.copy_actuals} onChange={e => form.setData('copy_actuals', e.target.checked)} />
                            {t("Start from last year's actuals")}
                        </label>
                        <Button type="submit" disabled={form.processing}>{t('Create')}</Button>
                    </form>
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle>{t('Budgets and forecasts')}</CardTitle></CardHeader>
                <CardContent>
                    {budgets.length === 0 ? <p className="text-sm text-muted-foreground">{t('No budgets yet.')}</p> :
                        <table className="w-full text-sm">
                            <thead><tr className="border-b text-muted-foreground">
                                <th className="py-2 text-start">{t('Name')}</th><th className="py-2 text-start">{t('Type')}</th>
                                <th className="py-2 text-start">{t('Year')}</th><th className="py-2 text-start">{t('Status')}</th>
                                <th className="py-2 text-end">{t('Lines')}</th><th className="py-2"></th>
                            </tr></thead>
                            <tbody>{budgets.map(b => <tr key={b.id} className="border-b">
                                <td className="py-2"><Link className="text-primary hover:underline" href={route('double-entry.budgets.edit', b.id)}>{b.name}</Link>
                                    {b.source && <span className="block text-xs text-muted-foreground">{t('Copy of {{name}}', { name: b.source })}</span>}</td>
                                <td className="py-2">{b.kind === 'forecast' ? t('Forecast') : t('Budget')}</td>
                                <td className="py-2">{b.year}</td>
                                <td className="py-2">{statusLabel(b.status)}{b.approved_by && <span className="block text-xs text-muted-foreground">{t('Approved by {{name}}', { name: b.approved_by })}</span>}</td>
                                <td className="py-2 text-end">{b.lines}</td>
                                <td className="py-2 text-end"><Link className="text-primary hover:underline" href={route('double-entry.budgets.edit', b.id)}>{b.status === 'draft' ? t('Edit') : t('View')}</Link></td>
                            </tr>)}</tbody>
                        </table>}
                    {!canApprove && <p className="mt-3 text-xs text-muted-foreground">{t('You can prepare budgets. Someone with the approve right must approve them.')}</p>}
                </CardContent>
            </Card>

            {legacy.length > 0 && <Card>
                <CardHeader><CardTitle>{t('Copy from Budget Planner')}</CardTitle></CardHeader>
                <CardContent className="space-y-2">
                    <p className="text-sm text-muted-foreground">{t('Budgets in the older Budget Planner add-on have one total per account for the whole period. Copying spreads each total evenly over the months into a new draft. The Budget Planner budget is not changed.')}</p>
                    <div className="flex gap-2">
                        <select className="h-9 w-96 rounded-md border bg-background px-2 text-sm" value={legacyId} onChange={e => setLegacyId(e.target.value)} aria-label={t('Budget Planner budget')}>
                            <option value="">{t('Choose a Budget Planner budget')}</option>
                            {legacy.map(l => <option key={l.id} value={l.id}>{l.label}</option>)}
                        </select>
                        <Button variant="outline" disabled={!legacyId} onClick={() => router.post(route('double-entry.budgets.copy-legacy'), { legacy_budget_id: Number(legacyId) })}>{t('Copy to new draft')}</Button>
                    </div>
                </CardContent>
            </Card>}
        </div>
    </AuthenticatedLayout>;
}
