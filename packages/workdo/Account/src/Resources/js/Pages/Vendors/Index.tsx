import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertCircle, ArrowDownAZ, ArrowUpAZ, Building2, ChevronDown, ChevronRight, Clock3, Edit3, Eye, FileText, Filter, LoaderCircle, Plus, Search, Trash2, Truck, WalletCards, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Dialog } from '@/components/ui/dialog';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Pagination } from '@/components/ui/pagination';
import { DatePicker } from '@/components/ui/date-picker';
import { TooltipProvider } from '@/components/ui/tooltip';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { usePageButtons } from '@/hooks/usePageButtons';
import Create from './Create';
import Edit from './Edit';
import View from './View';
import { Vendor } from './types';
import { formatCurrency } from '@/utils/helpers';

type Props = {
  vendors: { data: any[]; current_page: number; last_page: number; per_page: number; total: number; from: number; to: number };
  filters: Record<string, string>;
  summary?: { total: number; owed_vendors: number; owed_amount: number; overdue_amount: number };
  currencies?: Array<{ code: string; name: string; symbol?: string }>;
  editVendor?: Vendor | null;
  openCreate?: boolean;
  returnTo?: string | null;
  auth: { user: { permissions: string[] } };
};

const views = [['all', 'All vendors'], ['outstanding', 'We owe'], ['overdue', 'Overdue'], ['inactive', 'No activity'], ['portal_disabled', 'Portal disabled']];
const sorts = [['company_name', 'Name'], ['outstanding', 'Amount owed'], ['overdue', 'Overdue'], ['last_activity', 'Last activity'], ['created_at', 'Created date']];

function date(value?: string | null) {
  return value ? new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' }).format(new Date(value)) : 'No activity';
}

