import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Plus } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Pagination } from '@/components/ui/pagination';
import { Pill } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, Paginator, selectClass, useLocalName } from '../../../Components/hra-kit';
import DateText from '../../../Components/DateText';
import { BalanceSummary, NamePair, Notice, Section, num, useEntryLabels, useKindLabels } from '../../../Components/leave-kit';

interface Bucket { kind: string; summary: BalanceSummary; entitlement: number | null; accrual: string; available: number | null; policy_unconfirmed: boolean }
interface LedgerRow {
    id: number; bucket: string; entry_type: string; source: string | null; days: number; balance_after: number; effective_date: string | null;
    leave_id: number | null; reason: string | null; is_imported: boolean; entered_by_name: string | null; created_at: string | null;
}

interface Props {
    employee: { id: number; employee_no: string | null; name: string | null; establishment: NamePair | null };
    year: number;
    buckets: Bucket[];
    ledger: Paginator<LedgerRow>;
    filters: { bucket: string | null; year: number; per_page: number };
    options: { kinds: string[]; years: number[] };
    permissions: { adjust: boolean };
    [key: string]: unknown;
}

function AdjustDialog({ employeeId, kinds, years, year, bucket, onDone }: { employeeId: number; kinds: string[]; years: number[]; year: number; bucket: string; onDone: () => void }) {
    const { t } = useTranslation();
    const labels = useKindLabels();
    const { data, setData, post, processing, errors } = useForm({ bucket: bucket || kinds[0] || 'annual', year: String(year), entry_type: 'adjustment', days: '', reason: '' });
    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Balance entry')}</DialogTitle>
                <DialogDescription>{t('Entries are never edited. A correction is a new entry. Use a negative number to remove days.')}</DialogDescription>
            </DialogHeader>
            <form className="space-y-4" onSubmit={e => { e.preventDefault(); post(route('hra.leave.balances.adjust', employeeId), { preserveScroll: true, onSuccess: onDone }); }}>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label={t('Leave type')} required error={errors.bucket}>
                        <select className={selectClass} value={data.bucket} onChange={e => setData('bucket', e.target.value)}>
                            {kinds.map(k => <option key={k} value={k}>{labels[k] ?? k}</option>)}
                        </select>
                    </Field>
                    <Field label={t('Year')} required error={errors.year}>
                        <select className={selectClass} value={data.year} onChange={e => setData('year', e.target.value)}>
                            {years.map(y => <option key={y} value={y}>{y}</option>)}
                        </select>
                    </Field>
                    <Field label={t('Entry type')} required error={errors.entry_type} hint={data.entry_type === 'opening' ? t('An opening balance can be entered once per employee, leave type and year.') : undefined}>
                        <select className={selectClass} value={data.entry_type} onChange={e => setData('entry_type', e.target.value)}>
                            <option value="adjustment">{t('Adjustment')}</option>
                            <option value="opening">{t('Opening balance')}</option>
                        </select>
                    </Field>
                    <Field label={t('Days')} required error={errors.days}>
                        <Input type="number" step="0.5" value={data.days} onChange={e => setData('days', e.target.value)} required dir="ltr" className="text-start" />
                    </Field>
                    <Field label={t('Reason')} required error={errors.reason} className="sm:col-span-2">
                        <Textarea rows={2} value={data.reason} onChange={e => setData('reason', e.target.value)} required />
                    </Field>
                </div>
                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onDone}>{t('Cancel')}</Button>
                    <Button type="submit" disabled={processing}>{processing ? t('Saving...') : t('Save')}</Button>
                </div>
            </form>
        </DialogContent>
    );
}

