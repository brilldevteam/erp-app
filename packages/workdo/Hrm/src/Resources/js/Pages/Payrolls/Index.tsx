import { useEffect, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, Banknote, Calculator, CalendarDays, ChevronDown, ChevronRight, Edit3, FileText, Filter, LoaderCircle, Play, Plus, Search, Trash2, Users, WalletCards, X } from 'lucide-react';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '../../Components/SummaryCards';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { TooltipProvider } from '@/components/ui/tooltip';
import { Pagination } from '@/components/ui/pagination';
import Create from './Create';
import EditPayroll from './Edit';
import { Payroll, PayrollsIndexProps, PayrollModalState } from './types';
import { formatDate, formatCurrency } from '@/utils/helpers';
import { usePageButtons } from '@/hooks/usePageButtons';

const views = [['', 'All payrolls'], ['draft', 'Draft'], ['processing', 'Processing'], ['completed', 'Completed'], ['cancelled', 'Cancelled']];
const sorts = [['created_at', 'Date added'], ['title', 'Title'], ['pay_date', 'Pay date']];
const frequencies: Record<string, string> = { weekly: 'Weekly', biweekly: 'Bi-Weekly', monthly: 'Monthly' };
const statusTone: Record<string, [string, string]> = {
    draft: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    processing: ['border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300', 'bg-blue-500'],
    completed: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    cancelled: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
};

function Pill({ label, tone }: { label: string; tone: [string, string] }) {
    return <span className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{label}</span>;
}

