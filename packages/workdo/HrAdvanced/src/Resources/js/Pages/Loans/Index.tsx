import { useEffect, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Download, Eye, FileSpreadsheet, Upload, Wallet } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, FilterSelect, IconTile, ListToolbar, Metric, Pill, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Opt, Paginator, useLiveSearch, useLocalName } from '../../Components/hra-kit';
import DateText from '../../Components/DateText';
import { NamePair, PersonOpt, SummaryCard } from '../../Components/leave-kit';
import { LoanProgress, LoanStatusPill, Money, loanTone, monthOf, useLoanStatusLabels } from '../../Components/loan-kit';
import LoanImportDialog, { type LoanImportReport } from '../../Components/LoanImportDialog';

interface LoanRow {
    id: number;
    employee_id: number;
    employee_no: string | null;
    name: string | null;
    establishment: NamePair | null;
    approved_amount: number;
    monthly_instalment: number;
    instalment_count: number;
    paid_count: number;
    start_month: string;
    approved_on: string | null;
    balance: number;
    status: string;
    is_imported: boolean;
    form: { id: number; number: string } | null;
}

interface Props {
    rows: Paginator<LoanRow>;
    filters: { status: string | null; q: string | null; employee_id: number | null; establishment_id: number | null; per_page: number; sort: string; direction: 'asc' | 'desc' };
    summary: { open_count: number; open_balance: number; arrears_count: number; closed_count: number; imported_count: number };
    options: { statuses: string[]; establishments: Opt[]; employees: PersonOpt[] };
    permissions: { manage: boolean; approve_adjustments: boolean; export: boolean; import: boolean; manage_settings: boolean; view_forms: boolean };
    import_report: LoanImportReport | null;
    import_mode: 'dry_run' | 'import' | null;
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.5fr)_120px_110px_minmax(0,1.1fr)_90px_140px_60px]';

