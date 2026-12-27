import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ClipboardCheck, GitBranch, History } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, FilterSelect, IconTile, ListToolbar, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Paginator, useLiveSearch, useLocalName } from '../../Components/hra-kit';
import { SummaryCard } from '../../Components/leave-kit';
import {
    ApprovalNav, OverduePill, RequestStatusPill, Stamp, Summary, TimelineDialog, statusTone, useRequestStatusLabels,
} from '../../Components/approval-kit';

interface MonitorRow {
    id: number;
    chain_code: string;
    chain_name_en: string | null;
    chain_name_ar: string | null;
    subject_type: string;
    subject_id: number;
    status: string;
    round: number;
    employee: { id: number; employee_no: string | null; name: string | null };
    requester_name: string | null;
    submitted_at: string | null;
    completed_at: string | null;
    current_steps: Array<{ id: number; name_en: string; name_ar: string | null; due_at: string | null; overdue: boolean; is_fallback: boolean }>;
    overdue: boolean;
    summary: Summary;
}

interface Props {
    rows: Paginator<MonitorRow>;
    filters: { status: string; chain_code: string; employee_id: number | null; q: string; overdue: boolean; per_page: number };
    options: { statuses: string[]; chains: Array<{ code: string; name_en: string; name_ar: string | null }> };
    summary: { pending: number; overdue: number; returned: number };
    permissions: { manage_chains: boolean; manage_delegations: boolean };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1.2fr)_minmax(0,1.2fr)_130px_130px_60px]';

export default function Requests() {
    const { t } = useTranslation();
    const { rows, filters, options, summary, permissions } = usePage<Props>().props;
    const name = useLocalName();
    const statuses = useRequestStatusLabels();
    const [timelineId, setTimelineId] = useState<number | null>(null);
    const [showFilters, setShowFilters] = useState(Boolean(filters.chain_code || filters.overdue));
    useFlashMessages();

    const current = { status: filters.status ?? '', chain_code: filters.chain_code ?? '', employee_id: filters.employee_id ?? '', q: filters.q ?? '', overdue: filters.overdue ? 1 : '', per_page: filters.per_page };
    const { q, setQ, searching } = useLiveSearch('hra.approvals.requests', current, ['rows', 'filters', 'summary']);
    const navigate = (extra: Record<string, unknown>) => router.get(route('hra.approvals.requests'), { ...current, q: q.trim(), ...extra }, { preserveState: true, replace: true });

    const tabs = [{ value: '', label: t('All') }, ...options.statuses.map(s => ({ value: s, label: statuses[s] ?? s }))];
    const filterCount = [filters.chain_code, filters.overdue].filter(Boolean).length;

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('All requests') }]}
            pageTitle={t('All requests')}
        >
            <Head title={t('All requests')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <ApprovalNav current="requests" viewAll manage={permissions.manage_chains} />

                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <SummaryCard label={t('Pending')} value={summary.pending} tone="amber" active={filters.status === 'pending' && !filters.overdue} onClick={() => navigate({ status: 'pending', overdue: '', page: 1 })} />
                    <SummaryCard label={t('Overdue')} value={summary.overdue} tone="rose" active={filters.overdue} onClick={() => navigate({ status: 'pending', overdue: 1, page: 1 })} />
                    <SummaryCard label={t('Returned')} value={summary.returned} tone="blue" active={filters.status === 'returned'} onClick={() => navigate({ status: 'returned', overdue: '', page: 1 })} />
                </div>

                <ListToolbar
                    searchValue={q}
                    onSearchChange={setQ}
                    onSubmit={() => navigate({ page: 1 })}
                    searching={searching}
                    searchPlaceholder={t('Search by employee name or number')}
                    tabs={tabs}
                    activeTab={filters.status ?? ''}
                    onTab={value => navigate({ status: value, overdue: '', page: 1 })}
                    tabsLabel={t('Request status')}
                    filterCount={filterCount}
                    showFilters={showFilters}
                    onToggleFilters={() => setShowFilters(v => !v)}
                    filtersClassName="sm:grid-cols-2 lg:grid-cols-3"
                    filters={<>
                        <FilterSelect label={t('Approval chain')} value={filters.chain_code ?? ''} anyLabel={t('Any chain')}
                            options={options.chains.map(c => [c.code, name(c.name_en, c.name_ar)] as [string, string])} onChange={v => navigate({ chain_code: v, page: 1 })} />
                        <label className="flex items-center gap-2 self-end pb-2 text-sm">
                            <input type="checkbox" className="h-4 w-4" checked={filters.overdue} onChange={e => navigate({ overdue: e.target.checked ? 1 : '', page: 1 })} />
                            {t('Only overdue')}
                        </label>
                        <Button variant="ghost" className="self-end text-muted-foreground" disabled={!filterCount} onClick={() => navigate({ chain_code: '', overdue: '', page: 1 })}>{t('Clear filters')}</Button>
                    </>}
                />

                <TableCard
                    gridClass={GRID}
                    headers={[{ label: t('Request') }, { label: t('Employee') }, { label: t('Waiting for') }, { label: t('Submitted') }, { label: t('Status') }, { label: '' }]}
                    isEmpty={!rows.data.length}
                    empty={<EmptyList icon={ClipboardCheck} title={t('No approval requests found')} description={q || filters.status || filterCount ? t('Adjust your search or filters.') : t('Requests will appear here once they are submitted.')} />}
                    footer={rows.total > 0 ? <Pagination data={rows} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {rows.data.map(row => (
                        <TableRow key={row.id} gridClass={GRID} onClick={() => setTimelineId(row.id)}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={GitBranch} tone={statusTone(row.status)} />
                                <RowTitle
                                    title={name(row.summary.title_en, row.summary.title_ar) || name(row.chain_name_en, row.chain_name_ar) || row.chain_code}
                                    subtitle={row.summary.number ? <bdi dir="ltr">{row.summary.number}</bdi> : name(row.chain_name_en, row.chain_name_ar)}
                                    note={row.round > 1 ? `${t('Round')} ${row.round}` : undefined}
                                />
                            </div>
                            <p className="min-w-0 break-words text-sm">{row.employee.name ?? '-'}{row.employee.employee_no ? <> (<bdi dir="ltr">{row.employee.employee_no}</bdi>)</> : null}</p>
                            <div className="min-w-0 space-y-1 text-sm">
                                {row.status === 'pending' && row.current_steps.length > 0 ? row.current_steps.map(s => (
                                    <p key={s.id} className="flex flex-wrap items-center gap-1.5 break-words">
                                        {name(s.name_en, s.name_ar)}{s.overdue && <OverduePill />}
                                    </p>
                                )) : <span className="text-slate-400">-</span>}
                            </div>
                            <p className="text-sm"><Stamp value={row.submitted_at} /></p>
                            <div className="flex flex-wrap gap-1"><RequestStatusPill status={row.status} />{row.overdue && row.status !== 'pending' && <OverduePill />}</div>
                            <RowActions>
                                <Button variant="ghost" size="icon" className="h-10 w-10 rounded-lg xl:h-8 xl:w-8" title={t('Timeline')} aria-label={t('Timeline')} onClick={() => setTimelineId(row.id)}><History className="h-4 w-4" /></Button>
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>

            <TimelineDialog requestId={timelineId} onClose={() => setTimelineId(null)} />
        </AuthenticatedLayout>
    );
}
