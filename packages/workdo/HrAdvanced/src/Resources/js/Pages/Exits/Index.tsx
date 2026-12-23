import { useEffect, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Download, Eye, FileSpreadsheet, LogOut, Plus, Upload, UserX } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, FilterSelect, IconTile, ListToolbar, Pill, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Opt, Paginator, useLiveSearch, useLocalName } from '../../Components/hra-kit';
import DateText from '../../Components/DateText';
import { SummaryCard } from '../../Components/leave-kit';
import { ExitEmployeeOpt, ExitStatusPill, SettlementStatusPill, exitTone, useExitStatusLabels, useExitTypeLabels } from '../../Components/exit-kit';
import ExitImportDialog, { type ExitImportFlash } from '../../Components/ExitImportDialog';
import AbscondedDialog from '../../Components/AbscondedDialog';

interface CaseRow {
    id: number;
    employee_id: number;
    employee_no: string | null;
    employee_name: string | null;
    exit_type: string;
    status: string;
    final_status: string | null;
    residence_outcome: string | null;
    request_date: string;
    last_working_day: string;
    establishment_id: number | null;
    establishment_name: string | null;
    open_tasks: number;
    total_tasks: number;
    overdue_tasks: number;
    settlement_status: string | null;
    is_absconded: boolean;
}

interface Props {
    rows: Paginator<CaseRow>;
    filters: { status: string; type: string; establishment_id: number | null; overdue: boolean; q: string | null; date_from: string | null; date_to: string | null; per_page: number };
    counts: { open: number; draft: number; in_approval: number; clearance: number; settlement: number; closed: number; cancelled: number; overdue_tasks: number };
    options: { statuses: string[]; types: string[]; establishments: Opt[]; employees: ExitEmployeeOpt[] };
    import_report: ExitImportFlash | null;
    permissions: { manage: boolean; view_settlements: boolean; export: boolean; import: boolean };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_110px_130px_minmax(0,1fr)_130px_60px]';

