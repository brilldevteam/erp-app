import { useEffect, useState } from 'react';
import { Head, Link, usePage, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, Boxes, History, Package, PackageCheck, Plus, SlidersHorizontal } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { EmptyList, IconTile, ListToolbar, Pill, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';

interface StockItem {
    id: number;
    name: string;
    sku: string;
    unit_name: string | null;
    total_quantity: number;
    warehouse_stocks?: { warehouse_id: number; quantity: number | string }[];
    warehouseStocks?: { warehouse_id: number; quantity: number | string }[];
}

interface Warehouse {
    id: number;
    name: string;
}

interface StockIndexProps {
    stocks: { data: StockItem[]; current_page: number; last_page: number; per_page: number; total: number; from: number; to: number };
    warehouses: Warehouse[];
    summary: { total: number; in_stock: number; out_of_stock: number };
    filters: { search: string; view: string; sort: string; direction: 'asc' | 'desc' };
    auth: { user: { permissions: string[] } };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.8fr)_minmax(0,1fr)_170px_130px_120px]';
const sorts: Array<[string, string]> = [['name', 'Name'], ['quantity', 'Quantity']];
const reasons = ['Stock count correction', 'Wastage', 'Spillage', 'Expired', 'Damaged', 'Stock received', 'Other'];
const round4 = (value: number | string) => Number(Number(value).toFixed(4)) || 0;