export default function Show() {
    const { t } = useTranslation();
    const { employee, year, buckets, ledger, filters, options, permissions } = usePage<Props>().props;
    const name = useLocalName();
    const kinds = useKindLabels();
    const entries = useEntryLabels();
    const [adjusting, setAdjusting] = useState(false);
    useFlashMessages();

    const navigate = (extra: Record<string, unknown>) =>
        router.get(route('hra.leave.balances.show', employee.id), { bucket: filters.bucket ?? '', year, per_page: filters.per_page, ...extra }, { preserveState: true, replace: true });
    const anyUnconfirmed = buckets.some(b => b.policy_unconfirmed);
    const accrualLabel: Record<string, string> = { none: t('No accrual'), monthly: t('Monthly'), yearly: t('Yearly') };
    const sourceLabel = (s: string | null) => (s ? s.replace(/_/g, ' ') : '');

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Leave balances'), url: route('hra.leave.balances.index') }, { label: employee.name ?? '-' }]}
            pageTitle={`${t('Leave balance')} - ${employee.name ?? ''}`}
            pageActions={permissions.adjust ? <Button size="sm" onClick={() => setAdjusting(true)}><Plus className="me-2 h-4 w-4" />{t('Add balance entry')}</Button> : undefined}
        >
            <Head title={t('Leave balance')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <p className="text-sm text-muted-foreground">
                        {employee.employee_no ? `${employee.employee_no} - ` : ''}{employee.name}
                        {employee.establishment ? ` - ${name(employee.establishment.name_en, employee.establishment.name_ar)}` : ''}
                    </p>
                    <label className="flex items-center gap-2 text-sm">
                        <span className="text-muted-foreground">{t('Year')}</span>
                        <select className="h-10 rounded-md border bg-background px-3 text-sm" value={year} onChange={e => navigate({ year: e.target.value, page: 1 })}>
                            {options.years.map(y => <option key={y} value={y}>{y}</option>)}
                        </select>
                    </label>
                </div>

                {anyUnconfirmed && <Notice>{t('Policy values not confirmed. Some leave types have no entitlement set yet, so their available balance cannot be calculated.')}{' '}
                    <Link href={route('hra.leave.policies.index')} className="font-medium underline">{t('Open leave policies')}</Link></Notice>}

                <Section title={`${t('Balances')} - ${year}`}>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[640px] text-sm">
                            <thead>
                                <tr className="border-b text-xs text-muted-foreground">
                                    <th className="py-2 text-start font-medium">{t('Leave type')}</th>
                                    <th className="py-2 text-end font-medium">{t('Entitlement')}</th>
                                    <th className="py-2 text-end font-medium">{t('Opening')}</th>
                                    <th className="py-2 text-end font-medium">{t('Accrued')}</th>
                                    <th className="py-2 text-end font-medium">{t('Taken')}</th>
                                    <th className="py-2 text-end font-medium">{t('Adjusted')}</th>
                                    <th className="py-2 text-end font-medium">{t('Closing')}</th>
                                    <th className="py-2 text-end font-medium">{t('Available')}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {buckets.map(b => (
                                    <tr key={b.kind} className="cursor-pointer hover:bg-blue-50/30 dark:hover:bg-blue-950/40" onClick={() => navigate({ bucket: filters.bucket === b.kind ? '' : b.kind, page: 1 })}>
                                        <td className="py-2.5 font-medium">
                                            {kinds[b.kind] ?? b.kind}
                                            {b.accrual !== 'none' && <span className="ms-2 text-xs font-normal text-muted-foreground">{accrualLabel[b.accrual] ?? b.accrual}</span>}
                                        </td>
                                        <td className="py-2.5 text-end tabular-nums">{b.policy_unconfirmed || b.entitlement === null ? <Pill tone="amber">{t('Not set')}</Pill> : num(b.entitlement)}</td>
                                        <td className="py-2.5 text-end tabular-nums">{num(b.summary.opening)}</td>
                                        <td className="py-2.5 text-end tabular-nums">{num(b.summary.accrued)}</td>
                                        <td className="py-2.5 text-end tabular-nums">{num(b.summary.taken)}</td>
                                        <td className="py-2.5 text-end tabular-nums">{num(b.summary.adjusted)}</td>
                                        <td className={`py-2.5 text-end font-semibold tabular-nums ${b.summary.closing < 0 ? 'text-rose-600 dark:text-rose-300' : ''}`}>{num(b.summary.closing)}</td>
                                        <td className="py-2.5 text-end tabular-nums">{b.available === null ? <span className="text-slate-400">-</span> : num(b.available)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <p className="mt-2 text-xs text-muted-foreground">{t('Select a row to filter the ledger below.')}</p>
                </Section>

                <Section
                    title={filters.bucket ? `${t('Ledger')} - ${kinds[filters.bucket] ?? filters.bucket}` : t('Ledger')}
                    actions={filters.bucket ? <Button size="sm" variant="ghost" onClick={() => navigate({ bucket: '', page: 1 })}>{t('Show all types')}</Button> : undefined}
                >
                    {ledger.data.length === 0 ? <p className="text-sm text-muted-foreground">{t('No ledger entries for this selection.')}</p> : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[720px] text-sm">
                                <thead>
                                    <tr className="border-b text-xs text-muted-foreground">
                                        <th className="py-2 text-start font-medium">{t('Date')}</th>
                                        <th className="py-2 text-start font-medium">{t('Entry')}</th>
                                        <th className="py-2 text-start font-medium">{t('Leave type')}</th>
                                        <th className="py-2 text-end font-medium">{t('Days')}</th>
                                        <th className="py-2 text-end font-medium">{t('Balance after')}</th>
                                        <th className="py-2 text-start font-medium ps-4">{t('Reason')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {ledger.data.map(row => (
                                        <tr key={row.id}>
                                            <td className="py-2 tabular-nums"><DateText value={row.effective_date} /></td>
                                            <td className="py-2">
                                                {entries[row.entry_type] ?? row.entry_type}
                                                {row.is_imported && <span className="ms-1.5 text-xs text-muted-foreground">({t('imported')})</span>}
                                                {row.leave_id && <Link href={route('hra.leave.show', row.leave_id)} className="ms-1.5 text-xs text-primary hover:underline">#{row.leave_id}</Link>}
                                                {(row.source || row.entered_by_name) && <span className="block text-xs text-muted-foreground">{[sourceLabel(row.source), row.entered_by_name].filter(Boolean).join(' - ')}</span>}
                                            </td>
                                            <td className="py-2">{kinds[row.bucket] ?? row.bucket}</td>
                                            <td className={`py-2 text-end font-medium tabular-nums ${row.days < 0 ? 'text-rose-600 dark:text-rose-300' : ''}`} dir="ltr">{row.days > 0 ? `+${num(row.days)}` : num(row.days)}</td>
                                            <td className="py-2 text-end tabular-nums">{num(row.balance_after)}</td>
                                            <td className="py-2 ps-4 text-muted-foreground">{row.reason || '-'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    {ledger.total > 0 && <div className="mt-3"><Pagination data={ledger} onPageChange={page => navigate({ page })} /></div>}
                </Section>
            </div>

            <Dialog open={adjusting} onOpenChange={setAdjusting}>
                {adjusting && <AdjustDialog employeeId={employee.id} kinds={options.kinds} years={options.years} year={year} bucket={filters.bucket ?? ''} onDone={() => setAdjusting(false)} />}
            </Dialog>
        </AuthenticatedLayout>
    );
}
