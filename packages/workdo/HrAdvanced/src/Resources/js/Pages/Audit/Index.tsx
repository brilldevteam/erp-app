import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowRight, ArrowLeft, ScrollText, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, IconTile, ListToolbar, TableCard, TableRow } from '@/components/list-kit';
import { Paginator } from '../../Components/hra-kit';

interface LogRow {
    id: number;
    employee_id: number | null;
    employee_label: string | null;
    record: string;
    record_id: number | null;
    field: string;
    field_label?: string | null;
    record_label?: string | null;
    old_value: string | null;
    new_value: string | null;
    changed_by: number | null;
    changed_by_name: string | null;
    ip: string | null;
    created_at: string;
}

interface Props {
    logs: Paginator<LogRow>;
    filters: { employee_id: string | number | null; date_from: string | null; date_to: string | null; field: string | null; per_page: number };
    employee: { id: number; employee_no: string | null; name: string | null } | null;
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[150px_minmax(0,1fr)_minmax(0,1fr)_minmax(0,2fr)_minmax(0,1fr)]';

export default function Index() {
    const { t, i18n } = useTranslation();
    const { logs, filters, employee } = usePage<Props>().props;
    const Arrow = i18n.language?.startsWith('ar') ? ArrowLeft : ArrowRight;
    const [field, setField] = useState(filters.field ?? '');
    const [from, setFrom] = useState(filters.date_from ?? '');
    const [to, setTo] = useState(filters.date_to ?? '');
    const [showFilters, setShowFilters] = useState(Boolean(filters.date_from || filters.date_to));

    const current = { employee_id: filters.employee_id ?? '', date_from: filters.date_from ?? '', date_to: filters.date_to ?? '', field: filters.field ?? '', per_page: filters.per_page };
    const navigate = (extra: Record<string, unknown>) =>
        router.get(route('hra.audit.index'), { ...current, ...extra }, { preserveState: true, replace: true });
    const apply = () => navigate({ field: field.trim(), date_from: from, date_to: to, page: 1 });
    const clearAll = () => { setField(''); setFrom(''); setTo(''); router.get(route('hra.audit.index'), { per_page: filters.per_page }, { replace: true }); };
    const filterCount = (filters.date_from ? 1 : 0) + (filters.date_to ? 1 : 0);
    const hasAny = Boolean(filters.employee_id || filters.field || filterCount);

    const value = (v: string | null) => v === null || v === '' ? <span className="text-slate-400">{t('(empty)')}</span> : <bdi className="break-words">{v}</bdi>;

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('HR Advanced') }, { label: t('HR Audit Log') }]} pageTitle={t('HR Audit Log')}>
            <Head title={t('HR Audit Log')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <p className="text-sm text-muted-foreground">{t('Every change to an employee record: who changed what, when, and the old and new values. Sensitive values such as ID numbers, IBAN and salary are always shown masked.')}</p>
                <ListToolbar
                    searchValue={field}
                    onSearchChange={setField}
                    onSubmit={apply}
                    searchPlaceholder={t('Filter by field name, for example iban or expiry_date')}
                    filterCount={filterCount}
                    showFilters={showFilters}
                    onToggleFilters={() => setShowFilters(v => !v)}
                    leading={employee ? (
                        <span className="inline-flex items-center gap-2 rounded-full border bg-slate-50 dark:bg-white/5 py-1 ps-3 pe-1 text-sm">
                            <span>{employee.employee_no ? `${employee.employee_no} - ` : ''}{employee.name}</span>
                            <button type="button" className="rounded-full p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Show all employees')} onClick={() => navigate({ employee_id: '', page: 1 })}>
                                <X className="h-3.5 w-3.5" />
                            </button>
                        </span>
                    ) : undefined}
                    actions={<Button className="h-10 rounded-lg" onClick={apply}>{t('Apply')}</Button>}
                    filtersClassName="sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto]"
                    filters={<>
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('From date')}</span>
                            <Input type="date" value={from} onChange={e => setFrom(e.target.value)} /></label>
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('To date')}</span>
                            <Input type="date" value={to} onChange={e => setTo(e.target.value)} /></label>
                        <Button variant="ghost" className="self-end text-muted-foreground" disabled={!hasAny} onClick={clearAll}>{t('Clear filters')}</Button>
                    </>}
                />
                <TableCard
                    gridClass={GRID}
                    headers={[{ label: t('When') }, { label: t('Employee') }, { label: t('Field') }, { label: t('Change') }, { label: t('Changed by') }]}
                    isEmpty={!logs.data.length}
                    empty={<EmptyList icon={ScrollText} title={t('No changes found')} description={hasAny ? t('Adjust your search or filters.') : t('Changes to employee records will be listed here.')} />}
                    footer={logs.total > 0 ? <Pagination data={logs} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {logs.data.map(row => (
                        <TableRow key={row.id} gridClass={GRID}>
                            <p className="text-sm tabular-nums" dir="ltr">{row.created_at}</p>
                            <div className="flex min-w-0 items-center gap-2.5">
                                <IconTile icon={ScrollText} tone="slate" />
                                <div className="min-w-0 text-sm">
                                    {row.employee_id
                                        ? <button type="button" className="truncate text-start font-medium hover:text-primary" onClick={() => navigate({ employee_id: row.employee_id, page: 1 })}>{row.employee_label || `#${row.employee_id}`}</button>
                                        : <span className="text-slate-400">-</span>}
                                    <p className="truncate text-xs text-muted-foreground">{row.record_label || row.record}</p>
                                </div>
                            </div>
                            <p className="text-sm font-medium" title={row.field}>{row.field_label || row.field}</p>
                            <div className="flex min-w-0 flex-wrap items-center gap-2 text-sm">
                                <span className="rounded-md bg-rose-50 dark:bg-rose-950/40 px-2 py-0.5 text-rose-700 dark:text-rose-300">{value(row.old_value)}</span>
                                <Arrow className="h-4 w-4 shrink-0 text-muted-foreground" />
                                <span className="rounded-md bg-emerald-50 dark:bg-emerald-950/40 px-2 py-0.5 text-emerald-700 dark:text-emerald-300">{value(row.new_value)}</span>
                            </div>
                            <div className="min-w-0 text-sm">
                                <p className="truncate">{row.changed_by_name || <span className="text-slate-400">-</span>}</p>
                                {row.ip && <p className="truncate text-xs text-muted-foreground" dir="ltr">{row.ip}</p>}
                            </div>
                        </TableRow>
                    ))}
                </TableCard>
            </div>
        </AuthenticatedLayout>
    );
}
