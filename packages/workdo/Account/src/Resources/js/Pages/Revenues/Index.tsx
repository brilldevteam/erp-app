import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, BookOpen, CalendarDays, CheckCircle2, ChevronDown, Edit, Eye, Filter, Landmark, LoaderCircle, Plus, ReceiptText, Search, Send, Trash2, Wallet, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Dialog } from '@/components/ui/dialog';
import { Pagination } from '@/components/ui/pagination';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { formatCurrency, formatDate } from '@/utils/helpers';
import Create from './Create';
import EditRevenue from './Edit';
import View from './View';

const statuses = ['draft', 'approved', 'posted'];
const tones: Record<string, [string, string]> = {
    draft: ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'],
    approved: ['border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300', 'bg-blue-500'],
    posted: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
};
const sorts = [['created_at', 'Date added'], ['revenue_date', 'Revenue date'], ['amount', 'Amount'], ['revenue_number', 'Revenue number']];
const filterKeys = ['category_id', 'bank_account_id', 'chart_of_account_id', 'date_from'];
const label = (value: string) => value.replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());
// Amount in the revenue's own currency when it has one, otherwise in the company currency.
const amountText = (value: any, currency?: string | null) => currency
    ? `${Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`
    : formatCurrency(value);

function Pill({ value, t }: { value: string; t: (key: string) => string }) {
    const tone = tones[value] || tones.draft;
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{t(label(value))}</span>;
}