export default function Index() {
    const { t } = useTranslation();
    const { stocks, warehouses, summary, filters, auth } = usePage<StockIndexProps>().props;
    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));

    const [search, setSearch] = useState(filters.search || '');
    const [isSearching, setIsSearching] = useState(false);
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [selectedItem, setSelectedItem] = useState<StockItem | null>(null);
    const [adjustItem, setAdjustItem] = useState<StockItem | null>(null);

    useFlashMessages();

    const navigate = (extra: Record<string, string | number>) =>
        router.get(route('product-service.stock.index'), { ...filters, ...extra }, { preserveState: true, replace: true });

    // Live search, like the other list pages.
    useEffect(() => {
        const term = search.trim();
        if (term === (filters.search || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('product-service.stock.index'), { ...filters, search: term, page: 1 }, {
                preserveState: true, preserveScroll: true, replace: true, only: ['stocks', 'filters'], onFinish: () => setIsSearching(false),
            });
        }, term ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    // Add stock
    const { data, setData, post, processing, errors, reset } = useForm({ product_id: '', warehouse_id: '', quantity: '' });
    const openModal = (item: StockItem) => { setSelectedItem(item); setData('product_id', item.id.toString()); setIsModalOpen(true); };
    const closeModal = () => { setIsModalOpen(false); setSelectedItem(null); reset(); };
    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('product-service.stock.store'), { onSuccess: () => closeModal() });
    };

    // Adjust stock
    const adjust = useForm({ product_id: '', warehouse_id: '', type: 'decrease', quantity: '', reason: 'Wastage', notes: '' });
    const stockIn = (item: StockItem | null, warehouseId: string) => {
        const row = (item?.warehouseStocks ?? item?.warehouse_stocks ?? []).find(w => String(w.warehouse_id) === warehouseId);
        return round4(row?.quantity ?? 0);
    };
    const openAdjust = (item: StockItem) => { adjust.reset(); adjust.clearErrors(); adjust.setData('product_id', String(item.id)); setAdjustItem(item); };
    const closeAdjust = () => { setAdjustItem(null); adjust.reset(); adjust.clearErrors(); };
    const submitAdjust = (e: React.FormEvent) => {
        e.preventDefault();
        adjust.post(route('product-service.stock.adjust'), { preserveScroll: true, onSuccess: closeAdjust });
    };

    return (
        <>
            <AuthenticatedLayout
                breadcrumbs={[
                    { label: t('Product & Service'), url: route('product-service.items.index'), onClick: () => router.visit(route('product-service.items.index')) },
                    { label: t('Product Stock') },
                ]}
                pageTitle={t('Product Stock')}
                pageActions={<Button asChild size="sm" variant="outline"><Link href={route('product-service.stock.movements')}><History className="mr-2 h-4 w-4" />{t('Stock Movements')}</Link></Button>}
            >
                <Head title={t('Product Stock')} />
                <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                    <SummaryCards label={t('Stock summary')} cards={[
                        { label: t('Items'), value: summary.total, icon: Boxes, tone: 'blue', show: summary.total > 0 },
                        { label: t('In stock'), value: summary.in_stock, icon: PackageCheck, tone: 'emerald', show: summary.in_stock > 0 },
                        { label: t('Out of stock'), value: summary.out_of_stock, icon: AlertTriangle, tone: 'amber', highlight: true, show: summary.out_of_stock > 0 },
                    ]} />

                    <ListToolbar
                        searchValue={search}
                        onSearchChange={setSearch}
                        onSubmit={() => navigate({ search: search.trim(), page: 1 })}
                        searching={isSearching}
                        searchPlaceholder={t('Search items by name or code')}
                        sorts={sorts}
                        sort={filters.sort}
                        direction={filters.direction}
                        sortLabel={t('Sort stock')}
                        onSort={value => navigate({ sort: value, page: 1 })}
                        onDirection={() => navigate({ direction: filters.direction === 'desc' ? 'asc' : 'desc' })}
                        tabs={[
                            { value: 'all', label: t('All items') },
                            { value: 'in', label: t('In stock') },
                            { value: 'out', label: t('Out of stock') },
                        ]}
                        activeTab={filters.view}
                        onTab={value => navigate({ view: value, page: 1 })}
                        tabsLabel={t('Stock views')}
                    />

                    <TableCard
                        gridClass={GRID}
                        headers={[{ label: t('Item') }, { label: t('Code') }, { label: t('Quantity'), right: true }, { label: t('Status') }, { label: '' }]}
                        isEmpty={!stocks.data.length}
                        empty={<EmptyList icon={Boxes} title={t('No stock items found')} description={search || filters.view !== 'all' ? t('Adjust your search or filters.') : t('Items with stock will be listed here.')} />}
                        footer={stocks.total > 0 ? <Pagination data={stocks} onPageChange={page => navigate({ page })} /> : undefined}
                    >
                        {stocks.data.map(item => {
                            const quantity = round4(item.total_quantity);
                            return (
                                <TableRow key={item.id} gridClass={GRID}>
                                    <div className="flex min-w-0 items-center gap-3.5">
                                        <IconTile icon={Package} tone={quantity > 0 ? 'blue' : 'slate'} />
                                        <RowTitle title={item.name} />
                                    </div>
                                    <div className="flex justify-between text-sm text-slate-600 dark:text-slate-300 xl:block"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Code')}</span><span className="truncate">{item.sku || '-'}</span></div>
                                    <div className="flex justify-between text-sm xl:block xl:text-right">
                                        <span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Quantity')}</span>
                                        <strong className="whitespace-nowrap font-semibold tabular-nums text-slate-900 dark:text-slate-100">{quantity.toLocaleString(undefined, { maximumFractionDigits: 4 })} <span className="font-medium text-slate-500 dark:text-slate-400">{item.unit_name ?? ''}</span></strong>
                                    </div>
                                    <div>{quantity > 0 ? <Pill tone="emerald">{t('In stock')}</Pill> : <Pill tone="amber">{t('Out of stock')}</Pill>}</div>
                                    <RowActions>
                                        {can('create-stock') && (
                                            <>
                                                <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-blue-50 dark:hover:bg-blue-950/40" title={t('Add Stock')} aria-label={t('Add Stock')} onClick={() => openModal(item)}>
                                                    <Plus className="h-4 w-4 text-blue-600 dark:text-blue-300" />
                                                </Button>
                                                <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-amber-50 dark:hover:bg-amber-950/40" title={t('Adjust Stock')} aria-label={t('Adjust Stock')} onClick={() => openAdjust(item)}>
                                                    <SlidersHorizontal className="h-4 w-4 text-amber-600 dark:text-amber-300" />
                                                </Button>
                                            </>
                                        )}
                                    </RowActions>
                                </TableRow>
                            );
                        })}
                    </TableCard>
                </div>
            </AuthenticatedLayout>

            <Dialog open={isModalOpen} onOpenChange={setIsModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('Add Stock')}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div>
                            <Label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Product Name')}</Label>
                            <div className="px-3 py-2 bg-gray-50 dark:bg-white/5 border rounded-md text-gray-900 dark:text-slate-100">{selectedItem?.name || ''}</div>
                        </div>
                        <div>
                            <Label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('SKU')}</Label>
                            <div className="px-3 py-2 bg-gray-50 dark:bg-white/5 border rounded-md text-gray-900 dark:text-slate-100">{selectedItem?.sku || ''}</div>
                        </div>
                        <div>
                            <Label htmlFor="warehouse_id">{t('Warehouse')}</Label>
                            <Select value={data.warehouse_id} onValueChange={value => setData('warehouse_id', value)}>
                                <SelectTrigger><SelectValue placeholder={t('Select warehouse')} /></SelectTrigger>
                                <SelectContent>
                                    {warehouses.map(warehouse => <SelectItem key={warehouse.id} value={warehouse.id.toString()}>{warehouse.name}</SelectItem>)}
                                </SelectContent>
                            </Select>
                            {errors.warehouse_id && <p className="text-sm text-red-600 dark:text-red-300">{errors.warehouse_id}</p>}
                        </div>
                        <div>
                            <Label htmlFor="quantity">{t('Quantity')}{selectedItem?.unit_name ? ` (${selectedItem.unit_name})` : ''}</Label>
                            <Input id="quantity" type="number" min="0" step="any" value={data.quantity} onChange={e => setData('quantity', e.target.value)} placeholder={t('Enter quantity')} />
                            {errors.quantity && <p className="text-sm text-red-600 dark:text-red-300">{errors.quantity}</p>}
                        </div>
                        <div className="flex justify-end gap-2 pt-4">
                            <Button type="button" variant="outline" onClick={closeModal}>{t('Cancel')}</Button>
                            <Button type="submit" disabled={processing}>{processing ? t('Creating...') : t('Create')}</Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={adjustItem !== null} onOpenChange={open => !open && closeAdjust()}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('Adjust Stock')}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={submitAdjust} className="space-y-4">
                        <div>
                            <Label>{t('Product Name')}</Label>
                            <div className="px-3 py-2 bg-gray-50 dark:bg-white/5 border rounded-md text-gray-900 dark:text-slate-100">{adjustItem?.name}</div>
                        </div>
                        <div>
                            <Label>{t('Warehouse')}</Label>
                            <Select value={adjust.data.warehouse_id} onValueChange={v => adjust.setData('warehouse_id', v)}>
                                <SelectTrigger><SelectValue placeholder={t('Select warehouse')} /></SelectTrigger>
                                <SelectContent>
                                    {warehouses.map(w => <SelectItem key={w.id} value={w.id.toString()}>{w.name}</SelectItem>)}
                                </SelectContent>
                            </Select>
                            {adjust.errors.warehouse_id && <p className="text-sm text-red-600 dark:text-red-300">{adjust.errors.warehouse_id}</p>}
                            {adjust.data.warehouse_id && (
                                <p className="text-xs text-muted-foreground mt-1">{t('Currently in stock')}: {stockIn(adjustItem, adjust.data.warehouse_id)}</p>
                            )}
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <Label>{t('Adjustment')}</Label>
                                <Select value={adjust.data.type} onValueChange={v => adjust.setData('type', v)}>
                                    <SelectTrigger><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="decrease">{t('Take out (decrease)')}</SelectItem>
                                        <SelectItem value="increase">{t('Add (increase)')}</SelectItem>
                                        <SelectItem value="set">{t('Set to counted quantity')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label>{adjust.data.type === 'set' ? t('Counted quantity') : t('Quantity')}</Label>
                                <Input type="number" min="0" step="any" value={adjust.data.quantity} onChange={e => adjust.setData('quantity', e.target.value)} />
                            </div>
                        </div>
                        {adjust.errors.quantity && <p className="text-sm text-red-600 dark:text-red-300">{adjust.errors.quantity}</p>}
                        <div>
                            <Label>{t('Reason')}</Label>
                            <Select value={adjust.data.reason} onValueChange={v => adjust.setData('reason', v)}>
                                <SelectTrigger><SelectValue /></SelectTrigger>
                                <SelectContent>{reasons.map(r => <SelectItem key={r} value={r}>{t(r)}</SelectItem>)}</SelectContent>
                            </Select>
                        </div>
                        <div>
                            <Label>{t('Notes')}</Label>
                            <Input value={adjust.data.notes} onChange={e => adjust.setData('notes', e.target.value)} placeholder={t('Optional')} />
                        </div>
                        <div className="flex justify-end gap-2 pt-2">
                            <Button type="button" variant="outline" onClick={closeAdjust}>{t('Cancel')}</Button>
                            <Button type="submit" disabled={adjust.processing || !adjust.data.warehouse_id || adjust.data.quantity === ''}>
                                {adjust.processing ? t('Saving...') : t('Save adjustment')}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
