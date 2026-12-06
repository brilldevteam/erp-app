import { useState, useMemo, useEffect, useRef } from 'react';
import { Head, usePage, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { PerPageSelector } from '@/components/ui/per-page-selector';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { Plus, Package, ArrowLeft } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import NoRecordsFound from '@/components/no-records-found';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { getImagePath } from '@/utils/helpers';

interface StockItem {
    id: number;
    name: string;
    category?: { id: number; name: string } | null;
    sku: string;
    warehouse?: string;
    total_quantity: number;
    status?: 'In Stock' | 'Low Stock' | 'Out of Stock';
    image?: string | null;
}

interface Warehouse {
    id: number;
    name: string;
}

interface Activity {
    id: number;
    type: 'add' | 'remove';
    quantity: number;
    product_name: string;
    created_at: string;
    user_name: string;
}

interface WarehouseStock {
    warehouse_name: string;
    quantity: number;
}

interface Product {
    id: number;
    name: string;
    image?: string | null;
    sku?: string;
    unit?: string | null;
    warehouse_stocks?: WarehouseStock[];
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
    activities: Activity[];
    products: Product[];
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
    const { stocks, warehouses, activities, products, auth } = usePage<StockIndexProps>().props;
    const urlParams = useMemo(() => new URLSearchParams(window.location.search), []);

    const [filters, setFilters] = useState<StockFilters>({
        name: urlParams.get('name') || ''
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [selectedProduct, setSelectedProduct] = useState<Product | null>(null);
    const [selectedItem, setSelectedItem] = useState<StockItem | null>(null);
    const [allProducts, setAllProducts] = useState<Product[]>(products);
    const formCardRef = useRef<HTMLDivElement>(null);

    const handleProductChange = (productId: string) => {
        setData('product_id', productId);
        const product = allProducts?.find(p => p.id.toString() === productId) || null;
        setSelectedProduct(product || null);
    };

    const { data, setData, post, processing, errors, reset } = useForm({
        product_id: '',
        warehouse_id: '',
        quantity: ''
    });

    useFlashMessages();

    useEffect(() => {
        const productIdParam = urlParams.get('product_id');
        if (productIdParam) {
            const product = allProducts?.find(p => p.id.toString() === productIdParam) || null;
            if (product) {
                setData('product_id', productIdParam);
                setSelectedProduct(product);
            }
        }
    }, []);

    const handleFilter = () => {
        router.get(route('product-service.stock.index'), {...filters, per_page: perPage}, {
            preserveState: true,
            replace: true
        });
    };

    const openModal = (item: StockItem) => {
        setSelectedItem(item);
        setData('product_id', item.id.toString());
        const product = allProducts?.find(p => p.id === item.id) || null;
        setSelectedProduct(product);

        if (typeof window !== 'undefined' && window.innerWidth < 1280 && formCardRef.current) {
            formCardRef.current.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    };

    const closeModal = () => {
        setSelectedItem(null);
        reset();
        setSelectedProduct(null);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('product-service.stock.store'), {
            onSuccess: async () => {
                // Refresh the product warehouse stocks from API
                try {
                    const response = await fetch(route('api.product-service.items.index'));
                    const updatedProducts = await response.json();
                    setAllProducts(updatedProducts);
                    
                    // Update selected product with new data immediately
                    if (data.product_id) {
                        const updatedProduct = updatedProducts.find((p: any) => p.id.toString() === data.product_id);
                        if (updatedProduct) {
                            setSelectedProduct(updatedProduct);
                        }
                    }
                    
                    // Reset form fields
                    setData('warehouse_id', '');
                    setData('quantity', '');
                } catch (err) {
                    console.error('Error refreshing products:', err);
                }
            }
        });
    };

    const getStatusBadge = (quantity: number) => {
        if (quantity === 0) {
            return <span className="px-2.5 py-1 bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-300 text-xs font-medium rounded-full whitespace-nowrap inline-block">{t('Out of Stock')}</span>;
        } else if (quantity <= 50) {
            return <span className="px-2.5 py-1 bg-orange-100 dark:bg-orange-900/30 text-orange-700 dark:text-orange-300 text-xs font-medium rounded-full whitespace-nowrap inline-block">{t('Low Stock')}</span>;
        }
        return <span className="px-2.5 py-1 bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-300 text-xs font-medium rounded-full whitespace-nowrap inline-block">{t('In Stock')}</span>;
    };

    const formatDate = (dateString: string) => {
        const date = new Date(dateString);
        return date.toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' }) + ', ' + date.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' });
    };

    const tableColumns = [
        {
            key: 'name',
            header: t('Product Name'),
            sortable: false,
            className: 'min-w-[160px] sm:min-w-[200px]',
            render: (value: string, item: StockItem) => {
                const imageUrl = item.image ? getImagePath(item.image) : null;
                return (
                    <div className="flex items-center gap-2.5 min-w-0">
                        <div className="flex-shrink-0 flex items-center justify-center h-8 w-8 bg-gray-100 dark:bg-slate-800 rounded overflow-hidden">
                            {imageUrl ? (
                                <img 
                                    src={imageUrl} 
                                    alt={value} 
                                    className="h-8 w-8 object-cover" 
                                    onError={(e) => {
                                        const target = e.target as HTMLImageElement;
                                        target.style.display = 'none';
                                        const fallback = target.nextElementSibling as HTMLElement;
                                        if (fallback) fallback.classList.remove('hidden');
                                    }}
                                />
                            ) : null}
                            <div className={imageUrl ? 'hidden' : 'flex items-center justify-center h-8 w-8'}>
                                <Package className="h-4 w-4 text-gray-600 dark:text-gray-400" />
                            </div>
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="font-medium text-gray-900 dark:text-gray-100 line-clamp-1 break-words" title={String(value)}>{String(value)}</p>
                            <p className="text-xs text-gray-500 dark:text-gray-400 truncate">
                                {item.category?.name ? String(item.category.name) : t('Uncategorized')}
                            </p>
                        </div>
                    </div>
                );
            }
        },
        {
            key: 'sku',
            header: t('SKU'),
            sortable: false,
            className: 'min-w-[90px]',
            render: (value: string) => (
                <p className="text-sm text-gray-700 dark:text-gray-300 whitespace-nowrap">{String(value || '-')}</p>
            )
        },
        {
            key: 'total_quantity',
            header: t('Quantity'),
            sortable: false,
            className: 'min-w-[80px]',
            render: (value: number) => (
                <p className="text-sm font-semibold text-gray-900 dark:text-gray-100 whitespace-nowrap">{String(Math.floor(value) || 0)}</p>
            )
        },
        {
            key: 'status',
            header: t('Status'),
            sortable: false,
            className: 'min-w-[100px]',
            render: (_: any, item: StockItem) => getStatusBadge(item.total_quantity)
        },
        {
            key: 'actions',
            header: t('Actions'),
            className: 'w-[70px] min-w-[70px] text-end',
            render: (_: any, item: StockItem) => (
                <TooltipProvider>
                    <Tooltip delayDuration={0}>
                        <TooltipTrigger asChild>
                            <Button
                                variant="ghost"
                                size="sm"
                                className="h-8 w-8 p-0 text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300 hover:bg-blue-50 dark:hover:bg-blue-950/50"
                                onClick={() => openModal(item)}
                            >
                                <Plus className="h-4 w-4" />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>
                            <p>{t('Add Stock')}</p>
                        </TooltipContent>
                    </Tooltip>
                </TooltipProvider>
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
                pageActions={
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => router.visit(route('product-service.items.index'))}
                        className="gap-1.5"
                    >
                        <ArrowLeft className="h-3.5 w-3.5 rtl:rotate-180" />
                        <span>{t('Back')}</span>
                    </Button>
                }
            >
            <Head title={t('Product Stock')} />

            <div className="grid grid-cols-1 xl:grid-cols-12 gap-4 sm:gap-6">
                {/* Main Content - Table */}
                <div className="xl:col-span-8 2xl:col-span-9 min-w-0">
                    <Card className="shadow-sm border-gray-200 dark:border-slate-800 dark:bg-slate-900">
                        {/* Search & Controls Header */}
                        <CardContent className="p-3 sm:p-4 lg:p-6 border-b border-gray-200 dark:border-slate-800 bg-gray-50/50 dark:bg-slate-800/50">
                            <div className="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 sm:gap-4">
                                <div className="flex-1 min-w-0 sm:max-w-md">
                                    <SearchInput
                                        value={filters.name}
                                        onChange={(value) => setFilters({...filters, name: value})}
                                        onSearch={handleFilter}
                                        placeholder={t('Search by product name or SKU...')}
                                        className="w-full"
                                    />
                                </div>
                                <div className="flex items-center justify-between sm:justify-end gap-3 flex-shrink-0">
                                    <PerPageSelector
                                        routeName="product-service.stock.index"
                                        filters={filters}
                                    />
                                </div>
                            </div>
                        </CardContent>

                        {/* Table Content */}
                        <CardContent className="p-0">
                            <div className="overflow-x-auto overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 dark:scrollbar-thumb-slate-600 scrollbar-track-gray-100 dark:scrollbar-track-slate-800 max-h-[70vh] rounded-none w-full">
                                <DataTable
                                    data={stocks.data}
                                    columns={tableColumns}
                                    className="rounded-none border-0 shadow-none"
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
                        <CardContent className="px-3 sm:px-4 py-2 border-t border-gray-200 dark:border-slate-800 bg-gray-50/30 dark:bg-slate-800/30">
                            <Pagination
                                data={stocks}
                                routeName="product-service.stock.index"
                                filters={{...filters, per_page: perPage}}
                            />
                        </CardContent>
                    </Card>
                </div>

                {/* Sidebar - Add Stock Form */}
                <div ref={formCardRef} className="xl:col-span-4 2xl:col-span-3 min-w-0 space-y-4 sm:space-y-6">
                    {/* Add New Stock Card */}
                    <Card className="shadow-sm border-gray-200 dark:border-slate-800 dark:bg-slate-900">
                        <CardContent className="p-4 sm:p-5 xl:p-6">
                            <div className="flex items-center justify-between mb-4">
                                <h3 className="text-base sm:text-lg font-semibold text-gray-900 dark:text-gray-100">{t('Add New Stock')}</h3>
                                <button
                                    type="button"
                                    onClick={() => closeModal()}
                                    className="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 p-1 rounded-md transition-colors"
                                    aria-label={t('Reset')}
                                >
                                    ✕
                                </button>
                            </div>
                            
                            {selectedProduct && (
                                <>
                                    {/* Product Information Section */}
                                    <div className="mb-5 pb-5 border-b border-gray-200 dark:border-slate-800">
                                        <h4 className="text-xs sm:text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">{t('Product Information')}</h4>
                                        <div className="flex gap-3 sm:gap-4 items-center">
                                            <div className="flex-shrink-0 h-14 w-14 sm:h-16 sm:w-16 bg-gray-100 dark:bg-slate-800 rounded-lg overflow-hidden flex items-center justify-center">
                                                {selectedProduct.image ? (
                                                    <img
                                                        src={getImagePath(selectedProduct.image)}
                                                        alt={selectedProduct.name}
                                                        className="h-14 w-14 sm:h-16 sm:w-16 object-cover"
                                                        onError={(e) => {
                                                            const target = e.target as HTMLImageElement;
                                                            target.style.display = 'none';
                                                            const fallback = target.nextElementSibling as HTMLElement;
                                                            if (fallback) fallback.classList.remove('hidden');
                                                        }}
                                                    />
                                                ) : null}
                                                <div className={selectedProduct.image ? 'hidden' : 'flex items-center justify-center h-14 w-14 sm:h-16 sm:w-16'}>
                                                    <Package className="h-7 w-7 sm:h-8 sm:w-8 text-gray-600 dark:text-gray-400" />
                                                </div>
                                            </div>
                                            <div className="flex-1 min-w-0">
                                                <p className="font-semibold text-sm sm:text-base text-gray-900 dark:text-gray-100 leading-snug line-clamp-2" title={selectedProduct.name}>{selectedProduct.name}</p>
                                                <p className="text-xs sm:text-sm text-gray-600 dark:text-gray-400 mt-1">{t('SKU')}: <span className="font-medium text-gray-900 dark:text-gray-200">{selectedProduct.sku || 'N/A'}</span></p>
                                            </div>
                                        </div>
                                    </div>
                                </>
                            )}
                            
                            <form onSubmit={handleSubmit} className="space-y-4">
                                {!selectedProduct && (
                                    <div>
                                        <Label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Product')} <span className="text-red-500">*</span></Label>
                                        <Select value={data.product_id} onValueChange={handleProductChange}>
                                            <SelectTrigger className="w-full">
                                                <SelectValue placeholder={t('Select product')} />
                                            </SelectTrigger>
                                            <SelectContent className="max-h-60">
                                                {allProducts?.map((product) => (
                                                    <SelectItem key={product.id} value={product.id.toString()}>
                                                        {product.name} ({product.sku})
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        {errors.product_id && <p className="text-sm text-red-600 dark:text-red-400 mt-1">{errors.product_id}</p>}
                                    </div>
                                )}

                                {selectedProduct && (
                                    <>
                                        {/* Warehouse-wise Quantity Section - Positioned above Warehouse field */}
                                        {selectedProduct.warehouse_stocks && selectedProduct.warehouse_stocks.length > 0 && (
                                            <div className="mb-5 pb-4 border-b border-gray-200 dark:border-slate-800">
                                                <h4 className="text-xs sm:text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">{t('Warehouse Stock')}</h4>
                                                <div className="space-y-2 max-h-48 overflow-y-auto scrollbar-thin">
                                                    {selectedProduct.warehouse_stocks.map((stock, index) => (
                                                        <div key={index} className="flex justify-between items-center py-2 px-3 bg-gray-50 dark:bg-slate-800/60 rounded border border-gray-200 dark:border-slate-700 gap-2">
                                                            <span className="text-xs sm:text-sm font-medium text-gray-700 dark:text-gray-300 truncate" title={stock.warehouse_name}>{stock.warehouse_name}</span>
                                                            <span className="text-xs sm:text-sm font-semibold text-gray-900 dark:text-gray-100 flex-shrink-0">{Math.floor(stock.quantity)}</span>
                                                        </div>
                                                    ))}
                                                </div>
                                            </div>
                                        )}

                                        <div>
                                            <Label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Warehouse')} <span className="text-red-500">*</span></Label>
                                            <Select value={data.warehouse_id} onValueChange={(value) => setData('warehouse_id', value)}>
                                                <SelectTrigger className="w-full">
                                                    <SelectValue placeholder={t('Select warehouse')} />
                                                </SelectTrigger>
                                                <SelectContent className="max-h-60">
                                                    {warehouses.map((warehouse) => (
                                                        <SelectItem key={warehouse.id} value={warehouse.id.toString()}>
                                                            {warehouse.name}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            {errors.warehouse_id && <p className="text-sm text-red-600 dark:text-red-400 mt-1">{errors.warehouse_id}</p>}
                                        </div>

                                        <div>
                                            <Label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Quantity')} <span className="text-red-500">*</span></Label>
                                            <Input
                                                id="quantity"
                                                type="number"
                                                min="0"
                                                step="1"
                                                value={data.quantity}
                                                onChange={(e) => setData('quantity', e.target.value)}
                                                placeholder={t('Enter quantity')}
                                                className="w-full"
                                            />
                                            {errors.quantity && <p className="text-sm text-red-600 dark:text-red-400 mt-1">{errors.quantity}</p>}
                                        </div>
                                    </>
                                )}

                                <div className="space-y-2 pt-2">
                                    <Button 
                                        type="submit" 
                                        disabled={processing || !selectedProduct}
                                        className="w-full bg-green-600 hover:bg-green-700 text-white rounded-lg py-2 font-medium"
                                    >
                                        {processing ? t('Creating...') : t('Add Stock')}
                                    </Button>
                                    <Button 
                                        type="button" 
                                        variant="outline" 
                                        onClick={closeModal}
                                        className="w-full"
                                    >
                                        {t('Cancel')}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </div>
            </div>

            </AuthenticatedLayout>
        </TooltipProvider>
    );
}
