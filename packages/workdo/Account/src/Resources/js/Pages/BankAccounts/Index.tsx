import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, ArrowDownAZ, ArrowUpAZ, BookOpen, CheckCircle2, ChevronDown, CreditCard, Edit as EditIcon, Eye, Filter, Landmark, LoaderCircle, Plus, Search, Trash2, Wallet, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Dialog } from '@/components/ui/dialog';
import { Pagination } from '@/components/ui/pagination';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { TooltipProvider } from '@/components/ui/tooltip';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { usePageButtons } from '@/hooks/usePageButtons';
import { formatCurrency } from '@/utils/helpers';
import Create from './Create';
import EditBankAccount from './Edit';
import View from './View';
import { BankAccount } from './types';

// Older accounts store the type as a number (0-3), newer ones as text.
const typeNames: Record<string, string> = { '0': 'checking', '1': 'savings', '2': 'credit', '3': 'loan' };
const typeOptions = ['checking', 'savings', 'credit', 'loan', 'cash'];
const sorts = [['created_at', 'Date added'], ['account_name', 'Account name'], ['bank_name', 'Bank name'], ['account_number', 'Account number'], ['current_balance', 'Balance']];
const filterKeys = ['account_type', 'bank_name'];
const label = (value: string) => value.replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());

function Pill({ active, t }: { active: boolean; t: (key: string) => string }) {
    const tone = active
        ? ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500']
        : ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'];
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{active ? t('Active') : t('Inactive')}</span>;
}

