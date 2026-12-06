import { useState, useEffect } from 'react';
import { usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Package, Trash2, Image } from 'lucide-react';
import NoRecordsFound from '@/components/no-records-found';
import { getImagePath } from '@/utils/helpers';
import { Lead } from '../../types';
import ProductForm from './ProductForm';

interface ProductsProps {
    lead: Lead;
}

export default function Index({ lead }: ProductsProps) {
    const { t } = useTranslation();
    const { auth, productItems } = usePage<any>().props;
    const [availableProducts, setAvailableProducts] = useState<{ value: string; label: string }[]>([]);
    const [deleteState, setDeleteState] = useState<{ isOpen: boolean; productId: string | null; message: string }>(
        {
            isOpen: false, productId: null, message: '',
        }
    );
    const [refreshKey, setRefreshKey] = useState(0);

    const productItemsList: { id: number; name: string; sku?: string; image?: string }[] = productItems || [];

    useEffect(() => {
        loadAvailableProducts();
    }, [refreshKey]);

    const loadAvailableProducts = async () => {
        try {
            const res = await fetch(route('lead.leads.available-products', lead.id));
            const products = await res.json();
            setAvailableProducts(products.map((p: any) => ({ value: p.id.toString(), label: p.name })));
        } catch (error) {
            console.error('Error loading products:', error);
        }
    };

    const openDeleteDialog = (productId: string) => {
        setDeleteState({ isOpen: true, productId, message: t('Are you sure you want to delete this product?') });
    };

    const closeDeleteDialog = () => {
        setDeleteState({ isOpen: false, productId: null, message: '' });
    };

    const confirmDelete = () => {
        if (deleteState.productId) {
            router.delete(route('lead.leads.remove-product', { lead: lead.id, product: deleteState.productId }), {
                onSuccess: () => {
                    closeDeleteDialog();
                    setRefreshKey(prev => prev + 1);
                }
            });
        }
    };

    const handleFormSuccess = () => {
        setRefreshKey(prev => prev + 1);
    };

    return (
        <>
            <div className="flex flex-col 2xl:flex-row gap-4 2xl:gap-6 h-full">
                {/* Products List */}
                <div className="flex-1 flex flex-col min-w-0">
                    <div className="mb-6">
                        <h3 className="text-lg font-medium text-gray-900">{t('Products')}</h3>
                    </div>
                    <Card className="shadow-sm flex-1 flex flex-col dark:bg-black dark:border-gray-800">
                        <CardContent className="p-4 sm:p-6 flex-1 flex flex-col dark:bg-black">
                            <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 dark:scrollbar-thumb-gray-700 scrollbar-track-gray-100 dark:scrollbar-track-gray-900 flex-1">
                                {productItemsList.length > 0 ? (
                                    <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-2 gap-3 sm:gap-4">
                                        {productItemsList.map((product: any) => {
                                            const isImage = product.image && /\.(jpg|jpeg|png|gif|webp|svg)$/i.test(product.image);
                                            const imageUrl = product.image ? getImagePath(product.image) : null;

                                            return (
                                                <Card key={product.id} className="group border border-gray-200 dark:border-gray-800 dark:bg-black flex flex-col overflow-hidden hover:shadow-lg hover:-translate-y-0.5 transition-all duration-200">
                                                    {/* Image area */}
                                                    <div className="relative w-full h-24 flex-shrink-0 overflow-hidden bg-gray-100 dark:bg-gray-900">
                                                        {isImage && imageUrl ? (
                                                            <>
                                                                <img
                                                                    src={imageUrl}
                                                                    alt={product.name}
                                                                    className="w-full h-24 object-cover group-hover:scale-105 transition-transform duration-300"
                                                                    onError={(e) => {
                                                                        const target = e.target as HTMLImageElement;
                                                                        target.style.display = 'none';
                                                                        const fallback = target.nextElementSibling as HTMLElement;
                                                                        if (fallback) fallback.classList.remove('hidden');
                                                                    }}
                                                                />
                                                                <div className="hidden w-full h-24 bg-gray-100 dark:bg-gray-900 flex items-center justify-center">
                                                                    <Package className="w-8 h-8 text-gray-300 dark:text-gray-600" />
                                                                </div>
                                                            </>
                                                        ) : (
                                                            <div className="w-full h-24 bg-gray-100 dark:bg-gray-900 flex items-center justify-center">
                                                                <Package className="w-8 h-8 text-gray-300 dark:text-gray-600" />
                                                            </div>
                                                        )}
                                                    </div>

                                                    {/* Card body */}
                                                    <div className="p-2.5 flex flex-col flex-1">
                                                        {/* Name */}
                                                        <h3 className="font-semibold text-sm text-gray-900 dark:text-gray-100 truncate leading-snug" title={product.name}>
                                                            {product.name}
                                                        </h3>
                                                        {/* SKU */}
                                                        {product.sku && (
                                                            <p className="text-[11px] text-gray-400 dark:text-gray-500 mt-0.5 mb-2 font-mono">{product.sku}</p>
                                                        )}

                                                        {/* Delete button */}
                                                        {auth?.user?.permissions?.includes('delete-lead-products') && (
                                                            <div className="flex gap-1 justify-end border-t border-gray-100 dark:border-gray-800 pt-2 mt-auto">
                                                                <TooltipProvider>
                                                                    <Tooltip delayDuration={0}>
                                                                        <TooltipTrigger asChild>
                                                                            <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(product.id.toString())} className="h-7 w-7 p-0 text-destructive hover:text-destructive">
                                                                                <Trash2 className="h-3.5 w-3.5" />
                                                                            </Button>
                                                                        </TooltipTrigger>
                                                                        <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                                                                    </Tooltip>
                                                                </TooltipProvider>
                                                            </div>
                                                        )}
                                                    </div>
                                                </Card>
                                            );
                                        })}
                                    </div>
                                ) : (
                                    <div className="flex items-center justify-center h-full">
                                        <NoRecordsFound
                                            icon={Package}
                                            title={t('No Products')}
                                            description={t('Get started by adding products to this lead.')}
                                            createPermission="create-lead-products"
                                            onCreateClick={() => {}}
                                            createButtonText={t('Add Products')}
                                            className="h-auto"
                                        />
                                    </div>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Side Form - Always Visible */}
                {auth?.user?.permissions?.includes('create-lead-products') && (
                    <div className="w-full 2xl:w-96 flex flex-col 2xl:pt-12">
                        <Card className="shadow-sm flex-1 flex flex-col dark:bg-black dark:border-gray-800">
                            <CardContent className="p-4 sm:p-6 overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 dark:scrollbar-thumb-gray-700 scrollbar-track-gray-100 dark:scrollbar-track-gray-900 flex flex-col dark:bg-black">
                                <h3 className="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-6">
                                    {t('Add Products')}
                                </h3>
                                <ProductForm
                                    key={refreshKey}
                                    leadId={lead.id}
                                    availableProducts={availableProducts}
                                    onSuccess={handleFormSuccess}
                                />
                            </CardContent>
                        </Card>
                    </div>
                )}
            </div>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Product')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </>
    );
}