export default function Index() {
  const { vendors, filters = {}, summary, currencies = [], auth, editVendor, openCreate, returnTo } = usePage<Props>().props;
  const { t } = useTranslation();
  const [search, setSearch] = useState(filters.search || '');
  const [searchFocused, setSearchFocused] = useState(false);
  const [isSearching, setIsSearching] = useState(false);
  const [showAdvanced, setShowAdvanced] = useState(Boolean(filters.currency || filters.portal || filters.activity_from));
  const [modal, setModal] = useState<{ open: boolean; mode: 'add' | 'edit'; vendor?: Vendor }>({ open: Boolean(openCreate || editVendor), mode: editVendor ? 'edit' : 'add', vendor: editVendor || undefined });
  const [viewing, setViewing] = useState<Vendor | null>(null);
  // Set when Edit was opened from the Users page, so closing it returns there.
  const [usersQuery] = useState(() => {
    const params = new URLSearchParams(window.location.search);
    return params.get('back') === 'users' ? params.get('back_query') || '' : null;
  });
  const closeModal = () => {
    if (usersQuery !== null) {
      router.visit(route('users.index') + (usersQuery ? `?${usersQuery}` : ''));
      return;
    }
    setModal(current => ({ ...current, open: false }));
  };
  const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'account.vendors.destroy', defaultMessage: 'Are you sure you want to delete this vendor?' });
  useFlashMessages();
  const googleDriveButtons = usePageButtons('googleDriveBtn', { module: 'Vender', settingKey: 'GoogleDrive Vender' });
  const oneDriveButtons = usePageButtons('oneDriveBtn', { module: 'Vender', settingKey: 'OneDrive Vender' });
  const dropboxButtons = usePageButtons('dropboxBtn', { module: 'Vender', settingKey: 'Dropbox Vender' });
  const boxButtons = usePageButtons('boxBtn', { module: 'Vender', settingKey: 'Box Vender' });

  const navigate = (extra: Record<string, string | number>) => router.get(route('account.vendors.index'), { ...filters, search: search.trim(), ...extra }, { preserveState: true, replace: true });
  const can = (permission: string) => auth.user.permissions.includes(permission);
  const openView = (vendor: Vendor) => { if (can('view-vendors')) setViewing(vendor); };
  const activeView = filters.view || 'all';
  const activeFilterCount = [filters.currency, filters.portal, filters.activity_from].filter(Boolean).length;
  const vendorTotal = Number(summary?.total ?? vendors.total ?? 0);
  const clearAdvanced = () => navigate({ currency: '', portal: '', activity_from: '', directory_page: 1 });

  useEffect(() => {
    const normalizedSearch = search.trim();
    if (normalizedSearch === (filters.search || '')) return;

    setIsSearching(true);
    const timeout = window.setTimeout(() => {
      router.get(route('account.vendors.index'), { ...filters, search: normalizedSearch, directory_page: 1 }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['vendors', 'filters'],
        onFinish: () => setIsSearching(false),
      });
    }, normalizedSearch ? 300 : 0);

    return () => window.clearTimeout(timeout);
  }, [search, filters.search]);

  return <AuthenticatedLayout breadcrumbs={[{ label: t('Accounting'), url: route('account.index') }, { label: t('Vendors') }]} pageTitle={t('Vendors')} pageActions={<div className="flex gap-2"><TooltipProvider>{[...googleDriveButtons, ...oneDriveButtons, ...dropboxButtons, ...boxButtons].map(button => <div key={button.id}>{button.component}</div>)}</TooltipProvider>{can('create-vendors') && <Button size="sm" onClick={() => setModal({ open: true, mode: 'add' })}><Plus className="mr-2 h-4 w-4" />{t('New vendor')}</Button>}</div>}>
    <Head title={t('Vendors')} />
    <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
      <SummaryCards label={t('Vendor summary')} cards={[
        { label: t('Vendor accounts'), value: vendorTotal, icon: Truck, tone: 'blue', show: vendorTotal > 0 },
        { label: t('Vendors we owe'), value: summary?.owed_vendors ?? 0, icon: WalletCards, tone: 'amber', show: (summary?.owed_vendors ?? 0) > 0 },
        { label: t('Total we owe'), value: formatCurrency(summary?.owed_amount ?? 0), icon: AlertCircle, tone: 'violet', show: Number(summary?.owed_amount ?? 0) > 0 },
        { label: t('Overdue to pay'), value: formatCurrency(summary?.overdue_amount ?? 0), icon: Clock3, tone: 'rose', highlight: true, show: Number(summary?.overdue_amount ?? 0) > 0 },
      ]} />

      <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
        <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
          <form onSubmit={e => { e.preventDefault(); navigate({ directory_page: 1 }); }} className="relative min-w-0 flex-1" role="search"><Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" /><Input value={search} onFocus={() => setSearchFocused(true)} onBlur={() => window.setTimeout(() => setSearchFocused(false), 150)} onChange={e => setSearch(e.target.value)} autoComplete="off" aria-expanded={searchFocused && Boolean(search.trim())} aria-controls="vendor-search-results" placeholder={t('Search vendors by name, code, contact or tax number')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />{isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onMouseDown={e => e.preventDefault()} onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
            {searchFocused && search.trim() && <div id="vendor-search-results" role="listbox" className="absolute left-0 right-0 top-12 z-40 overflow-hidden rounded-xl border bg-background shadow-xl shadow-slate-300/30">
              <div className="flex items-center justify-between border-b bg-slate-50/70 dark:bg-white/5 px-4 py-2 text-xs text-muted-foreground"><span>{isSearching ? t('Searching...') : t('Matching vendors')}</span>{!isSearching && <span>{vendors.total} {t('results')}</span>}</div>
              {!isSearching && vendors.data.slice(0, 7).map(vendor => <button key={vendor.id} type="button" role="option" onMouseDown={e => e.preventDefault()} onClick={() => openView(vendor)} className="flex w-full items-center gap-3 border-b px-4 py-3 text-left transition-colors last:border-0 hover:bg-blue-50/60 dark:hover:bg-blue-950/40 focus:bg-blue-50/60 dark:hover:bg-blue-950/40 focus:outline-none"><span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-xs font-semibold text-blue-700 dark:text-blue-300">{vendor.company_name?.charAt(0).toUpperCase()}</span><span className="min-w-0 flex-1"><span className="block truncate text-sm font-medium text-slate-900 dark:text-slate-100">{vendor.company_name}</span><span className="block truncate text-xs text-slate-500 dark:text-slate-400">{vendor.vendor_code} · {vendor.contact_person_name || t('No primary contact')}</span></span><ChevronRight className="h-4 w-4 shrink-0 text-slate-400" /></button>)}
              {!isSearching && !vendors.data.length && <div className="px-4 py-8 text-center"><p className="text-sm font-medium">{t('No matching vendors')}</p><p className="mt-1 text-xs text-muted-foreground">{t('Try a name, vendor code, email or tax number.')}</p></div>}
            </div>}
          </form>
          <div className="flex flex-wrap items-center gap-2">
            <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort vendors')}</span><select value={filters.sort || 'company_name'} onChange={e => navigate({ sort: e.target.value, directory_page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, label]) => <option key={value} value={value}>{t(`Sort: ${label}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
            <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={filters.direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ direction: filters.direction === 'desc' ? 'asc' : 'desc' })}>{filters.direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{filters.direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
            <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
          </div>
        </div>
        <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Vendor views')}>{views.map(([value, label]) => <button key={value} role="tab" aria-selected={activeView === value} onClick={() => navigate({ view: value, directory_page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}</div>
        {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_auto]">
          <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Currency')}</span><Select value={filters.currency || 'all'} onValueChange={value => navigate({ currency: value === 'all' ? '' : value, directory_page: 1 })}><SelectTrigger aria-label={t('Filter by currency')} className="bg-background"><SelectValue placeholder={t('Any currency')} /></SelectTrigger><SelectContent searchable><SelectItem value="all">{t('Any currency')}</SelectItem>{currencies.map(currency => <SelectItem key={currency.code} value={currency.code}>{currency.name} ({currency.code})</SelectItem>)}</SelectContent></Select></label>
          <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Portal access')}</span><select value={filters.portal || ''} onChange={e => navigate({ portal: e.target.value, directory_page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{t('Any portal state')}</option><option value="enabled">{t('Portal enabled')}</option><option value="disabled">{t('Portal disabled')}</option></select></label>
          <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Activity since')}</span><DatePicker value={filters.activity_from || ''} onChange={value => navigate({ activity_from: value, directory_page: 1 })} placeholder={t('Select activity date')} ariaLabel={t('Activity since')} /></label>
          <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
        </div>}
      </CardContent></Card>

      <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
        <div className="hidden grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,.8fr)_120px_110px_minmax(0,.7fr)_136px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Vendor')}</span><span>{t('Primary contact')}</span><span>{t('Access')}</span><span className="text-right">{t('We owe')}</span><span className="text-right">{t('Overdue')}</span><span>{t('Last activity')}</span><span /></div>
        <div className="divide-y">
          {vendors.data.map(vendor => {
            const portalOn = vendor.user?.is_enable_login && !vendor.user?.is_disable;
            return <div key={vendor.id} role="button" tabIndex={0} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') openView(vendor); }} onClick={() => openView(vendor)} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,.8fr)_120px_110px_minmax(0,.7fr)_136px] xl:items-center xl:px-6 xl:py-4 ${can('view-vendors') ? 'cursor-pointer' : ''}`}>
              <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-sm font-semibold text-blue-700 dark:text-blue-300">{vendor.company_name?.charAt(0).toUpperCase()}</span><div className="min-w-0"><p className="line-clamp-2 break-words font-semibold text-slate-900 dark:text-slate-100 group-hover:text-primary" title={vendor.company_name}>{vendor.company_name}</p><p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{vendor.vendor_code}</p></div></div>
              <div className="min-w-0 text-sm"><p className="truncate font-medium text-slate-700 dark:text-slate-300">{vendor.contact_person_name || t('No primary contact')}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400" title={vendor.contact_person_email || ''}>{vendor.contact_person_email || vendor.contact_person_mobile || t('No contact details')}</p></div>
              <div className="flex flex-wrap items-center gap-2"><span className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium ${portalOn ? 'border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' : 'border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300'}`}><span className={`h-1.5 w-1.5 rounded-full ${portalOn ? 'bg-emerald-500' : 'bg-slate-400'}`} />{portalOn ? t('Portal on') : t('Portal off')}</span>{Boolean(vendor.user?.is_disable) && <span className="inline-flex items-center gap-1.5 rounded-full border border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 px-2.5 py-1 text-xs font-medium text-rose-700 dark:text-rose-300"><span className="h-1.5 w-1.5 rounded-full bg-rose-500" />{t('Disabled')}</span>}</div>
              <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('We owe')}</span><strong className="font-semibold tabular-nums text-slate-900 dark:text-slate-100">{formatCurrency(vendor.outstanding_base || 0)}</strong></div>
              <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Overdue')}</span><strong className={`font-semibold tabular-nums ${Number(vendor.overdue_base) > 0 ? 'text-rose-600 dark:text-rose-300' : 'text-slate-600 dark:text-slate-300'}`}>{formatCurrency(vendor.overdue_base || 0)}</strong></div>
              <div className="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400"><Clock3 className="h-3.5 w-3.5 shrink-0" />{date(vendor.last_activity_at)}</div>
              <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                {can('view-vendor-detail-report') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Vendor report')} aria-label={t('Vendor report')} onClick={() => router.visit(route('account.reports.vendor-detail', vendor.user_id))}><FileText className="h-4 w-4" /></Button>}
                {can('edit-vendors') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit vendor')} onClick={() => setModal({ open: true, mode: 'edit', vendor })}><Edit3 className="h-4 w-4" /></Button>}
                {can('delete-vendors') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete vendor')} onClick={() => openDeleteDialog(vendor.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                {can('view-vendors') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View vendor')} onClick={() => openView(vendor)}><Eye className="h-4 w-4" /></Button>}
              </div>
            </div>;
          })}
          {!vendors.data.length && <div className="p-14 text-center"><Building2 className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No vendors found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or create a new vendor.')}</p>{can('create-vendors') && <Button size="sm" className="mt-4" onClick={() => setModal({ open: true, mode: 'add' })}><Plus className="mr-2 h-4 w-4" />{t('New vendor')}</Button>}</div>}
        </div>
        {vendors.total > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={vendors} onPageChange={page => navigate({ directory_page: page })} /></div>}
      </Card>
    </div>

    <Dialog open={modal.open} onOpenChange={open => { if (open) { setModal(current => ({ ...current, open })); } else { closeModal(); } }}>{modal.mode === 'add' ? <Create onSuccess={closeModal} returnTo={returnTo} /> : modal.vendor ? <Edit vendor={modal.vendor} onSuccess={closeModal} /> : null}</Dialog>
    <Dialog open={!!viewing} onOpenChange={() => setViewing(null)}>{viewing && <View vendor={viewing} />}</Dialog>
    <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title="Delete Vendor" message={deleteState.message} confirmText="Delete" onConfirm={confirmDelete} variant="destructive" />
  </AuthenticatedLayout>;
}
