import { useEffect, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ChevronRight, Download, Edit3, Plus, UserRound, Users } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, FilterSelect, IconTile, ListToolbar, Metric, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { formatDate } from '@/utils/helpers';
import DateText from '../../Components/DateText';
import StatusBadge, { useEmployeeStatusLabel } from '../../Components/StatusBadge';
import { useIsArabic, useLocalizedName, type NamedRecord } from '../../Components/LocalizedName';

interface Opt extends NamedRecord { id: number }

interface EmployeeRow {
    id: number;
    employee_no: string;
    name: string;
    name_ar: string | null;
    status: string | null;
    establishment: NamedRecord | null;
    grade: NamedRecord | null;
    nationality: NamedRecord | null;
    job_title: NamedRecord | null;
    work_location: NamedRecord | null;
    date_of_joining: string | null;
    service_years: number | null;
    qid_number: string | null;
    total_salary: number | string | null;
    has_profile: boolean;
}

interface IndexProps {
    employees: { data: EmployeeRow[]; current_page: number; last_page: number; per_page: number; total: number; from: number; to: number };
    filters: { q: string | null; establishment_id: number | null; status: string | null; grade_id: number | null; nationality_id: number | null; sort: string; direction: 'asc' | 'desc'; per_page: number };
    options: { establishments: Opt[]; grades: Opt[]; nationalities: Opt[]; statuses: string[] };
    permissions: { create: boolean; edit: boolean; export: boolean; sensitive: boolean };
    [key: string]: unknown;
}

const sorts: Array<[string, string]> = [['employee_no', 'Employee no'], ['name', 'Name'], ['date_of_joining', 'Joining date'], ['status', 'Status']];
const grid = 'xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,.8fr)_150px_minmax(0,.8fr)_minmax(0,.8fr)_72px]';