export default function Index() {
    const { t } = useTranslation();
    const { payrolls, auth, summary } = usePage<PayrollsIndexProps>().props as any;
    const payrollTotal = Number(summary?.total ?? payrolls?.total ?? 0);
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.title || '');
    const [isSearching, setIsSearching] = useState(false);
    const [showAdvanced, setShowAdvanced] = useState(Boolean(filters.payroll_frequency));
    const [modalState, setModalState] = useState<PayrollModalState>({ isOpen: false, mode: '', data: null });

    useFlashMessages();
    const dropboxButtons = usePageButtons('dropboxBtn', { module: 'Payslip', settingKey: 'Dropbox Payslip' });
    const boxButtons = usePageButtons('boxBtn', { module: 'Payslip', settingKey: 'Box Payslip' });
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'hrm.payrolls.destroy', defaultMessage: t('Are you sure you want to delete this payroll?') });

    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));
    const rows = (payrolls?.data || []) as Payroll[];
    const navigate = (extra: Record<string, string | number>) => router.get(route('hrm.payrolls.index'), { ...filters, title: search.trim(), ...extra }, { preserveState: true, replace: true });
    const openPayroll = (payroll: Payroll) => { if (can('view-payrolls')) router.get(route('hrm.payrolls.show', payroll.id)); };
    const openModal = (mode: 'add' | 'edit', data: Payroll | null = null) => setModalState({ isOpen: true, mode, data });
    const closeModal = () => setModalState({ isOpen: false, mode: '', data: null });
    const activeView = filters.status || '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || (filters.sort ? 'asc' : 'desc');
    const activeFilterCount = filters.payroll_frequency ? 1 : 0;

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.title || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hrm.payrolls.index'), { ...filters, title: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['payrolls'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Payslip') }, { label: t('Payroll') }]}
            pageTitle={t('Payrolls')}
            pageActions={
                <div className="flex gap-2">
                    <TooltipProvider>{[...dropboxButtons, ...boxButtons].map(button => <div key={button.id}>{button.component}</div>)}</TooltipProvider>
                    {can('create-payrolls') && <Button size="sm" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New payroll')}</Button>}
                </div>
            }
        >
            <Head title={t('Payrolls')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Payroll summary')} cards={[
                    { label: t('Payroll runs'), value: payrollTotal, icon: Calculator, tone: 'blue', show: payrollTotal > 0 },
                    { label: t('Waiting for payment'), value: summary?.unpaid ?? 0, icon: WalletCards, tone: 'amber', highlight: true, show: (summary?.unpaid ?? 0) > 0 },
                    { label: t('Drafts'), value: summary?.draft ?? 0, icon: FileText, tone: 'violet', show: (summary?.draft ?? 0) > 0 },
                    { label: t('Net pay paid'), value: formatCurrency(summary?.paid_net ?? 0), icon: Banknote, tone: 'emerald', show: Number(summary?.paid_net ?? 0) > 0 },
                ]} />

                <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                    <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                        <form onSubmit={e => { e.preventDefault(); navigate({ title: search.trim(), page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                            <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                            <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search payrolls by title')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                            {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                        </form>
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort payrolls')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-44">{sorts.map(([value, label]) => <option key={value} value={value}>{t(`Sort: ${label}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                            <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                            <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                        </div>
                    </div>
                    <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Payroll views')}>{views.map(([value, label]) => <button key={label} role="tab" aria-selected={activeView === value} onClick={() => navigate({ status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}</div>
                    {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_auto]">
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Payroll frequency')}</span><select value={filters.payroll_frequency || ''} onChange={e => navigate({ payroll_frequency: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{t('Any frequency')}</option>{Object.entries(frequencies).map(([value, label]) => <option key={value} value={value}>{t(label)}</option>)}</select></label>
                        <div className="hidden lg:block" /><div className="hidden lg:block" />
                        <Button variant="ghost" className="self-end text-muted-foreground" onClick={() => navigate({ payroll_frequency: '', page: 1 })} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                    </div>}
                </CardContent></Card>

                <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_80px_120px_minmax(0,1fr)_128px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Payroll')}</span><span>{t('Pay period')}</span><span className="text-right">{t('Employees')}</span><span className="text-right">{t('Net pay')}</span><span>{t('Status')}</span><span /></div>
                    <div className="divide-y">
                        {rows.map(payroll => {
                            const paid = payroll.is_payroll_paid === 'paid';
                            const status = payroll.status || 'draft';
                            return <div key={payroll.id} role="button" tabIndex={0} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') openPayroll(payroll); }} onClick={() => openPayroll(payroll)} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_80px_120px_minmax(0,1fr)_128px] xl:items-center xl:px-6 xl:py-4 ${can('view-payrolls') ? 'cursor-pointer' : ''}`}>
                                <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300"><Calculator className="h-5 w-5" /></span><div className="min-w-0"><p className="line-clamp-2 break-words font-semibold text-slate-900 dark:text-slate-100 group-hover:text-primary" title={payroll.title}>{payroll.title}</p><p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{t(frequencies[payroll.payroll_frequency] || payroll.payroll_frequency || 'No frequency')}</p></div></div>
                                <div className="min-w-0 text-sm"><p className="flex items-start gap-2 text-slate-700 dark:text-slate-300"><CalendarDays className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span><span className="whitespace-nowrap">{payroll.pay_period_start ? formatDate(payroll.pay_period_start) : '-'}</span> – <span className="whitespace-nowrap">{payroll.pay_period_end ? formatDate(payroll.pay_period_end) : '-'}</span></span></p><p className="mt-0.5 truncate pl-[22px] text-xs text-slate-500 dark:text-slate-400">{t('Pay date')} {payroll.pay_date ? formatDate(payroll.pay_date) : '-'}</p></div>
                                <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Employees')}</span><span className="font-medium tabular-nums text-slate-700 dark:text-slate-300">{payroll.employee_count || 0}</span></div>
                                <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Net pay')}</span><strong className="font-semibold tabular-nums text-slate-900 dark:text-slate-100">{formatCurrency(payroll.total_net_pay || 0)}</strong></div>
                                <div className="flex flex-wrap items-center gap-2"><Pill label={t(status.charAt(0).toUpperCase() + status.slice(1))} tone={statusTone[status] || statusTone.draft} /><Pill label={paid ? t('Paid') : t('Unpaid')} tone={paid ? statusTone.completed : ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400']} /></div>
                                <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                    {can('run-payrolls') && !paid && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Run payroll')} aria-label={t('Run payroll')} onClick={() => router.post(route('hrm.payrolls.run', payroll.id))}><Play className="h-4 w-4 text-primary" /></Button>}
                                    {can('edit-payrolls') && !paid && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit payroll')} onClick={() => openModal('edit', payroll)}><Edit3 className="h-4 w-4" /></Button>}
                                    {can('delete-payrolls') && !paid && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete payroll')} onClick={() => openDeleteDialog(payroll.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                    {can('view-payrolls') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Open')} aria-label={t('Open payroll')} onClick={() => openPayroll(payroll)}><ChevronRight className="h-4 w-4" /></Button>}
                                </div>
                            </div>;
                        })}
                        {!rows.length && <div className="p-14 text-center"><Calculator className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No payrolls found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or create a new payroll.')}</p>{can('create-payrolls') && <Button size="sm" className="mt-4" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New payroll')}</Button>}</div>}
                    </div>
                    {(payrolls?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={payrolls} onPageChange={page => navigate({ page })} /></div>}
                </Card>
            </div>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && <Create onSuccess={closeModal} />}
                {modalState.mode === 'edit' && modalState.data && <EditPayroll payroll={modalState.data} onSuccess={closeModal} />}
            </Dialog>
            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Payroll')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
        </AuthenticatedLayout>
    );
}
