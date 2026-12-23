import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { CalendarDays, Eye, Plus } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, FilterSelect, IconTile, ListToolbar, Metric, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Opt, Paginator, useLiveSearch, useLocalName } from '../../Components/hra-kit';
import DateText from '../../Components/DateText';
import { NamePair, PersonOpt, StatePill, SummaryCard, num, useKindLabels, useStateLabels } from '../../Components/leave-kit';

interface LeaveRow {
    id: number;
    employee_id: number;
    employee_no: string | null;
    name: string | null;
    establishment: NamePair | null;
    kind: string;
    state: string;
    hrm_status: string | null;
    start_date: string | null;
    end_date: string | null;
    days: number;
    is_half_day: boolean;
    destination_country: string | null;
    ticket_option: string | null;
    created_at: string | null;
}

interface Props {
    rows: Paginator<LeaveRow>;
    filters: { state: string | null; kind: string | null; employee_id: string | number | null; establishment_id: string | number | null; date_from: string | null; date_to: string | null; q: string | null; per_page: number };
    summary: { requested: number; on_leave_now: number; due_back_14: number; overdue: number; approved_this_year: number };
    options: { kinds: string[]; states: string[]; establishments: Opt[]; employees: PersonOpt[] };
    permissions: { create: boolean; approve: boolean; manage: boolean; view_calendar: boolean; view_on_leave: boolean; view_ledger: boolean; manage_policies: boolean };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_130px_minmax(0,1.1fr)_80px_110px_60px]';