export default function Index() {
    const { t } = useTranslation();
    const { employees, filters, options, permissions } = usePage<IndexProps>().props;
    const name = useLocalizedName();
    const arabic = useIsArabic();
    const statusLabel = useEmployeeStatusLabel();
    useFlashMessages();

    const [search, setSearch] = useState(filters.q ?? '');
    const [searching, setSearching] = useState(false);
    const [showFilters, setShowFilters] = useState(Boolean(filters.establishment_id || filters.status || filters.grade_id || filters.nationality_id));

    const query = (extra: Record<string, string | number | null | undefined> = {}) => {
        const params: Record<string, string | number> = {};
        const merged = { q: filters.q, establishment_id: filters.establishment_id, status: filters.status, grade_id: filters.grade_id, nationality_id: filters.nationality_id, sort: filters.sort, direction: filters.direction, ...extra };
        Object.entries(merged).forEach(([key, value]) => { if (value !== null && value !== undefined && value !== '') params[key] = value; });
        return params;
    };
    const navigate = (extra: Record<string, string | number | null | undefined>, only?: string[]) =>
        router.get(route('hra.employees.index'), query({ page: 1, ...extra }), { preserveState: true, preserveScroll: true, replace: true, ...(only ? { only } : {}) });

    useEffect(() => {
        const value = search.trim();
        if (value === (filters.q ?? '')) return;
        setSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hra.employees.index'), query({ q: value, page: 1 }), {
                preserveState: true, preserveScroll: true, replace: true, only: ['employees', 'filters'], onFinish: () => setSearching(false),
            });
        }, value ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const rows = employees?.data ?? [];
    const activeFilters = [filters.establishment_id, filters.status, filters.grade_id, filters.nationality_id].filter(Boolean).length;
    const exportParams = (format: string) => { const { sort, direction, ...rest } = query(); return route('hra.employees.export', { ...rest, format }); };
    const optionList = (list: Opt[]): Array<[string, string]> => list.map(o => [String(o.id), name(o)]);
    const open = (row: EmployeeRow) => router.visit(route('hra.employees.show', row.id));

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced'), url: route('hra.dashboard') }, { label: t('Employee Profiles') }]}
            pageTitle={t('Employee Profiles')}
            pageActions={permissions.create ? <Button size="sm" onClick={() => router.visit(route('hra.employees.create'))}><Plus className="me-2 h-4 w-4" />{t('Add employee')}</Button> : undefined}
        >
            <Head title={t('Employee Profiles')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <ListToolbar
                    searchValue={search}
                    onSearchChange={setSearch}
                    onSubmit={() => navigate({ q: search.trim() })}
                    searching={searching}
                    searchPlaceholder={t('Search by name, employee no, file no or QID')}
                    sorts={sorts}
                    sort={filters.sort}
                    direction={filters.direction}
                    onSort={value => navigate({ sort: value })}
                    onDirection={() => navigate({ direction: filters.direction === 'desc' ? 'asc' : 'desc' })}
                    sortLabel={t('Sort employees')}
                    filterCount={activeFilters}
                    showFilters={showFilters}
                    onToggleFilters={() => setShowFilters(v => !v)}
                    actions={permissions.export ? (
                        <>
                            <Button asChild variant="outline" className="h-10 rounded-lg"><a href={exportParams('csv')}><Download className="me-2 h-4 w-4" />{t('Export CSV')}</a></Button>
                            <Button asChild variant="outline" className="h-10 rounded-lg"><a href={exportParams('xlsx')}><Download className="me-2 h-4 w-4" />{t('Export Excel')}</a></Button>
                        </>
                    ) : undefined}
                    filtersClassName="sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_1fr_auto]"
                    filters={<>
                        <FilterSelect label={t('Establishment')} anyLabel={t('Any establishment')} value={String(filters.establishment_id ?? '')} onChange={v => navigate({ establishment_id: v })} options={optionList(options.establishments)} />
                        <FilterSelect label={t('Status')} anyLabel={t('Any status')} value={filters.status ?? ''} onChange={v => navigate({ status: v })} options={options.statuses.map(s => [s, statusLabel(s)] as [string, string])} />
                        <FilterSelect label={t('Grade')} anyLabel={t('Any grade')} value={String(filters.grade_id ?? '')} onChange={v => navigate({ grade_id: v })} options={optionList(options.grades)} />
                        <FilterSelect label={t('Nationality')} anyLabel={t('Any nationality')} value={String(filters.nationality_id ?? '')} onChange={v => navigate({ nationality_id: v })} options={optionList(options.nationalities)} />
                        <Button variant="ghost" className="self-end text-muted-foreground" disabled={!activeFilters} onClick={() => navigate({ establishment_id: '', status: '', grade_id: '', nationality_id: '' })}>{t('Clear filters')}</Button>
                    </>}
                />

                <TableCard
                    gridClass={grid}
                    headers={[{ label: t('Employee') }, { label: t('Establishment') }, { label: t('Job title') }, { label: t('Nationality') }, { label: t('Status') }, { label: t('Joined') }, { label: t('Total salary') }, { label: '' }]}
                    isEmpty={!rows.length}
                    empty={<EmptyList icon={Users} title={t('No employees found')} description={t('Adjust your search or add a new employee.')} />}
                    footer={(employees?.total ?? 0) > 0 ? <Pagination data={employees} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {rows.map(row => (
                        <TableRow key={row.id} gridClass={grid} onClick={() => open(row)}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={UserRound} tone="blue" />
                                <RowTitle
                                    title={arabic && row.name_ar ? row.name_ar : row.name}
                                    subtitle={`${row.employee_no}${row.qid_number ? ` · ${row.qid_number}` : ''}`}
                                    note={arabic ? (row.name_ar ? row.name : undefined) : row.name_ar ?? undefined}
                                />
                            </div>
                            <div className="min-w-0 text-sm">
                                <p className="truncate font-medium text-slate-700 dark:text-slate-300">{name(row.establishment) || '-'}</p>
                                <p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{name(row.work_location)}</p>
                            </div>
                            <div className="min-w-0 text-sm">
                                <p className="truncate font-medium text-slate-700 dark:text-slate-300">{name(row.job_title) || '-'}</p>
                                <p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{name(row.grade) ? `${t('Grade')}: ${name(row.grade)}` : ''}</p>
                            </div>
                            <div className="min-w-0 truncate text-sm text-slate-700 dark:text-slate-300"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Nationality')}: </span>{name(row.nationality) || '-'}</div>
                            <div className="flex flex-wrap items-center gap-2">
                                <StatusBadge status={row.status} />
                            </div>
                            <div className="text-xs text-slate-500 dark:text-slate-400">
                                <p>{row.date_of_joining ? <DateText value={formatDate(row.date_of_joining)} /> : t('Not set')}</p>
                                {row.service_years !== null && <p className="mt-0.5">{row.service_years} {t('years')}</p>}
                            </div>
                            <Metric label={t('Total salary')} right={false}><bdi>{typeof row.total_salary === 'number' ? row.total_salary.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : row.total_salary ?? '-'}</bdi></Metric>
                            <RowActions>
                                {permissions.edit && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" aria-label={t('Edit employee')} onClick={() => router.visit(route('hra.employees.edit', row.id))}><Edit3 className="h-4 w-4" /></Button>}
                                <Link href={route('hra.employees.show', row.id)} className="flex h-8 w-8 items-center justify-center rounded-lg hover:bg-muted" aria-label={t('Open employee')}><ChevronRight className="h-4 w-4 rtl:rotate-180" /></Link>
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>
        </AuthenticatedLayout>
    );
}