export default function Index() {
    const { t } = useTranslation();
    const { rows, filters, summary, options, permissions, import_report, import_mode } = usePage<Props>().props;
    const name = useLocalName();
    const statuses = useLoanStatusLabels();
    const [importing, setImporting] = useState(false);
    useFlashMessages();
    // The import report comes back as page props after each check: keep the dialog open to show it.
    useEffect(() => { if (import_report && import_mode) setImporting(true); }, [import_report, import_mode]);

    const sort = filters.sort || 'created_at';
    const direction = filters.direction === 'asc' ? 'asc' : 'desc';
    const hasAdvanced = Boolean(filters.employee_id || filters.establishment_id);
    const [showFilters, setShowFilters] = useState(hasAdvanced);

    const current = {
        status: filters.status ?? '', employee_id: filters.employee_id ?? '', establishment_id: filters.establishment_id ?? '',
        q: filters.q ?? '', per_page: filters.per_page, sort, direction,
    };
    const { q, setQ, searching } = useLiveSearch('hra.loans.index', current, ['rows', 'filters', 'summary']);
    const navigate = (extra: Record<string, unknown>) =>
        router.get(route('hra.loans.index'), { ...current, q: q.trim(), ...extra }, { preserveState: true, replace: true });

    const statusTabs = [{ value: '', label: t('All') }, ...options.statuses.map(s => ({ value: s, label: statuses[s] ?? s }))];
    const filterCount = [filters.employee_id, filters.establishment_id].filter(Boolean).length;
    const exportQuery = (format: 'csv' | 'xlsx') => route('hra.loans.export', Object.fromEntries(Object.entries({ ...current, q: filters.q ?? '', format }).filter(([key, value]) => value !== '' && value !== null && key !== 'per_page')));

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Loans') }]}
            pageTitle={t('Loans')}
            pageActions={
                <div className="flex max-w-[calc(100vw-2rem)] flex-col items-stretch gap-2 sm:flex-row sm:flex-wrap sm:justify-end">
                    {permissions.import && <Button size="sm" variant="outline" onClick={() => setImporting(true)}><Upload className="me-2 h-4 w-4" />{t('Import loans')}</Button>}
                    {permissions.manage_settings && <Button size="sm" variant="outline" asChild><Link href={route('hra.money-settings.index')}>{t('Loan and settlement settings')}</Link></Button>}
                </div>
            }
        >
            <Head title={t('Loans')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
                    <SummaryCard label={t('Open loans')} value={<bdi dir="ltr">{summary.open_count}</bdi>} tone="blue" active={filters.status === 'active'} onClick={() => navigate({ status: 'active', page: 1 })} />
                    <SummaryCard label={t('Open balance')} value={<Money value={summary.open_balance} />} />
                    <SummaryCard label={t('In arrears')} value={<bdi dir="ltr">{summary.arrears_count}</bdi>} tone="rose" />
                    <SummaryCard label={t('Closed loans')} value={<bdi dir="ltr">{summary.closed_count}</bdi>} tone="emerald" active={filters.status === 'closed'} onClick={() => navigate({ status: 'closed', page: 1 })} />
                    <SummaryCard label={t('Imported loans')} value={<bdi dir="ltr">{summary.imported_count}</bdi>} tone="amber" />
                </div>

                <ListToolbar
                    searchValue={q}
                    onSearchChange={setQ}
                    onSubmit={() => navigate({ page: 1 })}
                    searching={searching}
                    searchPlaceholder={t('Search by employee name, number or form number')}
                    sorts={[['created_at', 'Created on'], ['approved_on', 'Approved on'], ['approved_amount', 'Approved amount'], ['balance', 'Balance'], ['start_month', 'Start month']]}
                    sort={sort}
                    direction={direction}
                    onSort={value => navigate({ sort: value, page: 1 })}
                    onDirection={() => navigate({ direction: direction === 'desc' ? 'asc' : 'desc', page: 1 })}
                    tabs={statusTabs}
                    activeTab={filters.status ?? ''}
                    onTab={value => navigate({ status: value, page: 1 })}
                    tabsLabel={t('Loan status')}
                    filterCount={filterCount}
                    showFilters={showFilters}
                    onToggleFilters={() => setShowFilters(v => !v)}
                    filtersClassName="sm:grid-cols-2 lg:grid-cols-3"
                    actions={permissions.export ? (
                        <>
                            <Button variant="outline" asChild className="h-10"><a href={exportQuery('csv')}><Download className="me-2 h-4 w-4" />{t('CSV')}</a></Button>
                            <Button variant="outline" asChild className="h-10"><a href={exportQuery('xlsx')}><FileSpreadsheet className="me-2 h-4 w-4" />{t('Excel')}</a></Button>
                        </>
                    ) : undefined}
                    filters={<>
                        <FilterSelect label={t('Establishment')} value={String(filters.establishment_id ?? '')} anyLabel={t('Any establishment')}
                            options={options.establishments.map(e => [String(e.id), name(e.name_en, e.name_ar)] as [string, string])} onChange={v => navigate({ establishment_id: v, page: 1 })} />
                        <FilterSelect label={t('Employee')} value={String(filters.employee_id ?? '')} anyLabel={t('Any employee')}
                            options={options.employees.map(e => [String(e.id), `${e.employee_no ? `${e.employee_no} - ` : ''}${e.name ?? ''}`] as [string, string])} onChange={v => navigate({ employee_id: v, page: 1 })} />
                        <Button variant="ghost" className="self-end text-muted-foreground" disabled={!filterCount}
                            onClick={() => navigate({ employee_id: '', establishment_id: '', page: 1 })}>{t('Clear filters')}</Button>
                    </>}
                />

                <TableCard
                    gridClass={GRID}
                    headers={[
                        { label: t('Employee') }, { label: t('Approved amount'), right: true }, { label: t('Monthly instalment'), right: true }, { label: t('Balance') },
                        { label: t('Start month') }, { label: t('Status') }, { label: '' },
                    ]}
                    isEmpty={!rows.data.length}
                    empty={<EmptyList icon={Wallet} title={t('No loans found')} description={q || filters.status || filterCount ? t('Adjust your search or filters.') : t('Loans appear here when a loan form gets its final approval, or after an import.')} />}
                    footer={rows.total > 0 ? <Pagination data={rows} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {rows.data.map(row => (
                        <TableRow key={row.id} gridClass={GRID} onClick={() => router.visit(route('hra.loans.show', row.id))}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={Wallet} tone={loanTone(row.status)} />
                                <RowTitle
                                    title={row.name || '-'}
                                    subtitle={[row.employee_no, row.establishment ? name(row.establishment.name_en, row.establishment.name_ar) : null].filter(Boolean).join(' - ') || undefined}
                                    note={row.form ? `${t('Form')} ${row.form.number}` : undefined}
                                />
                            </div>
                            <Metric label={t('Approved amount')}><Money value={row.approved_amount} /></Metric>
                            <Metric label={t('Monthly instalment')}><Money value={row.monthly_instalment} />{' '}<span className="text-xs font-normal text-muted-foreground"><bdi dir="ltr">{row.paid_count}/{row.instalment_count}</bdi></span></Metric>
                            <div className="min-w-0">
                                <p className="flex justify-between text-sm xl:block"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Balance')}</span><strong className="font-semibold"><Money value={row.balance} /></strong></p>
                                <LoanProgress approved={row.approved_amount} balance={row.balance} className="mt-1" />
                            </div>
                            <p className="flex justify-between text-sm tabular-nums xl:block"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Start month')}</span><DateText value={monthOf(row.start_month)} /></p>
                            <div className="flex flex-wrap items-center gap-1.5">
                                <LoanStatusPill status={row.status} />
                                {row.is_imported && <Pill tone="slate">{t('Imported')}</Pill>}
                            </div>
                            <RowActions>
                                <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View')} asChild>
                                    <Link href={route('hra.loans.show', row.id)}><Eye className="h-4 w-4" /></Link>
                                </Button>
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>

            {permissions.import && (
                <LoanImportDialog open={importing} onOpenChange={setImporting} report={import_report} mode={import_mode} />
            )}
        </AuthenticatedLayout>
    );
}
