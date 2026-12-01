import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, Boxes, ChevronDown, Edit, Filter, LoaderCircle, Mail, MapPin, Phone, Plus, PowerOff, Search, Trash2, Warehouse as WarehouseIcon, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Dialog } from '@/components/ui/dialog';
import { Pagination } from '@/components/ui/pagination';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { usePageButtons } from '@/hooks/usePageButtons';
import Create from './create';
import EditWarehouse from './edit';

const sorts = [['created_at', 'Date added'], ['name', 'Name'], ['city', 'City'], ['stock_products_count', 'Products in stock']];
const filterKeys = ['city'];
const units = (value: any) => Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });

function Pill({ active, t }: { active: boolean; t: (key: string) => string }) {
    const tone = active
        ? ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500']
        : ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'];
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{active ? t('Active') : t('Inactive')}</span>;
}

export default function Index() {
    const { t } = useTranslation();
    const { warehouses, summary, cities = [], auth }: any = usePage().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.search || filters.name || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key]).length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const [creating, setCreating] = useState(false);
    const [editing, setEditing] = useState<any>(null);
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'warehouses.destroy', defaultMessage: t('Are you sure you want to delete this warehouse?') });
    const pageButtons = usePageButtons('warehouseBtn', 'Test data');
    const dropboxBtn = usePageButtons('dropboxBtn', { module: 'Warehouse', settingKey: 'Dropbox Warehouse' });
    const boxBtn = usePageButtons('boxBtn', { module: 'Warehouse', settingKey: 'Box Warehouse' });
    useFlashMessages();

    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const rows = (warehouses?.data || []) as any[];
    const total = Number(summary?.total ?? warehouses?.total ?? 0);
    const activeView = filters.is_active ?? '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || (filters.sort ? 'asc' : 'desc');
    // "name" is the old search parameter; the page now always sends "search".
    const navigate = (extra: Record<string, string | number>) => router.get(route('warehouses.index'), { ...filters, name: '', search: search.trim(), ...extra }, { preserveState: true, replace: true });
    const views: Array<[string, string]> = [['', 'All warehouses'], ['1', 'Active'], ['0', 'Inactive']];

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.search || filters.name || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('warehouses.index'), { ...filters, name: '', search: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['warehouses'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const extraButtons = [...pageButtons, ...dropboxBtn, ...boxBtn];
    const pageActions = (can('create-warehouses') || extraButtons.length > 0) ? <div className="flex gap-2">
        {extraButtons.map((button: any) => <div key={button.id}>{button.component}</div>)}
        {can('create-warehouses') && <Button size="sm" onClick={() => setCreating(true)}><Plus className="mr-2 h-4 w-4" />{t('New warehouse')}</Button>}
    </div> : undefined;

    const grid = 'xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,.9fr)_104px_84px]';

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Warehouses') }]} pageTitle={t('Warehouses')} pageActions={pageActions}>
        <Head title={t('Warehouses')} />
        <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
            <SummaryCards label={t('Warehouse summary')} cards={[
                { label: t('Warehouses'), value: total, icon: WarehouseIcon, tone: 'blue', show: total > 0 },
                { label: t('Active'), value: summary?.active ?? 0, icon: WarehouseIcon, tone: 'emerald', show: (summary?.active ?? 0) > 0 && (summary?.active ?? 0) !== total },
                { label: t('Inactive'), value: summary?.inactive ?? 0, icon: PowerOff, tone: 'amber', show: (summary?.inactive ?? 0) > 0 },
                { label: t('Holding stock'), value: summary?.with_stock ?? 0, icon: Boxes, tone: 'violet', show: (summary?.with_stock ?? 0) > 0 },
            ]} />

            <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                    <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                        <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                        <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search by name, address, city, phone or email')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                        {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                    </form>
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort warehouses')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-52">{sorts.map(([value, text]) => <option key={value} value={value}>{t(`Sort: ${text}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                        <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                        <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                    </div>
                </div>
                <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Warehouse views')}>{views.map(([value, text]) => <button key={text} role="tab" aria-selected={activeView === value} onClick={() => navigate({ is_active: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(text)}</button>)}</div>
                {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[minmax(0,320px)_auto]">
                    <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('City')}</span><select value={filters.city || ''} onChange={e => navigate({ city: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{t('Any city')}</option>{(cities as string[]).map(city => <option key={city} value={city}>{city}</option>)}</select></label>
                    <Button variant="ghost" className="self-end justify-self-start text-muted-foreground" onClick={() => navigate({ city: '', page: 1 })} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                </div>}
            </CardContent></Card>

            <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                <div className={`hidden gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid ${grid}`}><span>{t('Warehouse')}</span><span>{t('Address')}</span><span>{t('Contact')}</span><span>{t('Stock')}</span><span>{t('Status')}</span><span /></div>
                <div className="divide-y">
                    {rows.map(warehouse => {
                        const products = Number(warehouse.stock_products_count || 0);
                        const place = [warehouse.city, warehouse.zip_code].filter(Boolean).join(' ');
                        const edit = () => { if (can('edit-warehouses')) setEditing(warehouse); };
                        return <div key={warehouse.id} role={can('edit-warehouses') ? 'button' : undefined} tabIndex={can('edit-warehouses') ? 0 : undefined} onClick={edit} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') edit(); }} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:items-center xl:px-6 xl:py-4 ${can('edit-warehouses') ? 'cursor-pointer' : ''} ${grid}`}>
                            <div className="flex min-w-0 items-center gap-3"><span className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border ${warehouse.is_active ? 'border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300' : 'border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-400'}`}><WarehouseIcon className="h-4 w-4" /></span><p className="min-w-0 break-words font-semibold leading-snug text-slate-900 dark:text-slate-100 group-hover:text-primary">{warehouse.name}</p></div>
                            <div className="min-w-0 text-sm text-slate-700 dark:text-slate-300"><p className="flex min-w-0 items-start gap-2"><MapPin className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="min-w-0 break-words">{warehouse.address || t('No address')}{place && <span className="block text-xs text-slate-500 dark:text-slate-400">{place}</span>}</span></p></div>
                            <div className="min-w-0 space-y-1 text-sm text-slate-700 dark:text-slate-300">{warehouse.phone && <p className="flex min-w-0 items-center gap-2"><Phone className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="min-w-0 break-words">{warehouse.phone}</span></p>}{warehouse.email && <p className="flex min-w-0 items-center gap-2 text-xs text-slate-500 dark:text-slate-400"><Mail className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="min-w-0 break-all">{warehouse.email}</span></p>}{!warehouse.phone && !warehouse.email && <p className="text-xs text-slate-500 dark:text-slate-400">{t('No contact details')}</p>}</div>
                            <div className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><Boxes className="h-3.5 w-3.5 shrink-0 text-slate-400" />{products > 0 ? <span><span className="font-medium text-slate-900 dark:text-slate-100">{products} {products === 1 ? t('product') : t('products')}</span><span className="block text-xs text-slate-500 dark:text-slate-400">{units(warehouse.stock_units)} {t('units')}</span></span> : <span className="text-slate-500 dark:text-slate-400">{t('No stock')}</span>}</div>
                            <div className="min-w-0"><Pill active={Boolean(warehouse.is_active)} t={t} /></div>
                            <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                {can('edit-warehouses') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit warehouse')} onClick={() => setEditing(warehouse)}><Edit className="h-4 w-4" /></Button>}
                                {can('delete-warehouses') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete warehouse')} onClick={() => openDeleteDialog(warehouse.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                            </div>
                        </div>;
                    })}
                    {!rows.length && <div className="p-14 text-center"><WarehouseIcon className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No warehouses found')}</p><p className="mt-1 text-sm text-muted-foreground">{search || activeView || activeFilterCount ? t('Adjust your search or filters.') : t('Get started by creating your first warehouse.')}</p>{can('create-warehouses') && <Button size="sm" className="mt-4" onClick={() => setCreating(true)}><Plus className="mr-2 h-4 w-4" />{t('New warehouse')}</Button>}</div>}
                </div>
                {(warehouses?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={warehouses} onPageChange={page => navigate({ page })} /></div>}
            </Card>
        </div>

        <Dialog open={creating} onOpenChange={setCreating}>
            {creating && <Create onSuccess={() => setCreating(false)} />}
        </Dialog>
        <Dialog open={!!editing} onOpenChange={() => setEditing(null)}>
            {editing && <EditWarehouse data={editing} warehouse={editing} onSuccess={() => setEditing(null)} />}
        </Dialog>
        <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Warehouse')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
    </AuthenticatedLayout>;
}