export default function Index() {
    const { t } = useTranslation();
    const { revenues, categories = [], bankAccounts = [], chartOfAccounts = [], costCentres = [], projects = [], summary, auth }: any = usePage().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.search || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key]).length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const [creating, setCreating] = useState(false);
    const [editingItem, setEditingItem] = useState<any>(null);
    const [viewingItem, setViewingItem] = useState<any>(null);
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'account.revenues.destroy', defaultMessage: t('Are you sure you want to delete this revenue?') });
    useFlashMessages();

    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const rows = (revenues?.data || []) as any[];
    const total = Number(summary?.total ?? revenues?.total ?? 0);
    const activeView = filters.status || '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || 'desc';
    const navigate = (extra: Record<string, string | number>) => router.get(route('account.revenues.index'), { ...filters, search: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ category_id: '', bank_account_id: '', chart_of_account_id: '', date_from: '', date_to: '', page: 1 });
    const views: Array<[string, string]> = [['', 'All revenues'], ...statuses.map(value => [value, label(value)] as [string, string])];
    const dateRange = filters.date_from && filters.date_to ? `${filters.date_from} - ${filters.date_to}` : '';

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.search || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('account.revenues.index'), { ...filters, search: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['revenues'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const select = (key: string, text: string, options: Array<[string, string]>, anyLabel: string) => (
        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{text}</span><select value={filters[key] || ''} onChange={e => navigate({ [key]: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{anyLabel}</option>{options.map(([value, name]) => <option key={value} value={value}>{name}</option>)}</select></label>
    );

    const newButton = can('create-revenues') ? <Button size="sm" onClick={() => setCreating(true)}><Plus className="mr-2 h-4 w-4" />{t('New revenue')}</Button> : undefined;

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Accounting'), url: route('account.index') }, { label: t('Revenues') }]} pageTitle={t('Revenues')} pageActions={newButton}>
        <Head title={t('Revenues')} />
        <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
            <SummaryCards label={t('Revenue summary')} cards={[
                { label: t('Revenues'), value: total, icon: ReceiptText, tone: 'blue', show: total > 0 },
                { label: t('Waiting for approval'), value: summary?.to_approve ?? 0, icon: CheckCircle2, tone: 'amber', highlight: true, show: (summary?.to_approve ?? 0) > 0 },
                { label: t('Approved, not posted'), value: summary?.to_post ?? 0, icon: Send, tone: 'violet', show: (summary?.to_post ?? 0) > 0 },
                { label: t('Received this month'), value: formatCurrency(summary?.received_this_month ?? 0), icon: Wallet, tone: 'emerald', show: Number(summary?.received_this_month ?? 0) > 0 },
            ]} />

            <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                    <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                        <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                        <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search by number, reference, description, category or bank')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                        {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                    </form>
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort revenues')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, text]) => <option key={value} value={value}>{t(`Sort: ${text}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                        <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                        <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                    </div>
                </div>
                <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Revenue views')}>{views.map(([value, text]) => <button key={text} role="tab" aria-selected={activeView === value} onClick={() => navigate({ status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(text)}</button>)}</div>
                {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_1fr_auto]">
                    {select('category_id', t('Category'), categories.map((category: any) => [String(category.id), category.category_name]), t('Any category'))}
                    {can('manage-bank-accounts') && select('bank_account_id', t('Received in'), bankAccounts.map((account: any) => [String(account.id), account.account_name]), t('Any bank account'))}
                    {select('chart_of_account_id', t('Income account'), chartOfAccounts.map((account: any) => [String(account.id), `${account.account_code} - ${account.account_name}`]), t('Any income account'))}
                    <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Revenue date')}</span><DateRangePicker value={dateRange} onChange={(value: string) => { const [from = '', to = ''] = (value || '').split(' - '); navigate({ date_from: from, date_to: to, page: 1 }); }} placeholder={t('Select date range')} /></label>
                    <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                </div>}
            </CardContent></Card>

            <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                <div className="hidden grid-cols-[minmax(0,1.3fr)_108px_minmax(0,1.5fr)_124px_minmax(0,.85fr)_136px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Revenue')}</span><span>{t('Date')}</span><span>{t('Accounts')}</span><span className="text-right">{t('Amount')}</span><span>{t('Status')}</span><span /></div>
                <div className="divide-y">
                    {rows.map(revenue => {
                        const isDraft = revenue.status === 'draft';
                        return <div key={revenue.id} role="button" tabIndex={0} onClick={() => setViewingItem(revenue)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') setViewingItem(revenue); }} className="group grid cursor-pointer gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.3fr)_108px_minmax(0,1.5fr)_124px_minmax(0,.85fr)_136px] xl:items-center xl:px-6 xl:py-4">
                            <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300"><ReceiptText className="h-5 w-5" /></span><div className="min-w-0"><p className="break-all font-semibold leading-snug text-slate-900 dark:text-slate-100 group-hover:text-primary">{revenue.revenue_number}</p><p className="mt-0.5 truncate text-xs font-medium text-slate-600 dark:text-slate-300" title={revenue.category?.category_name || ''}>{revenue.category?.category_name || t('No category')}</p>{(revenue.reference_number || revenue.description) && <p className="mt-0.5 line-clamp-1 break-words text-xs text-slate-500 dark:text-slate-400" title={[revenue.reference_number, revenue.description].filter(Boolean).join(' · ')}>{revenue.reference_number ? `${t('Ref')} ${revenue.reference_number}` : ''}{revenue.reference_number && revenue.description ? ' · ' : ''}{revenue.description || ''}</p>}</div></div>
                            <div className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><CalendarDays className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="whitespace-nowrap">{revenue.revenue_date ? formatDate(revenue.revenue_date) : '-'}</span></div>
                            <div className="min-w-0 space-y-1 text-sm text-slate-700 dark:text-slate-300"><p className="flex min-w-0 items-start gap-2"><Landmark className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="min-w-0 break-words" title={t('Received in')}>{revenue.bank_account?.account_name || t('No bank account')}</span></p><p className="flex min-w-0 items-start gap-2"><BookOpen className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="min-w-0 break-words" title={t('Income account')}>{revenue.chart_of_account ? <><span className="text-slate-500 dark:text-slate-400">{revenue.chart_of_account.account_code}</span> {revenue.chart_of_account.account_name}</> : t('No income account')}</span></p></div>
                            <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Amount')}</span><strong className="whitespace-nowrap font-semibold tabular-nums text-slate-900 dark:text-slate-100">{amountText(revenue.amount, revenue.currency_code)}</strong></div>
                            <div className="min-w-0"><Pill value={revenue.status || 'draft'} t={t} />{revenue.approved_by?.name && <p className="mt-1 truncate text-xs text-slate-500 dark:text-slate-400" title={revenue.approved_by.name}>{t('by')} {revenue.approved_by.name}</p>}</div>
                            <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                {isDraft && can('approve-revenues') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-950/40" title={t('Approve')} aria-label={t('Approve revenue')} onClick={() => router.post(route('account.revenues.approve', revenue.id), {}, { preserveScroll: true })}><CheckCircle2 className="h-4 w-4 text-emerald-600 dark:text-emerald-300" /></Button>}
                                {revenue.status === 'approved' && can('post-revenues') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-blue-50 dark:hover:bg-blue-950/40" title={t('Post')} aria-label={t('Post revenue')} onClick={() => router.post(route('account.revenues.post', revenue.id), {}, { preserveScroll: true })}><Send className="h-4 w-4 text-blue-600 dark:text-blue-300" /></Button>}
                                {isDraft && can('edit-revenues') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit revenue')} onClick={() => setEditingItem(revenue)}><Edit className="h-4 w-4" /></Button>}
                                {isDraft && can('delete-revenues') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete revenue')} onClick={() => openDeleteDialog(revenue.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                {can('view-revenues') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View revenue')} onClick={() => setViewingItem(revenue)}><Eye className="h-4 w-4" /></Button>}
                            </div>
                        </div>;
                    })}
                    {!rows.length && <div className="p-14 text-center"><ReceiptText className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No revenues found')}</p><p className="mt-1 text-sm text-muted-foreground">{search || activeView || activeFilterCount ? t('Adjust your search or filters.') : t('Get started by creating your first revenue.')}</p>{can('create-revenues') && <Button size="sm" className="mt-4" onClick={() => setCreating(true)}><Plus className="mr-2 h-4 w-4" />{t('New revenue')}</Button>}</div>}
                </div>
                {(revenues?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={revenues} onPageChange={page => navigate({ page })} /></div>}
            </Card>
        </div>

        <Dialog open={creating} onOpenChange={setCreating}>
            {creating && <Create categories={categories} bankAccounts={bankAccounts} chartOfAccounts={chartOfAccounts} costCentres={costCentres} projects={projects} onSuccess={() => setCreating(false)} />}
        </Dialog>
        <Dialog open={!!editingItem} onOpenChange={() => setEditingItem(null)}>
            {editingItem && <EditRevenue revenue={editingItem} categories={categories} bankAccounts={bankAccounts} chartOfAccounts={chartOfAccounts} costCentres={costCentres} projects={projects} onSuccess={() => setEditingItem(null)} />}
        </Dialog>
        <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
            {viewingItem && <View revenue={viewingItem} />}
        </Dialog>
        <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Revenue')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
    </AuthenticatedLayout>;
}
