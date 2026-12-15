import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowDownLeft, ArrowUpAZ, ArrowUpRight, CalendarDays, CheckCircle, ChevronDown, Circle, CircleDashed, Download, FileSpreadsheet, Filter, Landmark, LoaderCircle, ReceiptText, Search, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { TooltipProvider } from '@/components/ui/tooltip';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { usePageButtons } from '@/hooks/usePageButtons';
import { formatCurrency, formatDate } from '@/utils/helpers';

interface BankTransaction {
    id: number;
    bank_account_id: number;
    transaction_date: string;
    transaction_type: 'debit' | 'credit';
    reference_number: string;
    description: string;
    amount: number;
    running_balance: number;
    transaction_status: 'pending' | 'cleared' | 'cancelled';
    reconciliation_status: 'unreconciled' | 'reconciled';
    bank_account: { id: number; account_name: string; account_number: string } | null;
}

const statusTones: Record<string, [string, string]> = {
    cleared: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    pending: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    cancelled: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
};
const sorts = [['created_at', 'Date added'], ['transaction_date', 'Transaction date'], ['amount', 'Amount'], ['reference_number', 'Reference']];
const filterKeys = ['bank_account_id', 'transaction_type', 'date_from'];
const label = (value: string) => (value || '').replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());

export default function Index() {
    const { t } = useTranslation();
    const { transactions, bankAccounts = [], summary, auth }: any = usePage().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.search || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key]).length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    useFlashMessages();
    const googleDriveButtons = usePageButtons('googleDriveBtn', { module: 'Transaction', settingKey: 'GoogleDrive Transaction' });
    const oneDriveButtons = usePageButtons('oneDriveBtn', { module: 'Transaction', settingKey: 'OneDrive Transaction' });
    const dropboxBtn = usePageButtons('dropboxBtn', { module: 'Transaction', settingKey: 'Dropbox Transaction' });
    const boxBtn = usePageButtons('boxBtn', { module: 'Transaction', settingKey: 'Box Transaction' });

    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const rows = (transactions?.data || []) as BankTransaction[];
    const total = Number(summary?.total ?? transactions?.total ?? 0);
    const activeView = filters.reconciliation_status || '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || 'desc';
    const navigate = (extra: Record<string, string | number>) => router.get(route('account.bank-transactions.index'), { ...filters, search: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ bank_account_id: '', transaction_type: '', date_from: '', date_to: '', page: 1 });
    const views: Array<[string, string]> = [['', 'All transactions'], ['unreconciled', 'Unreconciled'], ['reconciled', 'Reconciled']];
    const dateRange = filters.date_from && filters.date_to ? `${filters.date_from} - ${filters.date_to}` : '';

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.search || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('account.bank-transactions.index'), { ...filters, search: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['transactions'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    // Export uses the same filters and sort as the list on screen.
    const exportTransactions = (format: 'csv' | 'excel') => {
        const params = new URLSearchParams();
        const { page, per_page, view, ...rest } = filters;
        Object.entries({ ...rest, search: search.trim(), sort: filters.sort || '', direction: filters.direction || '', format })
            .forEach(([key, value]) => value && params.set(key, value));
        window.location.assign(`${route('account.bank-transactions.export')}?${params.toString()}`);
    };

    const markReconciled = (id: number) => router.post(route('account.bank-transactions.mark-reconciled', id), {}, { preserveScroll: true });

    const pageActions = <div className="flex items-center gap-2">
        <Button variant="outline" size="sm" onClick={() => router.get(route('account.bank-reconciliations.index'))}><Landmark className="h-4 w-4" />{t('Bank Reconciliation')}</Button>
        <DropdownMenu>
            <DropdownMenuTrigger asChild><Button variant="outline" size="sm"><Download className="h-4 w-4" />{t('Export')}</Button></DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuItem onClick={() => exportTransactions('csv')}><Download className="mr-2 h-4 w-4" />{t('Download CSV')}</DropdownMenuItem>
                <DropdownMenuItem onClick={() => exportTransactions('excel')}><FileSpreadsheet className="mr-2 h-4 w-4" />{t('Download Excel')}</DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
        <TooltipProvider>
            {googleDriveButtons.map((button) => <span key={button.id}>{button.component}</span>)}
            {oneDriveButtons.map((button) => <span key={button.id}>{button.component}</span>)}
            {dropboxBtn.map((button) => <span key={button.id}>{button.component}</span>)}
            {boxBtn.map((button) => <div key={button.id}>{button.component}</div>)}
        </TooltipProvider>
    </div>;

    const select = (key: string, text: string, options: Array<[string, string]>, anyLabel: string) => (
        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{text}</span><select value={filters[key] || ''} onChange={e => navigate({ [key]: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{anyLabel}</option>{options.map(([value, name]) => <option key={value} value={value}>{name}</option>)}</select></label>
    );

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Accounting'), url: route('account.index') }, { label: t('Bank Transactions') }]} pageTitle={t('Manage Bank Transactions')} pageActions={pageActions}>
        <Head title={t('Bank Transactions')} />
        <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
            <SummaryCards label={t('Bank transaction summary')} cards={[
                { label: t('Transactions'), value: total, icon: ReceiptText, tone: 'blue', show: total > 0 },
                { label: t('Not reconciled'), value: summary?.unreconciled ?? 0, icon: CircleDashed, tone: 'amber', highlight: true, show: (summary?.unreconciled ?? 0) > 0 },
                { label: t('Money in this month'), value: formatCurrency(summary?.in_this_month ?? 0), icon: ArrowDownLeft, tone: 'emerald', show: Number(summary?.in_this_month ?? 0) > 0 },
                { label: t('Money out this month'), value: formatCurrency(summary?.out_this_month ?? 0), icon: ArrowUpRight, tone: 'violet', show: Number(summary?.out_this_month ?? 0) > 0 },
            ]} />

            <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                    <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                        <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                        <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search by reference or description')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                        {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                    </form>
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort transactions')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-52">{sorts.map(([value, text]) => <option key={value} value={value}>{t(`Sort: ${text}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                        <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                        <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                    </div>
                </div>
                <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Transaction views')}>{views.map(([value, text]) => <button key={text} role="tab" aria-selected={activeView === value} onClick={() => navigate({ reconciliation_status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(text)}</button>)}</div>
                {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_auto]">
                    {select('bank_account_id', t('Bank Account'), bankAccounts.map((account: any) => [String(account.id), `${account.account_name} (${account.account_number})`]), t('Any bank account'))}
                    {select('transaction_type', t('Transaction Type'), [['credit', t('Credit')], ['debit', t('Debit')]], t('Any type'))}
                    <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Date Range')}</span><DateRangePicker value={dateRange} onChange={(value: string) => { const [from = '', to = ''] = (value || '').split(' - '); navigate({ date_from: from, date_to: to, page: 1 }); }} placeholder={t('Select date range')} /></label>
                    <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                </div>}
            </CardContent></Card>

            <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                <div className="hidden grid-cols-[minmax(0,1.5fr)_108px_minmax(0,1.1fr)_130px_130px_100px_56px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Transaction')}</span><span>{t('Date')}</span><span>{t('Bank Account')}</span><span className="text-right">{t('Amount')}</span><span className="text-right">{t('Balance')}</span><span>{t('Status')}</span><span /></div>
                <div className="divide-y">
                    {rows.map(transaction => {
                        const isCredit = transaction.transaction_type === 'credit';
                        const tone = statusTones[transaction.transaction_status] || statusTones.pending;
                        return <div key={transaction.id} className="group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 xl:grid-cols-[minmax(0,1.5fr)_108px_minmax(0,1.1fr)_130px_130px_100px_56px] xl:items-center xl:px-6 xl:py-4">
                            <div className="flex min-w-0 items-center gap-3.5"><span className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border ${isCredit ? 'border-emerald-100 dark:border-emerald-800/60 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' : 'border-rose-100 dark:border-rose-800/60 bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300'}`}>{isCredit ? <ArrowDownLeft className="h-5 w-5" /> : <ArrowUpRight className="h-5 w-5" />}</span><div className="min-w-0"><p className="break-all font-semibold leading-snug text-slate-900 dark:text-slate-100">{transaction.reference_number || '-'}</p><p className="mt-0.5 text-xs font-medium text-slate-600 dark:text-slate-300">{t(label(transaction.transaction_type))}</p>{transaction.description && <p className="mt-0.5 line-clamp-1 break-words text-xs text-slate-500 dark:text-slate-400" title={transaction.description}>{transaction.description}</p>}</div></div>
                            <div className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><CalendarDays className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="whitespace-nowrap">{transaction.transaction_date ? formatDate(transaction.transaction_date) : '-'}</span></div>
                            <p className="flex min-w-0 items-start gap-2 text-sm text-slate-700 dark:text-slate-300"><Landmark className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="min-w-0 break-words">{transaction.bank_account ? `${transaction.bank_account.account_name} (${transaction.bank_account.account_number})` : '-'}</span></p>
                            <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Amount')}</span><strong className={`whitespace-nowrap font-semibold tabular-nums ${isCredit ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300'}`}>{isCredit ? '+' : '-'}{formatCurrency(transaction.amount)}</strong></div>
                            <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Balance')}</span><span className="whitespace-nowrap tabular-nums text-slate-700 dark:text-slate-300">{formatCurrency(transaction.running_balance)}</span></div>
                            <div><span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{t(label(transaction.transaction_status))}</span></div>
                            <div className="flex justify-end">
                                {transaction.reconciliation_status === 'unreconciled'
                                    ? (can('reconcile-bank-transactions')
                                        ? <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-950/40" title={t('Mark as Reconciled')} aria-label={t('Mark as Reconciled')} onClick={() => markReconciled(transaction.id)}><Circle className="h-4 w-4 text-emerald-600 dark:text-emerald-300" /></Button>
                                        : <span title={t('Unreconciled')}><Circle className="h-4 w-4 text-slate-400" /></span>)
                                    : <span className="inline-flex items-center gap-1 text-xs text-emerald-700 dark:text-emerald-300" title={t('Reconciled')}><CheckCircle className="h-4 w-4" /><span className="xl:sr-only">{t('Reconciled')}</span></span>}
                            </div>
                        </div>;
                    })}
                    {!rows.length && <div className="p-14 text-center"><ReceiptText className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No transactions found')}</p><p className="mt-1 text-sm text-muted-foreground">{search || activeView || activeFilterCount ? t('Adjust your search or filters.') : t('Bank transactions will appear here once created.')}</p></div>}
                </div>
                {(transactions?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={transactions} onPageChange={page => navigate({ page })} /></div>}
            </Card>
        </div>
    </AuthenticatedLayout>;
}