export default function Index() {
    const { t } = useTranslation();
    const { rows, filters, summary, options, permissions } = usePage<Props>().props;
    const name = useLocalName();
    const kinds = useKindLabels();
    const states = useStateLabels();
    useFlashMessages();

    const params = new URLSearchParams(typeof window !== 'undefined' ? window.location.search : '');
    const sort = params.get('sort') ?? 'created_at';
    const direction = (params.get('direction') === 'asc' ? 'asc' : 'desc') as 'asc' | 'desc';
    const hasAdvanced = Boolean(filters.kind || filters.employee_id || filters.establishment_id || filters.date_from || filters.date_to);
    const [showFilters, setShowFilters] = useState(hasAdvanced);

    const current = {
        state: filters.state ?? '', kind: filters.kind ?? '', employee_id: filters.employee_id ?? '', establishment_id: filters.establishment_id ?? '',
        date_from: filters.date_from ?? '', date_to: filters.date_to ?? '', q: filters.q ?? '', per_page: filters.per_page, sort, direction,
    };
    const { q, setQ, searching } = useLiveSearch('hra.leave.index', current, ['rows', 'filters', 'summary']);
    const navigate = (extra: Record<string, unknown>) =>
        router.get(route('hra.leave.index'), { ...current, q: q.trim(), ...extra }, { preserveState: true, replace: true });

    const stateTabs = [{ value: '', label: t('All') }, ...options.states.map(s => ({ value: s, label: states[s] ?? s }))];
    const filterCount = [filters.kind, filters.employee_id, filters.establishment_id, filters.date_from, filters.date_to].filter(Boolean).length;

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Leave requests') }]}
            pageTitle={t('Leave requests')}
            pageActions={permissions.create ? (
                <Button size="sm" asChild><Link href={route('hra.leave.create')}><Plus className="me-2 h-4 w-4" />{t('New leave request')}</Link></Button>
            ) : undefined}
        >
            <Head title={t('Leave requests')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
                    <SummaryCard label={t('Waiting for approval')} value={summary.requested} tone="amber" active={filters.state === 'requested'} onClick={() => navigate({ state: 'requested', page: 1 })} />
                    <SummaryCard label={t('On leave now')} value={summary.on_leave_now} tone="blue" onClick={permissions.view_on_leave ? () => router.visit(route('hra.leave.on-leave')) : undefined} />
                    <SummaryCard label={t('Due back in 14 days')} value={summary.due_back_14} onClick={permissions.view_on_leave ? () => router.visit(route('hra.leave.on-leave', { flag: 'due_soon' })) : undefined} />
                    <SummaryCard label={t('Overdue to return')} value={summary.overdue} tone="rose" onClick={permissions.view_on_leave ? () => router.visit(route('hra.leave.on-leave', { flag: 'overdue' })) : undefined} />
                    <SummaryCard label={t('Approved this year')} value={summary.approved_this_year} tone="emerald" />
                </div>

                <ListToolbar
                    searchValue={q}
                    onSearchChange={setQ}
                    onSubmit={() => navigate({ page: 1 })}
                    searching={searching}
                    searchPlaceholder={t('Search by employee name or number')}
                    sorts={[['created_at', 'Requested on'], ['start_date', 'Start date'], ['end_date', 'End date'], ['days', 'Days']]}
                    sort={sort}
                    direction={direction}
                    onSort={value => navigate({ sort: value, page: 1 })}
                    onDirection={() => navigate({ direction: direction === 'desc' ? 'asc' : 'desc', page: 1 })}
                    tabs={stateTabs}
                    activeTab={filters.state ?? ''}
                    onTab={value => navigate({ state: value, page: 1 })}
                    tabsLabel={t('Leave state')}
                    filterCount={filterCount}
                    showFilters={showFilters}
                    onToggleFilters={() => setShowFilters(v => !v)}
                    filtersClassName="sm:grid-cols-2 lg:grid-cols-3"
                    filters={<>
                        <FilterSelect label={t('Leave type')} value={filters.kind ?? ''} anyLabel={t('Any type')}
                            options={options.kinds.map(k => [k, kinds[k] ?? k] as [string, string])} onChange={v => navigate({ kind: v, page: 1 })} />
                        <FilterSelect label={t('Employee')} value={String(filters.employee_id ?? '')} anyLabel={t('Any employee')}
                            options={options.employees.map(e => [String(e.id), `${e.employee_no ? `${e.employee_no} - ` : ''}${e.name ?? ''}`] as [string, string])} onChange={v => navigate({ employee_id: v, page: 1 })} />
                        <FilterSelect label={t('Establishment')} value={String(filters.establishment_id ?? '')} anyLabel={t('Any establishment')}
                            options={options.establishments.map(e => [String(e.id), name(e.name_en, e.name_ar)] as [string, string])} onChange={v => navigate({ establishment_id: v, page: 1 })} />
                        <label className="space-y-1.5">
                            <span className="text-xs font-medium text-muted-foreground">{t('From date')}</span>
                            <input type="date" value={filters.date_from ?? ''} onChange={e => navigate({ date_from: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm" />
                        </label>
                        <label className="space-y-1.5">
                            <span className="text-xs font-medium text-muted-foreground">{t('To date')}</span>
                            <input type="date" value={filters.date_to ?? ''} onChange={e => navigate({ date_to: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm" />
                        </label>
                        <Button variant="ghost" className="self-end text-muted-foreground" disabled={!filterCount}
                            onClick={() => navigate({ kind: '', employee_id: '', establishment_id: '', date_from: '', date_to: '', page: 1 })}>{t('Clear filters')}</Button>
                    </>}
                />

                <TableCard
                    gridClass={GRID}
                    headers={[
                        { label: t('Employee') }, { label: t('Establishment') }, { label: t('Leave type') }, { label: t('Dates') },
                        { label: t('Days'), right: true }, { label: t('State') }, { label: '' },
                    ]}
                    isEmpty={!rows.data.length}
                    empty={<EmptyList icon={CalendarDays} title={t('No leave requests found')} description={q || filters.state || filterCount ? t('Adjust your search or filters.') : t('Leave requests will appear here once they are created.')} />}
                    footer={rows.total > 0 ? <Pagination data={rows} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {rows.data.map(row => (
                        <TableRow key={row.id} gridClass={GRID} onClick={() => router.visit(route('hra.leave.show', row.id))}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={CalendarDays} tone={row.state === 'requested' ? 'amber' : row.state === 'approved' ? 'emerald' : row.state === 'ended' ? 'blue' : 'slate'} />
                                <RowTitle title={row.name || '-'} subtitle={row.employee_no ?? undefined} />
                            </div>
                            <p className="text-sm">{row.establishment ? name(row.establishment.name_en, row.establishment.name_ar) || '-' : <span className="text-slate-400">-</span>}</p>
                            <p className="text-sm">{kinds[row.kind] ?? row.kind}{row.is_half_day ? <span className="ms-1 text-xs text-muted-foreground">({t('half day')})</span> : null}</p>
                            <p className="text-sm tabular-nums"><DateText value={row.start_date} /> <span className="text-muted-foreground">-</span> <DateText value={row.end_date} /></p>
                            <Metric label={t('Days')}>{num(row.days)}</Metric>
                            <div><StatePill state={row.state} /></div>
                            <RowActions>
                                <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View')} asChild>
                                    <Link href={route('hra.leave.show', row.id)}><Eye className="h-4 w-4" /></Link>
                                </Button>
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>
        </AuthenticatedLayout>
    );
}