export default function Index() {
    const { t } = useTranslation();
    const page = usePage<Props>();
    const { rows, filters, counts, options, permissions, import_report } = page.props;
    const query = new URLSearchParams(page.url.split('?')[1] ?? '');
    const sort = query.get('sort') || 'last_working_day';
    const direction = query.get('direction') === 'asc' ? 'asc' : 'desc';
    const name = useLocalName();
    const statuses = useExitStatusLabels();
    const types = useExitTypeLabels();
    const [importing, setImporting] = useState(false);
    const [absconded, setAbsconded] = useState(false);
    useFlashMessages();
    // The import report comes back as a page prop after each check: keep the dialog open to show it.
    useEffect(() => { if (import_report) setImporting(true); }, [import_report]);

    const hasAdvanced = Boolean(filters.type || filters.establishment_id || filters.date_from || filters.date_to);
    const [showFilters, setShowFilters] = useState(hasAdvanced);

    const current = {
        status: filters.status ?? '', type: filters.type ?? '', establishment_id: filters.establishment_id ?? '', overdue: filters.overdue ? 1 : '',
        q: filters.q ?? '', date_from: filters.date_from ?? '', date_to: filters.date_to ?? '', per_page: filters.per_page, sort, direction,
    };
    const { q, setQ, searching } = useLiveSearch('hra.exits.index', current, ['rows', 'filters', 'counts']);
    const navigate = (extra: Record<string, unknown>) =>
        router.get(route('hra.exits.index'), { ...current, q: q.trim(), ...extra }, { preserveState: true, replace: true });

    const statusTabs = [{ value: '', label: t('All') }, ...options.statuses.map(s => ({ value: s, label: statuses[s] ?? s }))];
    const filterCount = [filters.type, filters.establishment_id, filters.date_from, filters.date_to].filter(Boolean).length;
    const exportQuery = (format: 'csv' | 'xlsx') => route('hra.exits.export', Object.fromEntries(Object.entries({ ...current, q: filters.q ?? '', format }).filter(([key, value]) => value !== '' && value !== null && key !== 'per_page')));

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Exit cases') }]}
            pageTitle={t('Exit cases')}
            pageActions={
                <div className="flex max-w-[calc(100vw-2rem)] flex-col items-stretch gap-2 sm:flex-row sm:flex-wrap sm:justify-end">
                    {permissions.import && <Button size="sm" variant="outline" onClick={() => setImporting(true)}><Upload className="me-2 h-4 w-4" />{t('Import ex-staff')}</Button>}
                    {permissions.manage && <Button size="sm" variant="outline" className="text-destructive hover:text-destructive" onClick={() => setAbsconded(true)}><UserX className="me-2 h-4 w-4" />{t('Mark as absconded')}</Button>}
                    {permissions.manage && <Button size="sm" asChild><Link href={route('hra.exits.create')}><Plus className="me-2 h-4 w-4" />{t('New exit case')}</Link></Button>}
                </div>
            }
        >
            <Head title={t('Exit cases')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
                    <SummaryCard label={t('Open cases')} value={<bdi dir="ltr">{counts.open}</bdi>} tone="blue" />
                    <SummaryCard label={t('In approval')} value={<bdi dir="ltr">{counts.in_approval}</bdi>} tone="amber" active={filters.status === 'in_approval'} onClick={() => navigate({ status: 'in_approval', page: 1 })} />
                    <SummaryCard label={t('Clearance')} value={<bdi dir="ltr">{counts.clearance}</bdi>} tone="blue" active={filters.status === 'clearance'} onClick={() => navigate({ status: 'clearance', page: 1 })} />
                    <SummaryCard label={t('Settlement')} value={<bdi dir="ltr">{counts.settlement}</bdi>} tone="blue" active={filters.status === 'settlement'} onClick={() => navigate({ status: 'settlement', page: 1 })} />
                    <SummaryCard label={t('Closed')} value={<bdi dir="ltr">{counts.closed}</bdi>} tone="emerald" active={filters.status === 'closed'} onClick={() => navigate({ status: 'closed', page: 1 })} />
                    <SummaryCard label={t('Overdue tasks')} value={<bdi dir="ltr">{counts.overdue_tasks}</bdi>} tone={counts.overdue_tasks > 0 ? 'rose' : 'slate'} active={filters.overdue} onClick={() => navigate({ overdue: filters.overdue ? '' : 1, page: 1 })} />
                </div>

                <ListToolbar
                    searchValue={q}
                    onSearchChange={setQ}
                    onSubmit={() => navigate({ page: 1 })}
                    searching={searching}
                    searchPlaceholder={t('Search by employee name or number')}
                    sorts={[['last_working_day', 'Last working day'], ['request_date', 'Request date'], ['status', 'Status'], ['exit_type', 'Exit type']]}
                    sort={sort}
                    direction={direction}
                    onSort={value => navigate({ sort: value, page: 1 })}
                    onDirection={() => navigate({ direction: direction === 'desc' ? 'asc' : 'desc', page: 1 })}
                    tabs={statusTabs}
                    activeTab={filters.status ?? ''}
                    onTab={value => navigate({ status: value, page: 1 })}
                    tabsLabel={t('Case status')}
                    filterCount={filterCount}
                    showFilters={showFilters}
                    onToggleFilters={() => setShowFilters(v => !v)}
                    filtersClassName="sm:grid-cols-2 lg:grid-cols-4"
                    actions={permissions.export ? (
                        <>
                            <Button variant="outline" asChild className="h-10"><a href={exportQuery('csv')}><Download className="me-2 h-4 w-4" />{t('CSV')}</a></Button>
                            <Button variant="outline" asChild className="h-10"><a href={exportQuery('xlsx')}><FileSpreadsheet className="me-2 h-4 w-4" />{t('Excel')}</a></Button>
                        </>
                    ) : undefined}
                    filters={<>
                        <FilterSelect label={t('Exit type')} value={filters.type ?? ''} anyLabel={t('Any exit type')}
                            options={options.types.map(v => [v, types[v] ?? v] as [string, string])} onChange={v => navigate({ type: v, page: 1 })} />
                        <FilterSelect label={t('Establishment')} value={String(filters.establishment_id ?? '')} anyLabel={t('Any establishment')}
                            options={options.establishments.map(e => [String(e.id), name(e.name_en, e.name_ar)] as [string, string])} onChange={v => navigate({ establishment_id: v, page: 1 })} />
                        <label className="space-y-1.5">
                            <span className="text-xs font-medium text-muted-foreground">{t('Last working day from')}</span>
                            <Input type="date" className="h-10" value={filters.date_from ?? ''} onChange={e => navigate({ date_from: e.target.value, page: 1 })} />
                        </label>
                        <label className="space-y-1.5">
                            <span className="text-xs font-medium text-muted-foreground">{t('Last working day to')}</span>
                            <Input type="date" className="h-10" value={filters.date_to ?? ''} onChange={e => navigate({ date_to: e.target.value, page: 1 })} />
                        </label>
                        <Button variant="ghost" className="self-end text-muted-foreground" disabled={!filterCount && !filters.overdue}
                            onClick={() => navigate({ type: '', establishment_id: '', date_from: '', date_to: '', overdue: '', page: 1 })}>{t('Clear filters')}</Button>
                    </>}
                />

                <TableCard
                    gridClass={GRID}
                    headers={[
                        { label: t('Employee') }, { label: t('Exit type') }, { label: t('Last working day') }, { label: t('Status') },
                        { label: t('Clearance tasks') }, { label: t('Settlement') }, { label: '' },
                    ]}
                    isEmpty={!rows.data.length}
                    empty={<EmptyList icon={LogOut} title={t('No exit cases found')} description={q || filters.status || filters.overdue || filterCount ? t('Adjust your search or filters.') : t('Exit cases appear here when an employee resigns, is terminated or leaves.')} />}
                    footer={rows.total > 0 ? <Pagination data={rows} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {rows.data.map(row => (
                        <TableRow key={row.id} gridClass={GRID} onClick={() => router.visit(route('hra.exits.show', row.id))}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={row.is_absconded ? UserX : LogOut} tone={row.is_absconded ? 'rose' : exitTone(row.status)} />
                                <RowTitle
                                    title={row.employee_name || '-'}
                                    subtitle={[row.employee_no, row.establishment_name].filter(Boolean).join(' - ') || undefined}
                                />
                            </div>
                            <p className="flex justify-between gap-2 text-sm xl:block"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Exit type')}</span><span className="min-w-0 break-words">{types[row.exit_type] ?? row.exit_type}</span></p>
                            <p className="flex justify-between gap-2 text-sm tabular-nums xl:block"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Last working day')}</span><DateText value={row.last_working_day} /></p>
                            <div className="flex flex-wrap items-center gap-1.5"><ExitStatusPill status={row.status} />{row.is_absconded && <Pill tone="rose">{t('Absconded')}</Pill>}</div>
                            <div className="flex flex-wrap items-center justify-between gap-1.5 xl:justify-start">
                                <span className="text-sm text-slate-500 dark:text-slate-400 xl:hidden">{t('Clearance tasks')}</span>
                                <span className="flex flex-wrap items-center gap-1.5">
                                    <strong className="font-semibold tabular-nums"><bdi dir="ltr">{row.total_tasks - row.open_tasks}/{row.total_tasks}</bdi></strong>
                                    <span className="text-xs text-muted-foreground">{t('done')}</span>
                                    {row.overdue_tasks > 0 && <Pill tone="rose">{t('Overdue')} <bdi dir="ltr">{row.overdue_tasks}</bdi></Pill>}
                                </span>
                            </div>
                            <div className="flex items-center justify-between gap-2 xl:justify-start">
                                <span className="text-sm text-slate-500 dark:text-slate-400 xl:hidden">{t('Settlement')}</span>
                                {row.settlement_status ? <SettlementStatusPill status={row.settlement_status} /> : <span className="text-sm text-slate-400">-</span>}
                            </div>
                            <RowActions>
                                <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View')} asChild>
                                    <Link href={route('hra.exits.show', row.id)}><Eye className="h-4 w-4" /></Link>
                                </Button>
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>

            {permissions.import && <ExitImportDialog open={importing} onOpenChange={setImporting} flash={import_report} />}
            {absconded && <AbscondedDialog employees={options.employees} onClose={() => setAbsconded(false)} />}
        </AuthenticatedLayout>
    );
}
