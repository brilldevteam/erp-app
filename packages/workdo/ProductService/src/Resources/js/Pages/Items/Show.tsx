import { Head, usePage, router } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { usePageButtons } from '@/hooks/usePageButtons';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Package, Image, Plus, ArrowLeft, Info, DollarSign, Warehouse, FileText } from "lucide-react";
import { formatCurrency, getImagePath } from "@/utils/helpers";
import { ImageSlider } from "@/components/ui/image-slider";
import { useFormFields } from '@/hooks/useFormFields';

interface ShowItemPageProps {
    item: {
        id: number;
        name: string;
        sku?: string;
        description?: string;
        sale_price?: number;
        purchase_price?: number;
        quantity?: number;
        total_quantity?: number;
        type: string;
        image?: string;
        images?: string[] | string;
        gallery?: string[];
        additional_images?: string[];
        warehouse_stocks?: Array<{
            warehouse_name: string;
            quantity: number;
        }>;
        category?: {
            id: number;
            name: string;
        };
        unit_relation?: {
            id: number;
            unit_name: string;
        };
        taxes?: Array<{
            id: number;
            tax_name: string;
            rate: number;
        }>;
        created_at: string;
    };
}

export default function Show() {
    const { t } = useTranslation();
    const { item } = usePage<ShowItemPageProps>().props;
    const videoHubButtons = usePageButtons('videoHubBtn', { addonModule: 'ProductService', fallbackName: 'Product & Service', itemId: item?.id, subModuleKeyword: item?.type?.toLowerCase() === 'product' ? 'product' : item?.type?.toLowerCase() === 'service' ? 'service' : 'part' });
    let imageUrl = getImagePath(item.image);
    const customFields = useFormFields('getCustomFields', { ...item, module: 'ProductService', sub_module: 'Items', id: item.id }, () => { }, {}, 'view', t);

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Product & Service')},
                { label: t('Items'), url: route('product-service.items.index') },
                { label: t('Item Details') }
            ]}
            pageTitle={t('Item Details')}
            pageActions={
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(route('product-service.items.index'))}
                    className="dark:border-zinc-700 dark:text-gray-300 dark:hover:bg-zinc-800"
                >
                    <ArrowLeft className="h-3.5 w-3.5" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={t('Item Details')} />
            <Card className="shadow-sm border-gray-200 dark:border-zinc-700 dark:bg-zinc-900">
                <CardHeader>
                    <CardTitle className="flex items-center justify-between">
                        <div className="flex items-center gap-2">
                            <span className="text-lg text-gray-900 dark:text-gray-100">{item.name}</span>
                        </div>
                        {videoHubButtons && videoHubButtons.length > 0 && (
                            <div className="flex items-center gap-2">
                                {videoHubButtons.map((button, index) => (
                                    <div key={button.id || index}>{button.component}</div>
                                ))}
                            </div>
                        )}
                    </CardTitle>
                </CardHeader>
                <CardContent className="space-y-8">
                    <div className="grid grid-cols-1 lg:grid-cols-3 gap-8">
                        <div className="lg:col-span-2 space-y-6">
                            <div>
                                <h3 className="text-lg font-semibold text-gray-800 dark:text-gray-100 mb-4 flex items-center gap-2">
                                    <Info className="h-5 w-5 text-gray-600 dark:text-gray-400" />
                                    {t('Basic Information')}
                                </h3>
                                <div className="grid grid-cols-1 md:grid-cols-3 gap-4">

                                    {item.sku && (
                                        <div className="bg-gray-50 dark:bg-zinc-800 p-4 rounded-lg border border-gray-200 dark:border-zinc-700">
                                            <label className="text-sm font-medium text-gray-600 dark:text-gray-400 block mb-2">{t('SKU')}</label>
                                            <p className="text-base text-gray-900 dark:text-gray-100 font-medium">{item.sku}</p>
                                        </div>
                                    )}
                                    <div className="bg-gray-50 dark:bg-zinc-800 p-4 rounded-lg border border-gray-200 dark:border-zinc-700">
                                        <label className="text-sm font-medium text-gray-600 dark:text-gray-400 block mb-2">{t('Category')}</label>
                                        <p className="text-base text-gray-900 dark:text-gray-100 font-medium">{item.category?.name || <span className="text-gray-500 dark:text-gray-400">-</span>}</p>
                                    </div>
                                    <div className="bg-gray-50 dark:bg-zinc-800 p-4 rounded-lg border border-gray-200 dark:border-zinc-700">
                                        <label className="text-sm font-medium text-gray-600 dark:text-gray-400 block mb-2">{t('Type')}</label>
                                        <p className="text-base text-gray-900 dark:text-gray-100 font-medium">{item.type || <span className="text-gray-500 dark:text-gray-400">-</span>}</p>
                                    </div>

                                </div>
                            </div>

                            <div>
                                <h3 className="text-lg font-semibold text-gray-800 dark:text-gray-100 mb-4 flex items-center gap-2">
                                    <DollarSign className="h-5 w-5 text-gray-600 dark:text-gray-400" />
                                    {t('Pricing & Inventory')}
                                </h3>
                                <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    {item.sale_price && (
                                        <div className="bg-green-50 dark:bg-green-900/20 p-4 rounded-lg border border-green-200 dark:border-green-700">
                                            <label className="text-sm font-medium text-green-700 dark:text-green-300">{t('Sale Price')}</label>
                                            <p className="text-xl font-bold text-green-800 dark:text-green-200 mt-1">{formatCurrency(item.sale_price)}</p>
                                        </div>
                                    )}
                                    {item.purchase_price && (
                                        <div className="bg-blue-50 dark:bg-blue-900/20 p-4 rounded-lg border border-blue-200 dark:border-blue-700">
                                            <label className="text-sm font-medium text-blue-700 dark:text-blue-300">{t('Purchase Price')}</label>
                                            <p className="text-xl font-bold text-blue-800 dark:text-blue-200 mt-1">{formatCurrency(item.purchase_price)}</p>
                                        </div>
                                    )}
                                    <div className="bg-orange-50 dark:bg-orange-900/20 p-4 rounded-lg border border-orange-200 dark:border-orange-700">
                                        <label className="text-sm font-medium text-orange-700 dark:text-orange-300">{t('Total Quantity')}</label>
                                        <p className="text-xl font-bold text-orange-800 dark:text-orange-200 mt-1">{Math.floor(item.total_quantity) || 0}</p>
                                    </div>
                                </div>
                            </div>

                            {item.warehouse_stocks && item.warehouse_stocks.length > 0 && (
                                <div>
                                    <div className="flex items-center justify-between mb-4">
                                        <h3 className="text-lg font-semibold text-gray-800 dark:text-gray-100 flex items-center gap-2">
                                            <Warehouse className="h-5 w-5 text-gray-600 dark:text-gray-400" />
                                            {t('Warehouse Stock')}
                                        </h3>
                                        <Button
                                            size="sm"
                                            className="bg-green-600 hover:bg-green-700 dark:bg-green-700 dark:hover:bg-green-600 text-white gap-1"
                                            onClick={() => router.visit(route('product-service.stock.index', { product_id: item.id }))}
                                        >
                                            <Plus className="h-4 w-4" />
                                            {t('Add Stock')}
                                        </Button>
                                    </div>
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        {item.warehouse_stocks.map((stock, index) => (
                                            <div key={index} className="flex items-center justify-between bg-gradient-to-r from-blue-50 to-blue-100 dark:from-blue-900/20 dark:to-blue-900/30 p-4 rounded-lg border border-blue-200 dark:border-blue-700 hover:shadow-md dark:hover:shadow-blue-900/30 transition-shadow">
                                                <div>
                                                    <p className="text-sm font-medium text-blue-600 dark:text-blue-300">{stock.warehouse_name}</p>
                                                </div>
                                                <div className="text-right">
                                                    <p className="text-2xl font-bold text-blue-800 dark:text-blue-200">{Math.floor(stock.quantity)}</p>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}

                            <div>
                                <h3 className="text-lg font-semibold text-gray-800 dark:text-gray-100 mb-4 flex items-center gap-2">
                                    <FileText className="h-5 w-5 text-gray-600 dark:text-gray-400" />
                                    {t('Additional Details')}
                                </h3>
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div className="bg-gray-50 dark:bg-zinc-800 p-4 rounded-lg border border-gray-200 dark:border-zinc-700">
                                        <label className="text-sm font-medium text-gray-600 dark:text-gray-400 block mb-2">{t('Unit')}</label>
                                        <p className="text-base text-gray-900 dark:text-gray-100 font-medium">{item.unit_relation?.unit_name || <span className="text-gray-500 dark:text-gray-400">-</span>}</p>
                                    </div>
                                    <div className="bg-gray-50 dark:bg-zinc-800 p-4 rounded-lg border border-gray-200 dark:border-zinc-700">
                                        <label className="text-sm font-medium text-gray-600 dark:text-gray-400 block mb-2">{t('Taxes')}</label>
                                        <div className="mt-2">
                                            {item.taxes && item.taxes.length > 0 ? (
                                                <div className="flex flex-wrap gap-2">
                                                    {item.taxes.map((tax) => (
                                                        <Badge key={tax.id} variant="outline" className="text-sm border-gray-300 dark:border-zinc-700 text-gray-700 dark:text-gray-300 bg-white dark:bg-zinc-800">
                                                            {tax.tax_name} ({tax.rate}%)
                                                        </Badge>
                                                    ))}
                                                </div>
                                            ) : (
                                                <p className="text-base text-gray-500 dark:text-gray-400">-</p>
                                            )}
                                        </div>
                                    </div>
                                </div>
                                {item.description && (
                                    <div className="bg-gray-50 dark:bg-zinc-800 p-4 rounded-lg mt-4 border border-gray-200 dark:border-zinc-700">
                                        <label className="text-sm font-medium text-gray-600 dark:text-gray-400 block mb-2">{t('Description')}</label>
                                        <p className="text-base text-gray-900 dark:text-gray-100 leading-relaxed">{item.description}</p>
                                    </div>
                                )}
                            </div>
                            {/* Custom Fields */}
                            {customFields.length > 0 && (
                                <div>
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        {customFields.map((field, index) => (
                                            <div key={index} className="space-y-2">
                                                <label className="text-sm font-medium text-gray-600 dark:text-gray-400">{field.label}</label>
                                                <div className="text-base text-gray-900 dark:text-gray-100">
                                                    {field.component}
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>

                        <div className="lg:col-span-1 space-y-6">
                            {/* Main Image */}
                            <div className="bg-white dark:bg-zinc-800 border border-gray-200 dark:border-zinc-700 rounded-lg p-6 shadow-sm">
                                <h3 className="text-lg font-semibold text-gray-800 dark:text-gray-100 mb-4">{t('Product Image')}</h3>
                                {item.image ? (
                                    <img
                                        src={imageUrl}
                                        alt={item.name}
                                        className="w-full h-48 object-cover rounded-lg border border-gray-200 dark:border-zinc-700 shadow-md cursor-pointer hover:shadow-lg dark:hover:shadow-zinc-900/50 transition-shadow"
                                        onClick={() => window.open(imageUrl, '_blank')}
                                    />
                                ) : (
                                    <div className="w-full h-48 bg-gray-100 dark:bg-zinc-700 rounded-lg border-2 border-dashed border-gray-300 dark:border-zinc-600 flex items-center justify-center hover:bg-gray-200 dark:hover:bg-zinc-600 transition-colors">
                                        <div className="text-center">
                                            <Image className="h-16 w-16 text-gray-400 dark:text-gray-500 mx-auto mb-2" />
                                            <p className="text-gray-500 dark:text-gray-400 text-sm">{t('No Image Available')}</p>
                                        </div>
                                    </div>
                                )}
                            </div>

                            {/* Additional Images */}
                            {(() => {
                                const additionalImages = item.images ?
                                    (typeof item.images === 'string' ? JSON.parse(item.images) : item.images).filter(Boolean) : [];
                                const fullPathImages = additionalImages.map(img => getImagePath(img));

                                return additionalImages.length > 0 && (
                                    <div className="bg-white dark:bg-zinc-800 border border-gray-200 dark:border-zinc-700 rounded-lg p-6 shadow-sm hover:shadow-md dark:hover:shadow-zinc-900/50 transition-shadow">
                                        <h3 className="text-lg font-semibold text-gray-800 dark:text-gray-100 mb-4">{t('Additional Images')}</h3>
                                        <ImageSlider
                                            images={fullPathImages}
                                            className="w-full"
                                            aspectRatio="square"
                                            showZoom={true}
                                            showDownload={true}
                                            autoPlay={additionalImages.length > 1}
                                            autoPlayInterval={5000}
                                            onImageClick={(index) => {
                                                window.open(fullPathImages[index], '_blank');
                                            }}
                                        />
                                    </div>
                                );
                            })()}
                        </div>
                    </div>


                </CardContent>
            </Card>
        </AuthenticatedLayout>
    );
}


