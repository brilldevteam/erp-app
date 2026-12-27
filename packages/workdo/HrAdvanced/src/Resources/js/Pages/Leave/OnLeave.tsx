import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Bell, Eye, LogIn, PlaneTakeoff } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, FilterSelect, IconTile, ListToolbar, Metric, Pill, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Opt, Paginator, useLiveSearch, useLocalName } from '../../Components/hra-kit';
import DateText from '../../Components/DateText';
import { NamePair, SummaryCard, num, useKindLabels, useTicketLabels } from '../../Components/leave-kit';

interface OnLeaveRow {
    leave_id: number; employee_id: number; employee_no: string | null; name: string | null; department: string | null; establishment: NamePair | null;
    kind: string; ticket_option: string | null; destination_country: string | null; airport: NamePair | null; start_date: string | null; end_date: string | null;
    days_approved: number; days_taken: number; days_remaining: number; flag: 'ok' | 'due_soon' | 'overdue';
}

interface AlertRow {
    id: number; leave_id: number; employee_id: number; employee_no: string | null; employee_name: string | null;
    alert_type: 'due_back' | 'overdue' | 'expiry_overlap'; document_code: string | null; recipient_type: 'hr' | 'superior'; sent_at: string | null; read_at: string | null;
}

interface Props {
    rows: Paginator<OnLeaveRow>;
    filters: { flag: string | null; kind: string | null; establishment_id: string | number | null; department_id: string | number | null; q: string | null; per_page: number };
    counts: { on_leave: number; due_soon: number; overdue: number };
    alerts: AlertRow[];
    unread_alerts: number;
    options: { kinds: string[]; establishments: Opt[]; departments: Array<{ id: number; name: string }> };
    permissions: { record_rejoin: boolean };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_120px_minmax(0,1fr)_110px_120px_88px]';

