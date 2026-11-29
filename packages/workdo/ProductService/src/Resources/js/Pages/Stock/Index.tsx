import { useState, useMemo } from 'react';
import { Head, Link, usePage, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { PerPageSelector } from '@/components/ui/per-page-selector';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { Plus, Package, SlidersHorizontal, History } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import NoRecordsFound from '@/components/no-records-found';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

interface StockItem {
    id: number;
    name: string;
    sku: string;
    total_quantity: number;
    warehouse_stocks?: { warehouse_id: number; quantity: number | string }[];
    warehouseStocks?: { warehouse_id: number; quantity: number | string }[];
}

interface Warehouse {
    id: number;
    name: string;
}

interface StockIndexProps {
    stocks: {
        data: StockItem[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number;
        to: number;
    };
    warehouses: Warehouse[];
    auth: {
        user: {
            permissions: string[];
        };
    };
}

interface StockFilters {
    name: string;
}

export default function Index() {
    const { t } = useTranslation();
    const { stocks, warehouses, auth } = usePage<StockIndexProps>().props;
    const urlParams = useMemo(() => new URLSearchParams(window.location.search), []);

    const [filters, setFilters] = useState<StockFilters>({
        name: urlParams.get('name') || ''
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [selectedItem, setSelectedItem] = useState<StockItem | null>(null);
    const [adjustItem, setAdjustItem] = useState<StockItem | null>(null);
    const adjust = useForm({
        product_id: '', warehouse_id: '', type: 'decrease', quantity: '', reason: 'Wastage', notes: '',
    });
    const reasons = ['Stock count correction', 'Wastage', 'Spillage', 'Expired', 'Damaged', 'Stock received', 'Other'];
    const stockIn = (item: StockItem | null, warehouseId: string) => {
        const row = (item?.warehouseStocks ?? item?.warehouse_stocks ?? []).find((w) => String(w.warehouse_id) === warehouseId);
        return Number(Number(row?.quantity ?? 0).toFixed(4));
    };
    const openAdjust = (item: StockItem) => {
        adjust.reset();
        adjust.clearErrors();
        adjust.setData('product_id', String(item.id));
        setAdjustItem(item);
    };
    const closeAdjust = () => { setAdjustItem(null); adjust.reset(); adjust.clearErrors(); };
    const submitAdjust = (e: React.FormEvent) => {
        e.preventDefault();
        adjust.post(route('product-service.stock.adjust'), { preserveScroll: true, onSuccess: closeAdjust });
    };

    const { data, setData, post, processing, errors, reset } = useForm({
        product_id: '',
        warehouse_id: '',
        quantity: ''
    });

    useFlashMessages();

    const handleFilter = () => {
        router.get(route('product-service.stock.index'), {...filters, per_page: perPage}, {
            preserveState: true,
            replace: true
        });
    };

    const openModal = (item: StockItem) => {
        setSelectedItem(item);
        setData('product_id', item.id.toString());
        setIsModalOpen(true);
    };

    const closeModal = () => {
        setIsModalOpen(false);
        setSelectedItem(null);
        reset();
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('product-service.stock.store'), {
            onSuccess: () => {
                closeModal();
            }
        });
    };



    const tableColumns = [
        {
            key: 'name',
            header: t('Name'),
            sortable: false
        },
        {
            key: 'sku',
            header: t('SKU'),
            sortable: false
        },
        {
            key: 'total_quantity',
            header: t('Quantity'),
            sortable: false,
            render: (value: number) => Number(Number(value).toFixed(4)) || 0
        },
        {
            key: 'actions',
            header: t('Actions'),
            render: (_: any, item: StockItem) => (
                <div className="flex gap-1">
                    <TooltipProvider>
                        <Tooltip delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700"
                                    onClick={() => openModal(item)}
                                >
                                    <Plus className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                <p>{t('Add Stock')}</p>
                            </TooltipContent>
                        </Tooltip>
                        <Tooltip delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="h-8 w-8 p-0 text-amber-600 hover:text-amber-700"
                                    onClick={() => openAdjust(item)}
                                >
                                    <SlidersHorizontal className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                <p>{t('Adjust Stock')}</p>
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>
                </div>
            )
        }
    ];

    return (
        <TooltipProvider>
            <AuthenticatedLayout
                breadcrumbs={[
                    {label: t('Product & Service'), url: route('product-service.items.index'), onClick: () => router.visit(route('product-service.items.index'))},
                    {label: t('Product Stock')}
                ]}
                pageTitle={t('Product Stock')}
            >
            <Head title={t('Product Stock')} />

            <div className="flex justify-end mb-3">
                <Button asChild variant="outline" size="sm">
                    <Link href={route('product-service.stock.movements')}><History className="h-4 w-4 mr-2" />{t('Stock Movements')}</Link>
                </Button>
            </div>

            <Card className="shadow-sm">
                {/* Search & Controls Header */}
                <CardContent className="p-6 border-b bg-gray-50/50">
                    <div className="flex items-center justify-between gap-4">
                        <div className="flex-1 max-w-md">
                            <SearchInput
                                value={filters.name}
                                onChange={(value) => setFilters({...filters, name: value})}
                                onSearch={handleFilter}
                                placeholder={t('Search by name...')}
                            />
                        </div>
                        <div className="flex items-center gap-3">
                            <PerPageSelector
                                routeName="product-service.stock.index"
                                filters={filters}
                            />
                        </div>
                    </div>
                </CardContent>

                {/* Table Content */}
                <CardContent className="p-0">
                    <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[70vh] rounded-none w-full">
                        <DataTable
                            data={stocks.data}
                            columns={tableColumns}
                            className="rounded-none"
                            emptyState={
                                <NoRecordsFound
                                    icon={Package}
                                    title={t('No stock found')}
                                    description={t('No product stock records available.')}
                                    hasFilters={!!filters.name}
                                    className="h-auto"
                                />
                            }
                        />
                    </div>
                </CardContent>

                {/* Pagination Footer */}
                <CardContent className="px-4 py-2 border-t bg-gray-50/30">
                    <Pagination
                        data={stocks}
                        routeName="product-service.stock.index"
                        filters={{...filters, per_page: perPage}}
                    />
                </CardContent>
            </Card>

            </AuthenticatedLayout>

            <Dialog open={isModalOpen} onOpenChange={setIsModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('Add Stock')}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div>
                            <Label className="text-sm font-medium text-gray-700">{t('Product Name')}</Label>
                            <div className="px-3 py-2 bg-gray-50 border rounded-md text-gray-900">
                                {selectedItem?.name || ''}
                            </div>
                        </div>
                        <div>
                            <Label className="text-sm font-medium text-gray-700">{t('SKU')}</Label>
                            <div className="px-3 py-2 bg-gray-50 border rounded-md text-gray-900">
                                {selectedItem?.sku || ''}
                            </div>
                        </div>
                        <div>
                            <Label htmlFor="warehouse_id">{t('Warehouse')}</Label>
                            <Select value={data.warehouse_id} onValueChange={(value) => setData('warehouse_id', value)}>
                                <SelectTrigger>
                                    <SelectValue placeholder={t('Select warehouse')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {warehouses.map((warehouse) => (
                                        <SelectItem key={warehouse.id} value={warehouse.id.toString()}>
                                            {warehouse.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {errors.warehouse_id && <p className="text-sm text-red-600">{errors.warehouse_id}</p>}
                        </div>
                        <div>
                            <Label htmlFor="quantity">{t('Quantity')}</Label>
                            <Input
                                id="quantity"
                                type="number"
                                min="0"
                                step="any"
                                value={data.quantity}
                                onChange={(e) => setData('quantity', e.target.value)}
                                placeholder={t('Enter quantity')}
                            />
                            {errors.quantity && <p className="text-sm text-red-600">{errors.quantity}</p>}
                        </div>
                        <div className="flex justify-end gap-2 pt-4">
                            <Button type="button" variant="outline" onClick={closeModal}>
                                {t('Cancel')}
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing ? t('Creating...') : t('Create')}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
            <Dialog open={adjustItem !== null} onOpenChange={(open) => !open && closeAdjust()}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('Adjust Stock')}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={submitAdjust} className="space-y-4">
                        <div>
                            <Label>{t('Product Name')}</Label>
                            <div className="px-3 py-2 bg-gray-50 border rounded-md text-gray-900">{adjustItem?.name}</div>
                        </div>
                        <div>
                            <Label>{t('Warehouse')}</Label>
                            <Select value={adjust.data.warehouse_id} onValueChange={(v) => adjust.setData('warehouse_id', v)}>
                                <SelectTrigger><SelectValue placeholder={t('Select warehouse')} /></SelectTrigger>
                                <SelectContent>
                                    {warehouses.map((w) => <SelectItem key={w.id} value={w.id.toString()}>{w.name}</SelectItem>)}
                                </SelectContent>
                            </Select>
                            {adjust.errors.warehouse_id && <p className="text-sm text-red-600">{adjust.errors.warehouse_id}</p>}
                            {adjust.data.warehouse_id && (
                                <p className="text-xs text-muted-foreground mt-1">{t('Currently in stock')}: {stockIn(adjustItem, adjust.data.warehouse_id)}</p>
                            )}
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <Label>{t('Adjustment')}</Label>
                                <Select value={adjust.data.type} onValueChange={(v) => adjust.setData('type', v)}>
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
                                <Input type="number" min="0" step="any" value={adjust.data.quantity} onChange={(e) => adjust.setData('quantity', e.target.value)} />
                            </div>
                        </div>
                        {adjust.errors.quantity && <p className="text-sm text-red-600">{adjust.errors.quantity}</p>}
                        <div>
                            <Label>{t('Reason')}</Label>
                            <Select value={adjust.data.reason} onValueChange={(v) => adjust.setData('reason', v)}>
                                <SelectTrigger><SelectValue /></SelectTrigger>
                                <SelectContent>{reasons.map((r) => <SelectItem key={r} value={r}>{t(r)}</SelectItem>)}</SelectContent>
                            </Select>
                        </div>
                        <div>
                            <Label>{t('Notes')}</Label>
                            <Input value={adjust.data.notes} onChange={(e) => adjust.setData('notes', e.target.value)} placeholder={t('Optional')} />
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
        </TooltipProvider>
    );
}
