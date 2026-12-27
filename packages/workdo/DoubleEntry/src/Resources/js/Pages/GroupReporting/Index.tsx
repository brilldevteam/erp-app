import { Head, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface Company { id: number; name: string; currency: string | null; own: boolean; selected: boolean }
interface Grant { id: number; company: string; notes: string | null; granted_at: string | null; revoked_at: string | null }

/** Shakir Step 5 stage S10 (PROVISIONAL): read-only group report across selected companies. No eliminations, no journals. */
export default function Index({ enabled, homeCurrency, companies, droppedSelection, canShare, grants }: {
    enabled: boolean; homeCurrency: string | null; companies: Company[]; droppedSelection: number; canShare: boolean; grants: Grant[];
}) {
    const { t } = useTranslation();
    useFlashMessages();
    const [chosen, setChosen] = useState<number[]>(companies.filter(c => c.selected).map(c => c.id));
    const [from, setFrom] = useState('');
    const [to, setTo] = useState('');
    const selection = useForm<any>({ companies: [] });
    const grant = useForm<any>({ email: '', company_name: '', notes: '' });
    const input = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
    const errors: any = { ...selection.errors, ...grant.errors };
    const error = (key: string) => errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>;
    const toggle = (id: number) => setChosen(c => c.includes(id) ? c.filter(x => x !== id) : [...c, id]);
    const save = () => { selection.transform(() => ({ companies: chosen })); selection.put(route('double-entry.group-reporting.companies'), { preserveScroll: true }); };

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('Group Reporting') }]} pageTitle={t('Group Reporting')}>
        <Head title={t('Group Reporting')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: a read-only group report that shows each selected company\'s figures side by side with a combined column. Nothing is eliminated or posted and no company\'s books change. The group rules are waiting for approval by the accounts team.')}
            </p>

            <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{enabled ? t('Group reporting is switched on.') : t('Group reporting is switched off.')}</p>
                    {!enabled && <p className="text-sm text-muted-foreground">{t('While it is off, companies cannot be selected, access cannot be granted and the report is empty.')}</p>}
                    {error('enabled')}</div>
                <Button variant={enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.group-reporting.switch'), { enabled: !enabled }, { preserveScroll: true })}>
                    {enabled ? t('Switch off') : t('Switch on')}
                </Button>
            </CardContent></Card>

            <Card><CardHeader><CardTitle>{t('Companies in the group report')}</CardTitle></CardHeader>
                <CardContent className="space-y-3">
                    <p className="text-sm text-muted-foreground">{t('Only this company and companies that have granted this company access are listed. The combined column adds only companies whose base currency is {{currency}}.', { currency: homeCurrency ?? t('currency not set') })}</p>
                    {droppedSelection > 0 && <p className="text-sm text-red-600 dark:text-red-300">{t('{{count}} selected company(ies) no longer share their figures and are left out.', { count: droppedSelection })}</p>}
                    <ul className="space-y-1">
                        {companies.map(c => <li key={c.id}>
                            <label className="flex items-center gap-2 text-sm">
                                <input type="checkbox" checked={chosen.includes(c.id)} disabled={!enabled} onChange={() => toggle(c.id)} aria-label={c.name} />
                                <span>{c.name}{c.own ? ` (${t('this company')})` : ''}</span>
                                <span className={c.currency && c.currency === homeCurrency ? 'text-muted-foreground' : 'text-amber-700 dark:text-amber-300'}>
                                    {c.currency ?? t('currency not set')}{c.currency !== homeCurrency ? ` - ${t('not added to the combined column')}` : ''}
                                </span>
                            </label></li>)}
                    </ul>
                    {error('companies')}
                    <Button disabled={!enabled || selection.processing} onClick={save}>{t('Save companies')}</Button>
                </CardContent></Card>

            <Card><CardContent className="flex flex-wrap items-end gap-3 p-5">
                <label className="text-sm">{t('From')}<input className={input} type="date" value={from} onChange={e => setFrom(e.target.value)} aria-label={t('From')} /></label>
                <label className="text-sm">{t('To')}<input className={input} type="date" value={to} onChange={e => setTo(e.target.value)} aria-label={t('To')} /></label>
                <Button variant="outline" disabled={!from || !to} onClick={() => window.open(route('double-entry.reports.finance.print', { report: 'group-report-preview', from_date: from, to_date: to }), '_blank')}>{t('Open the preview')}</Button>
                <p className="text-sm text-muted-foreground">{t('The preview is also in Reports, Finance Reports, Group Report by Company (Provisional).')}</p>
            </CardContent></Card>

            <Card><CardHeader><CardTitle>{t('Share our figures')}</CardTitle></CardHeader>
                <CardContent className="space-y-3">
                    <p className="text-sm text-muted-foreground">{t('Another company can include this company\'s figures only after access is granted here. Revoking removes them from its report at once.')}</p>
                    {!canShare && <p className="text-sm text-muted-foreground">{t('Only a user with the right to share figures (normally the company owner) can grant or revoke access.')}</p>}
                    {canShare && <form className="grid gap-3 md:grid-cols-4" onSubmit={e => { e.preventDefault(); grant.post(route('double-entry.group-reporting.grants.store'), { preserveScroll: true, onSuccess: () => grant.reset() }); }}>
                        <label className="text-sm">{t('Log-in email of the other company')}<input className={input} type="email" value={grant.data.email} onChange={e => grant.setData('email', e.target.value)} disabled={!enabled} aria-label={t('Log-in email of the other company')} />{error('email')}</label>
                        <label className="text-sm">{t('Company name of the other company, exactly')}<input className={input} value={grant.data.company_name} onChange={e => grant.setData('company_name', e.target.value)} disabled={!enabled} aria-label={t('Company name of the other company, exactly')} /></label>
                        <label className="text-sm">{t('Notes')}<input className={input} value={grant.data.notes} onChange={e => grant.setData('notes', e.target.value)} disabled={!enabled} aria-label={t('Notes')} /></label>
                        <div className="flex items-end"><Button type="submit" disabled={!enabled || grant.processing}>{t('Grant access')}</Button></div>
                    </form>}
                    {grants.length === 0 ? <p className="text-sm text-muted-foreground">{t('This company does not share its figures with any company.')}</p>
                        : <table className="w-full text-sm"><thead><tr className="text-start"><th className="text-start">{t('Company')}</th><th className="text-start">{t('Granted')}</th><th className="text-start">{t('Status')}</th><th className="text-start">{t('Notes')}</th><th /></tr></thead>
                            <tbody>{grants.map(g => <tr key={g.id} className="border-t">
                                <td>{g.company}</td><td>{g.granted_at}</td>
                                <td>{g.revoked_at ? t('Revoked on {{date}}', { date: g.revoked_at }) : t('Active')}</td><td>{g.notes}</td>
                                <td className="text-end">{!g.revoked_at && canShare && <Button size="sm" variant="outline" onClick={() => router.post(route('double-entry.group-reporting.grants.revoke', g.id), {}, { preserveScroll: true })}>{t('Revoke')}</Button>}</td>
                            </tr>)}</tbody></table>}
                </CardContent></Card>
        </div>
    </AuthenticatedLayout>;
}