export default function OnLeave() {
    const { t } = useTranslation();
    const { rows, filters, counts, alerts, unread_alerts, options, permissions } = usePage<Props>().props;
    const name = useLocalName();
    const kinds = useKindLabels();
    const tickets = useTicketLabels();
    const [showFilters, setShowFilters] = useState(Boolean(filters.kind || filters.establishment_id || filters.department_id));
    const [showAlerts, setShowAlerts] = useState(unread_alerts > 0);
    useFlashMessages();

    const current = { flag: filters.flag ?? '', kind: filters.kind ?? '', establishment_id: filters.establishment_id ?? '', department_id: filters.department_id ?? '', q: filters.q ?? '', per_page: filters.per_page };
    const { q, setQ, searching } = useLiveSearch('hra.leave.on-leave', current, ['rows', 'filters', 'counts']);
    const navigate = (extra: Record<string, unknown>) =>
        router.get(route('hra.leave.on-leave'), { ...current, q: q.trim(), ...extra }, { preserveState: true, replace: true });

    const flagLabel = { ok: t('On leave'), due_soon: t('Due back soon'), overdue: t('Overdue') };
    const alertLabel = (a: AlertRow) =>
        a.alert_type === 'due_back' ? t('Due back soon')
            : a.alert_type === 'overdue' ? t('Overdue to return')
                : t('Document expires before the leave ends');
    const tabs = [{ value: '', label: `${t('All')} (${counts.on_leave})` }, { value: 'due_soon', label: `${t('Due back soon')} (${counts.due_soon})` }, { value: 'overdue', label: `${t('Overdue')} (${counts.overdue})` }];
    const filterCount = [filters.kind, filters.establishment_id, filters.department_id].filter(Boolean).length;
    const markRead = (id?: number) => router.post(route('hra.leave.alerts.read'), id ? { id } : {}, { preserveScroll: true });

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('HR Advanced') }, { label: t('On leave') }]} pageTitle={t('On leave')}>
            <Head title={t('On leave')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <div className="grid grid-cols-3 gap-3">
                    <SummaryCard label={t('On leave now')} value={counts.on_leave} tone="blue" active={!filters.flag} onClick={() => navigate({ flag: '', page: 1 })} />
                    <SummaryCard label={t('Due back in 14 days')} value={counts.due_soon} tone="amber" active={filters.flag === 'due_soon'} onClick={() => navigate({ flag: 'due_soon', page: 1 })} />
                    <SummaryCard label={t('Overdue to return')} value={counts.overdue} tone="rose" active={filters.flag === 'overdue'} onClick={() => navigate({ flag: 'overdue', page: 1 })} />
                </div>

                {alerts.length > 0 && (
                    <section className="rounded-2xl border bg-background shadow-sm shadow-slate-200/30">
                        <div className="flex flex-wrap items-center justify-between gap-2 p-4">
                            <button type="button" className="flex items-center gap-2 text-sm font-semibold" onClick={() => setShowAlerts(v => !v)} aria-expanded={showAlerts}>
                                <Bell className="h-4 w-4" />{t('My leave alerts')}
                                {unread_alerts > 0 && <span className="rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{unread_alerts}</span>}
                            </button>
                            {unread_alerts > 0 && <Button size="sm" variant="outline" onClick={() => markRead()}>{t('Mark all as read')}</Button>}
                        </div>
                        {showAlerts && (
                            <ul className="max-h-72 divide-y overflow-y-auto border-t">
                                {alerts.map(a => (
                                    <li key={a.id} className={`flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm ${a.read_at ? 'text-muted-foreground' : ''}`}>
                                        <Link href={route('hra.leave.show', a.leave_id)} className="min-w-0 hover:underline">
                                            <span className="font-medium">{a.employee_name ?? '-'}</span>{a.employee_no ? <span className="text-xs text-muted-foreground"> ({a.employee_no})</span> : null}
                                            <span className="block text-xs">{alertLabel(a)}{a.document_code ? ` - ${a.document_code.toUpperCase()}` : ''} - <DateText value={a.sent_at} /></span>
                                        </Link>
                                        {!a.read_at && <Button size="sm" variant="ghost" onClick={() => markRead(a.id)}>{t('Mark as read')}</Button>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}

                <ListToolbar
                    searchValue={q}
                    onSearchChange={setQ}
                    onSubmit={() => navigate({ page: 1 })}
                    searching={searching}
                    searchPlaceholder={t('Search by employee name or number')}
                    tabs={tabs}
                    activeTab={filters.flag ?? ''}
                    onTab={value => navigate({ flag: value, page: 1 })}
                    tabsLabel={t('Return status')}
                    filterCount={filterCount}
                    showFilters={showFilters}
                    onToggleFilters={() => setShowFilters(v => !v)}
                    filtersClassName="sm:grid-cols-2 lg:grid-cols-4"
                    filters={<>
                        <FilterSelect label={t('Leave type')} value={filters.kind ?? ''} anyLabel={t('Any type')}
                            options={options.kinds.map(k => [k, kinds[k] ?? k] as [string, string])} onChange={v => navigate({ kind: v, page: 1 })} />
                        <FilterSelect label={t('Establishment')} value={String(filters.establishment_id ?? '')} anyLabel={t('Any establishment')}
                            options={options.establishments.map(e => [String(e.id), name(e.name_en, e.name_ar)] as [string, string])} onChange={v => navigate({ establishment_id: v, page: 1 })} />
                        <FilterSelect label={t('Department')} value={String(filters.department_id ?? '')} anyLabel={t('Any department')}
                            options={options.departments.map(d => [String(d.id), d.name] as [string, string])} onChange={v => navigate({ department_id: v, page: 1 })} />
                        <Button variant="ghost" className="self-end text-muted-foreground" disabled={!filterCount}
                            onClick={() => navigate({ kind: '', establishment_id: '', department_id: '', page: 1 })}>{t('Clear filters')}</Button>
                    </>}
                />

                <TableCard
                    gridClass={GRID}
                    headers={[
                        { label: t('Employee') }, { label: t('Department') }, { label: t('Leave type') }, { label: t('Destination') },
                        { label: t('Due back') }, { label: t('Status') }, { label: '' },
                    ]}
                    isEmpty={!rows.data.length}
                    empty={<EmptyList icon={PlaneTakeoff} title={t('Nobody is on leave')} description={q || filters.flag || filterCount ? t('Adjust your search or filters.') : t('Employees whose approved leave has started will appear here until they are recorded back.')} />}
                    footer={rows.total > 0 ? <Pagination data={rows} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {rows.data.map(row => (
                        <TableRow key={row.leave_id} gridClass={GRID} onClick={() => router.visit(route('hra.leave.show', row.leave_id))}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={PlaneTakeoff} tone={row.flag === 'overdue' ? 'rose' : row.flag === 'due_soon' ? 'amber' : 'blue'} />
                                <RowTitle title={row.name || '-'} subtitle={row.employee_no ?? undefined} note={row.establishment ? name(row.establishment.name_en, row.establishment.name_ar) : undefined} />
                            </div>
                            <p className="text-sm">{row.department || <span className="text-slate-400">-</span>}</p>
                            <p className="text-sm">{kinds[row.kind] ?? row.kind}</p>
                            <div className="min-w-0 text-sm">
                                <p className="truncate">{row.destination_country || <span className="text-slate-400">-</span>}</p>
                                {row.airport && <p className="truncate text-xs text-muted-foreground">{name(row.airport.name_en, row.airport.name_ar)}</p>}
                                {row.ticket_option && <p className="truncate text-xs text-muted-foreground">{tickets[row.ticket_option] ?? row.ticket_option}</p>}
                            </div>
                            <Metric label={t('Due back')} right={false}>
                                <DateText value={row.end_date} />
                                <span className={`block text-xs font-normal ${row.days_remaining < 0 ? 'text-rose-600 dark:text-rose-300' : 'text-muted-foreground'}`}>
                                    {row.days_remaining < 0 ? `${num(Math.abs(row.days_remaining))} ${t('days overdue')}` : `${num(row.days_remaining)} ${t('days left')}`}
                                </span>
                            </Metric>
                            <div>
                                <Pill tone={row.flag === 'overdue' ? 'rose' : row.flag === 'due_soon' ? 'amber' : 'blue'}>{flagLabel[row.flag]}</Pill>
                                <p className="mt-1 text-xs text-muted-foreground">{num(row.days_taken)} / {num(row.days_approved)} {t('days')}</p>
                            </div>
                            <RowActions>
                                {permissions.record_rejoin && (
                                    <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Record re-joining')} aria-label={t('Record re-joining')} asChild>
                                        <Link href={route('hra.leave.rejoin.form', row.leave_id)}><LogIn className="h-4 w-4" /></Link>
                                    </Button>
                                )}
                                <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View')} asChild>
                                    <Link href={route('hra.leave.show', row.leave_id)}><Eye className="h-4 w-4" /></Link>
                                </Button>
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>
        </AuthenticatedLayout>
    );
}