export default function Index() {
    const { t } = useTranslation();
    const { bankaccounts, summary, auth }: any = usePage().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.search || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key]).length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const [bankName, setBankName] = useState(filters.bank_name || '');
    const [creating, setCreating] = useState(false);
    const [editingItem, setEditingItem] = useState<BankAccount | null>(null);
    const [viewingItem, setViewingItem] = useState<BankAccount | null>(null);
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'account.bank-accounts.destroy', defaultMessage: t('Are you sure you want to delete this bank account?') });
    useFlashMessages();
    const googleDriveButtons = usePageButtons('googleDriveBtn', { module: 'Bank Accounts', settingKey: 'GoogleDrive Bank Accounts' });
    const oneDriveButtons = usePageButtons('oneDriveBtn', { module: 'Bank Accounts', settingKey: 'OneDrive Bank Accounts' });
    const dropboxBtn = usePageButtons('dropboxBtn', { module: 'Bank Accounts', settingKey: 'Dropbox Bank Accounts' });
    const boxBtn = usePageButtons('boxBtn', { module: 'Bank Accounts', settingKey: 'Box Bank Accounts' });

    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const rows = (bankaccounts?.data || []) as BankAccount[];
    const total = Number(summary?.total ?? bankaccounts?.total ?? 0);
    const activeView = filters.is_active ?? '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || 'desc';
    const navigate = (extra: Record<string, string | number>) => router.get(route('account.bank-accounts.index'), { ...filters, search: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => { setBankName(''); navigate({ account_type: '', bank_name: '', page: 1 }); };
    const views: Array<[string, string]> = [['', 'All accounts'], ['1', 'Active'], ['0', 'Inactive']];
    const typeText = (value: string) => t(label(typeNames[value] || value || '-'));

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.search || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('account.bank-accounts.index'), { ...filters, search: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['bankaccounts'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const pageActions = <div className="flex items-center gap-2">
        <TooltipProvider>
            {googleDriveButtons.map((button) => <span key={button.id}>{button.component}</span>)}
            {oneDriveButtons.map((button) => <span key={button.id}>{button.component}</span>)}
            {dropboxBtn.map((button) => <span key={button.id}>{button.component}</span>)}
            {boxBtn.map((button) => <div key={button.id}>{button.component}</div>)}
        </TooltipProvider>
        {can('create-bank-accounts') && <Button size="sm" onClick={() => setCreating(true)}><Plus className="mr-2 h-4 w-4" />{t('New bank account')}</Button>}
    </div>;

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Accounting'), url: route('account.index') }, { label: t('Bank Accounts') }]} pageTitle={t('Manage Bank Accounts')} pageActions={pageActions}>
        <Head title={t('Bank Accounts')} />
        <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
            <SummaryCards label={t('Bank account summary')} cards={[
                { label: t('Bank accounts'), value: total, icon: Landmark, tone: 'blue', show: total > 0 },
                { label: t('Active'), value: summary?.active ?? 0, icon: CheckCircle2, tone: 'emerald', show: (summary?.active ?? 0) > 0 },
                { label: t('Balance in active accounts'), value: formatCurrency(summary?.balance ?? 0), icon: Wallet, tone: 'violet', show: total > 0 },
                { label: t('No GL account linked'), value: summary?.no_gl_link ?? 0, icon: AlertTriangle, tone: 'amber', highlight: true, show: (summary?.no_gl_link ?? 0) > 0 },
            ]} />

            <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                    <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                        <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                        <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search by account number, account name or bank')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                        {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                    </form>
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort bank accounts')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, text]) => <option key={value} value={value}>{t(`Sort: ${text}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                        <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                        <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                    </div>
                </div>
                <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Bank account views')}>{views.map(([value, text]) => <button key={text} role="tab" aria-selected={activeView === value} onClick={() => navigate({ is_active: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(text)}</button>)}</div>
                {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[minmax(0,260px)_minmax(0,260px)_auto]">
                    <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Account type')}</span><select value={filters.account_type || ''} onChange={e => navigate({ account_type: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{t('Any type')}</option>{typeOptions.map(value => <option key={value} value={value}>{t(label(value))}</option>)}</select></label>
                    <form onSubmit={e => { e.preventDefault(); navigate({ bank_name: bankName.trim(), page: 1 }); }} className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Bank name')}</span><Input value={bankName} onChange={e => setBankName(e.target.value)} onBlur={() => { if (bankName.trim() !== (filters.bank_name || '')) navigate({ bank_name: bankName.trim(), page: 1 }); }} placeholder={t('Filter by Bank Name')} className="h-10" /></form>
                    <Button variant="ghost" className="self-end justify-self-start text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                </div>}
            </CardContent></Card>

            <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                <div className="hidden grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_110px_minmax(0,1.1fr)_140px_100px_120px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Account')}</span><span>{t('Bank')}</span><span>{t('Type')}</span><span>{t('GL Account')}</span><span className="text-right">{t('Current Balance')}</span><span>{t('Status')}</span><span /></div>
                <div className="divide-y">
                    {rows.map((account: any) => <div key={account.id} role="button" tabIndex={0} onClick={() => can('view-bank-accounts') && setViewingItem(account)} onKeyDown={e => { if ((e.key === 'Enter' || e.key === ' ') && can('view-bank-accounts')) setViewingItem(account); }} className="group grid cursor-pointer gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_110px_minmax(0,1.1fr)_140px_100px_120px] xl:items-center xl:px-6 xl:py-4">
                        <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300"><CreditCard className="h-5 w-5" /></span><div className="min-w-0"><p className="break-words font-semibold leading-snug text-slate-900 dark:text-slate-100 group-hover:text-primary">{account.account_name || '-'}</p><p className="mt-0.5 break-all text-xs text-slate-500 dark:text-slate-400">{account.account_number}</p></div></div>
                        <div className="min-w-0 text-sm text-slate-700 dark:text-slate-300"><p className="flex items-start gap-2"><Landmark className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="min-w-0 break-words">{account.bank_name || '-'}</span></p>{account.payment_gateway && <p className="mt-0.5 pl-5 text-xs text-slate-500 dark:text-slate-400">{account.payment_gateway}</p>}</div>
                        <div className="text-sm text-slate-700 dark:text-slate-300"><span className="xl:hidden text-slate-500 dark:text-slate-400">{t('Type')}: </span>{typeText(account.account_type)}</div>
                        <p className="flex min-w-0 items-start gap-2 text-sm text-slate-700 dark:text-slate-300"><BookOpen className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" />{account.gl_account ? <span className="min-w-0 break-words">{account.gl_account.account_code && <span className="text-slate-500 dark:text-slate-400">{account.gl_account.account_code} </span>}{account.gl_account.account_name}</span> : <span className="text-amber-700 dark:text-amber-300">{t('Not linked')}</span>}</p>
                        <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Current Balance')}</span><strong className="whitespace-nowrap font-semibold tabular-nums text-slate-900 dark:text-slate-100">{account.current_balance ? formatCurrency(account.current_balance) : '-'}</strong></div>
                        <div><Pill active={Boolean(account.is_active)} t={t} /></div>
                        <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                            {can('edit-bank-accounts') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit bank account')} onClick={() => setEditingItem(account)}><EditIcon className="h-4 w-4" /></Button>}
                            {can('delete-bank-accounts') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete bank account')} onClick={() => openDeleteDialog(account.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                            {can('view-bank-accounts') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View bank account')} onClick={() => setViewingItem(account)}><Eye className="h-4 w-4" /></Button>}
                        </div>
                    </div>)}
                    {!rows.length && <div className="p-14 text-center"><CreditCard className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No Bank Accounts found')}</p><p className="mt-1 text-sm text-muted-foreground">{search || activeView || activeFilterCount ? t('Adjust your search or filters.') : t('Get started by creating your first Bank Account.')}</p>{can('create-bank-accounts') && <Button size="sm" className="mt-4" onClick={() => setCreating(true)}><Plus className="mr-2 h-4 w-4" />{t('New bank account')}</Button>}</div>}
                </div>
                {(bankaccounts?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={bankaccounts} onPageChange={page => navigate({ page })} /></div>}
            </Card>
        </div>

        <Dialog open={creating} onOpenChange={setCreating}>
            {creating && <Create onSuccess={() => setCreating(false)} />}
        </Dialog>
        <Dialog open={!!editingItem} onOpenChange={() => setEditingItem(null)}>
            {editingItem && <EditBankAccount bankaccount={editingItem} onSuccess={() => setEditingItem(null)} />}
        </Dialog>
        <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
            {viewingItem && <View bankaccount={viewingItem} />}
        </Dialog>
        <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Bank Account')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
    </AuthenticatedLayout>;
}
