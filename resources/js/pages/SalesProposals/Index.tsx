import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { CalendarClock, Check, ChevronDown, Download, Edit as EditIcon, Eye, FileCheck2, FileText, Plus, Receipt, RefreshCw, Send, Trash2, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { Button } from '@/components/ui/button';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import { Pagination } from '@/components/ui/pagination';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { EmptyList, FilterSelect, IconTile, ListToolbar, Pill, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { usePageButtons } from '@/hooks/usePageButtons';
import { formatCurrency, formatDate } from '@/utils/helpers';

interface SalesProposal {
    id: number;
    proposal_number: string;
    proposal_date: string;
    due_date: string;
    customer: { id: number; name: string; email: string } | null;
    items?: unknown[];
    total_amount: number;
    status: string;
    display_status: string;
    converted_to_invoice: boolean;
    invoice_id?: number;
}

interface Props {
    proposals: { data: SalesProposal[]; current_page: number; last_page: number; per_page: number; total: number; from: number; to: number };
    customers: { id: number; name: string }[];
    summary: { total: number; awaiting: number; to_convert: number; expired: number };
    filters: { search?: string; status?: string; customer_id?: string; date_range?: string; sort?: string; direction?: string };
    auth: { user: { permissions: string[] } };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1.4fr)_140px_130px_150px_200px]';
const sorts: Array<[string, string]> = [['created_at', 'Created date'], ['proposal_date', 'Proposal date'], ['due_date', 'Due date'], ['total_amount', 'Total'], ['proposal_number', 'Proposal number']];
const statusTone: Record<string, 'slate' | 'blue' | 'emerald' | 'amber' | 'rose'> = { draft: 'slate', sent: 'blue', accepted: 'emerald', rejected: 'rose', overdue: 'amber' };
const statusLabel: Record<string, string> = { draft: 'Draft', sent: 'Sent', accepted: 'Accepted', rejected: 'Rejected', overdue: 'Expired' };

export default function Index() {
    const { t } = useTranslation();
    const { proposals, customers = [], summary, filters = {}, auth } = usePage<Props>().props;
    const urlParams = new URLSearchParams(window.location.search);
    const perPage = urlParams.get('per_page') || '10';
    const [search, setSearch] = useState(filters.search || '');
    const [isSearching, setIsSearching] = useState(false);
    const filterCount = [filters.customer_id, filters.date_range].filter(Boolean).length;
    const [showFilters, setShowFilters] = useState(filterCount > 0);
    const [convertId, setConvertId] = useState<number | null>(null);
    useFlashMessages();

    const cloudButtons = [
        ...usePageButtons('googleDriveBtn', { module: 'Proposal', settingKey: 'GoogleDrive Proposal' }),
        ...usePageButtons('oneDriveBtn', { module: 'Proposal', settingKey: 'OneDrive Proposal' }),
        ...usePageButtons('dropboxBtn', { module: 'Proposal', settingKey: 'Dropbox Proposal' }),
        ...usePageButtons('boxBtn', { module: 'Proposal', settingKey: 'Box Proposal' }),
    ];
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'sales-proposals.destroy',
        defaultMessage: t('Are you sure you want to delete this sales proposal?'),
    });

    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const rows = proposals?.data || [];
    const sort = filters.sort || 'created_at';
    const direction = filters.direction === 'asc' ? 'asc' : 'desc';
    const params = { search: search.trim(), status: filters.status || '', customer_id: filters.customer_id || '', date_range: filters.date_range || '', sort, direction, per_page: perPage };
    const navigate = (extra: Record<string, string | number>) =>
        router.get(route('sales-proposals.index'), { ...params, ...extra }, { preserveState: true, replace: true });

    // Live search, like the other list pages.
    useEffect(() => {
        const term = search.trim();
        if (term === (filters.search || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('sales-proposals.index'), { ...params, search: term, page: 1 }, {
                preserveState: true, preserveScroll: true, replace: true, only: ['proposals', 'filters'], onFinish: () => setIsSearching(false),
            });
        }, term ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const iconButton = (title: string, icon: JSX.Element, onClick: () => void, tone = '') => (
        <Button variant="ghost" size="icon" className={`h-8 w-8 rounded-lg ${tone}`} title={title} aria-label={title} onClick={onClick}>{icon}</Button>
    );
    const open = (item: SalesProposal) => router.get(route('sales-proposals.show', item.id));

    const newButton = (
        <div className="flex gap-2">
            {cloudButtons.map(button => <div key={button.id}>{button.component}</div>)}
            {can('create-sales-proposals') && <Button size="sm" onClick={() => router.visit(route('sales-proposals.create'))}><Plus className="mr-2 h-4 w-4" />{t('New proposal')}</Button>}
        </div>
    );

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('Sales Proposals') }]} pageTitle={t('Proposals')} pageActions={newButton}>
            <Head title={t('Sales Proposals')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Proposal summary')} cards={[
                    { label: t('Total proposals'), value: summary?.total ?? 0, icon: FileText, tone: 'blue' },
                    { label: t('Awaiting response'), value: summary?.awaiting ?? 0, icon: Send, tone: 'amber' },
                    { label: t('Accepted, not invoiced'), value: summary?.to_convert ?? 0, icon: FileCheck2, tone: 'emerald', show: (summary?.to_convert ?? 0) > 0 },
                    { label: t('Expired'), value: summary?.expired ?? 0, icon: CalendarClock, tone: 'violet', highlight: (summary?.expired ?? 0) > 0 },
                ]} />

                <ListToolbar
                    searchValue={search}
                    onSearchChange={setSearch}
                    onSubmit={() => navigate({ page: 1 })}
                    searching={isSearching}
                    searchPlaceholder={t('Search by proposal number or customer')}
                    sorts={sorts}
                    sort={sort}
                    direction={direction}
                    sortLabel={t('Sort proposals')}
                    onSort={value => navigate({ sort: value, page: 1 })}
                    onDirection={() => navigate({ direction: direction === 'desc' ? 'asc' : 'desc' })}
                    filterCount={filterCount}
                    showFilters={showFilters}
                    onToggleFilters={() => setShowFilters(value => !value)}
                    actions={
                        <label className="relative">
                            <span className="sr-only">{t('Per page')}</span>
                            <select value={perPage} onChange={e => navigate({ per_page: e.target.value, page: 1 })} className="h-10 appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm">
                                {['10', '25', '50', '100'].map(n => <option key={n} value={n}>{n} {t('per page')}</option>)}
                            </select>
                            <ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" />
                        </label>
                    }
                    tabs={[
                        { value: '', label: t('All proposals') },
                        { value: 'draft', label: t('Draft') },
                        { value: 'sent', label: t('Sent') },
                        { value: 'accepted', label: t('Accepted') },
                        { value: 'rejected', label: t('Rejected') },
                        { value: 'expired', label: t('Expired') },
                    ]}
                    activeTab={filters.status || ''}
                    onTab={value => navigate({ status: value, page: 1 })}
                    tabsLabel={t('Proposal views')}
                    filtersClassName="sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto]"
                    filters={<>
                        <FilterSelect label={t('Customer')} value={String(filters.customer_id || '')} anyLabel={t('Any customer')}
                            options={customers.map(c => [String(c.id), c.name] as [string, string])} onChange={value => navigate({ customer_id: value, page: 1 })} />
                        <label className="space-y-1.5">
                            <span className="text-xs font-medium text-muted-foreground">{t('Proposal date')}</span>
                            <DateRangePicker value={filters.date_range || ''} onChange={(value: string) => navigate({ date_range: value || '', page: 1 })} placeholder={t('Select date range')} />
                        </label>
                        <Button variant="ghost" className="self-end text-muted-foreground" disabled={!filterCount} onClick={() => navigate({ customer_id: '', date_range: '', page: 1 })}>{t('Clear filters')}</Button>
                    </>}
                />

                <TableCard
                    gridClass={GRID}
                    headers={[{ label: t('Proposal') }, { label: t('Customer') }, { label: t('Dates') }, { label: t('Status') }, { label: t('Total'), right: true }, { label: '' }]}
                    isEmpty={!rows.length}
                    empty={<EmptyList icon={FileText} title={t('No sales proposals found')}
                        description={search || filters.status || filterCount ? t('Adjust your search or filters.') : t('Get started by creating your first sales proposal.')}
                        action={can('create-sales-proposals') ? <Button size="sm" onClick={() => router.visit(route('sales-proposals.create'))}><Plus className="mr-2 h-4 w-4" />{t('New proposal')}</Button> : undefined} />}
                    footer={(proposals?.total ?? 0) > 0 ? <Pagination data={proposals} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {rows.map(item => {
                        const shown = item.display_status || item.status;
                        const expired = shown === 'overdue';
                        const lines = Array.isArray(item.items) ? item.items.length : 0;
                        return (
                            <TableRow key={item.id} gridClass={GRID} onClick={can('view-sales-proposals') ? () => open(item) : undefined}>
                                <div className="flex min-w-0 items-center gap-3.5">
                                    <IconTile icon={FileText} tone={item.converted_to_invoice ? 'emerald' : 'blue'} />
                                    <RowTitle title={item.proposal_number} subtitle={lines ? `${lines} ${lines === 1 ? t('item') : t('items')}` : undefined} />
                                </div>
                                <div className="min-w-0 truncate text-sm text-slate-700 dark:text-slate-300">{item.customer?.name || '-'}</div>
                                <div className="text-sm text-slate-700 dark:text-slate-300">
                                    <p className="whitespace-nowrap">{formatDate(item.proposal_date)}</p>
                                    <p className={`whitespace-nowrap text-xs ${expired ? 'font-medium text-rose-600 dark:text-rose-300' : 'text-slate-500 dark:text-slate-400'}`}>{t('Due')} {formatDate(item.due_date)}</p>
                                </div>
                                <div>
                                    {item.converted_to_invoice
                                        ? <Pill tone="emerald">{t('Converted')}</Pill>
                                        : <Pill tone={statusTone[shown] || 'slate'}>{t(statusLabel[shown] || shown)}</Pill>}
                                </div>
                                <div className="flex justify-between text-sm xl:block xl:text-right">
                                    <span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Total')}</span>
                                    <strong className="whitespace-nowrap font-semibold tabular-nums text-slate-900 dark:text-slate-100">{formatCurrency(item.total_amount)}</strong>
                                </div>
                                <RowActions>
                                    {can('print-sales-proposals') && iconButton(t('Download PDF'), <Download className="h-4 w-4" />, () => window.open(route('sales-proposals.print', item.id) + '?download=pdf', '_blank'))}
                                    {can('sent-sales-proposals') && item.status === 'draft' && iconButton(t('Send Proposal'), <Send className="h-4 w-4 text-blue-600 dark:text-blue-300" />, () => router.post(route('sales-proposals.sent', item.id), {}, { preserveScroll: true }))}
                                    {can('accept-sales-proposals') && item.status === 'sent' && iconButton(t('Accept Proposal'), <Check className="h-4 w-4 text-emerald-600 dark:text-emerald-300" />, () => router.post(route('sales-proposals.accept', item.id), {}, { preserveScroll: true }))}
                                    {can('reject-sales-proposals') && item.status === 'sent' && iconButton(t('Reject Proposal'), <X className="h-4 w-4 text-rose-500" />, () => router.post(route('sales-proposals.reject', item.id), {}, { preserveScroll: true }))}
                                    {item.converted_to_invoice
                                        ? item.invoice_id && iconButton(t('View Invoice'), <Receipt className="h-4 w-4 text-blue-600 dark:text-blue-300" />, () => router.get(route('sales-invoices.show', item.invoice_id)))
                                        : can('convert-sales-proposals') && item.status === 'accepted' && iconButton(t('Convert to Invoice'), <RefreshCw className="h-4 w-4 text-emerald-600 dark:text-emerald-300" />, () => setConvertId(item.id))}
                                    {item.status === 'draft' && can('edit-sales-proposals') && iconButton(t('Edit'), <EditIcon className="h-4 w-4" />, () => router.visit(route('sales-proposals.edit', item.id)))}
                                    {item.status === 'draft' && can('delete-sales-proposals') && !item.converted_to_invoice && iconButton(t('Delete'), <Trash2 className="h-4 w-4 text-rose-500" />, () => openDeleteDialog(item.id), 'hover:bg-rose-50 dark:hover:bg-rose-950/40')}
                                    {can('view-sales-proposals') && iconButton(t('View'), <Eye className="h-4 w-4" />, () => open(item))}
                                </RowActions>
                            </TableRow>
                        );
                    })}
                </TableCard>
            </div>

            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Proposal')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
            <ConfirmationDialog
                open={convertId !== null}
                onOpenChange={() => setConvertId(null)}
                title={t('Convert to Invoice')}
                message={t('Are you sure you want to convert this proposal to an invoice?')}
                confirmText={t('Convert')}
                onConfirm={() => { if (convertId) router.post(route('sales-proposals.convert-to-invoice', convertId)); setConvertId(null); }}
            />
        </AuthenticatedLayout>
    );
}
