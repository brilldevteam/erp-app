import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { Badge } from '@/components/ui/badge';
import { Separator } from '@/components/ui/separator';
import { FileImage, Package, MapPin, Hash, Tag, ShieldCheck, Layers, Calendar, DollarSign, Download } from 'lucide-react';
import { formatDate, getImagePath, formatCurrency } from '@/utils/helpers';
import { Asset } from './types';
import { useFormFields } from '@/hooks/useFormFields';

interface ViewProps {
    asset: Asset;
}

const InfoRow = ({ label, value, icon, iconColor }: { label: string; value: React.ReactNode; icon?: React.ReactNode; iconColor?: string }) => (
    <div className="flex items-center justify-between px-4 py-3 rounded-xl bg-white dark:bg-gray-700 border border-gray-200 dark:border-gray-600 shadow-sm hover:shadow-md transition-shadow">
        <span className="text-sm font-medium text-gray-700 dark:text-gray-300 flex items-center gap-2.5">
            {icon && <span className={`p-1.5 rounded-lg ${iconColor}`}>{icon}</span>}
            {label}
        </span>
        <span className="text-sm font-semibold text-gray-900 dark:text-gray-100 text-right">{value}</span>
    </div>
);

const StatCard = ({ label, value, icon, iconClass }: { label: string; value: string; icon: React.ReactNode; iconClass: string }) => (
    <div className="rounded-lg border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 p-4">
        <div className="flex items-center gap-2 mb-2">
            <span className={`flex items-center justify-center shrink-0 ${iconClass}`}>
                {icon}
            </span>
            <p className="text-xs font-medium text-gray-500 dark:text-gray-400">{label}</p>
        </div>
        <p className="text-md font-bold text-gray-900 dark:text-gray-100">{value}</p>
    </div>
);

export default function View({ asset }: ViewProps) {
    const { t } = useTranslation();
    const customFields = useFormFields('getCustomFields', { ...asset, module: 'Assets', sub_module: 'Assets', id: asset.id }, () => { }, {}, 'view', t);

    return (
        <DialogContent className="max-w-3xl max-h-[90vh] overflow-hidden p-0 gap-0">
            {/* Header */}

            <DialogHeader className="px-6 py-5 border-b bg-gray-50 dark:bg-gray-800">
                <div className="flex items-center gap-3 min-w-0">
                    <div className="min-w-0">
                        <DialogTitle className="text-gray-900 dark:text-gray-100 text-xl font-semibold">{t('Asset Details')}</DialogTitle>
                    </div>
                </div>
            </DialogHeader>
            <div className="overflow-y-auto p-6 space-y-6 bg-gradient-to-br from-gray-50/50 to-blue-50/30 dark:from-gray-900/50 dark:to-blue-900/10">
                {/* Top section: Image + Details */}
                <div className="grid grid-cols-1 lg:grid-cols-5 gap-6">
                    {/* Image */}
                    <div className="lg:col-span-2 space-y-4">
                        {/* Asset Name */}
                        <div className="rounded-xl border border-gray-200 dark:border-gray-600 text-gray-700 dark:text-gray-200 p-4 text-center shadow-sm">
                            <p className="text-base font-bold tracking-wide">{asset.name}</p>
                        </div>
                        {/* Image */}
                        {asset.image ? (
                            <div className="relative group">
                                <a href={getImagePath(asset.image)} target="_blank" rel="noopener noreferrer">
                                    <img
                                        src={getImagePath(asset.image)}
                                        alt={asset.name}
                                        className="w-full h-60 object-cover rounded-xl shadow-lg cursor-pointer hover:opacity-80 transition-opacity border-2 border-white"
                                    />
                                    <div className="absolute inset-0 bg-black/0 group-hover:bg-black/10 rounded-xl transition-all" />
                                </a>
                                <a
                                    href={getImagePath(asset.image)}
                                    download
                                    className="absolute top-2 right-2 bg-white/80 dark:bg-slate-900/80 hover:bg-white dark:hover:bg-slate-900 p-1.5 rounded-md shadow opacity-0 group-hover:opacity-100 transition-opacity"
                                    title={t('Download Image')}
                                >
                                    <Download className="w-3.5 h-3.5 text-gray-700 dark:text-slate-200" />
                                </a>
                            </div>
                        ) : (
                            <div className="w-full h-60 bg-gradient-to-br from-gray-100 to-gray-200 dark:from-gray-700 dark:to-gray-600 rounded-xl flex flex-col items-center justify-center gap-3 text-gray-400 dark:text-gray-500 border-2 border-dashed border-gray-300 dark:border-gray-600">
                                <FileImage className="w-12 h-12" />
                                <span className="text-sm font-medium">{t('No Image')}</span>
                            </div>
                        )}
                    </div>

                    {/* Info */}
                    <div className="lg:col-span-3 space-y-3">
                        <InfoRow label={t('Serial Code')} value={asset.serial_code || '-'} icon={<Hash className="w-4 h-4" />} iconColor="text-blue-600 dark:text-blue-300" />
                        <InfoRow label={t('Category')} value={asset.category?.name || '-'} icon={<Tag className="w-4 h-4" />} iconColor="text-purple-600 dark:text-purple-300" />
                        <InfoRow label={t('Location')} value={asset.location?.name || '-'} icon={<MapPin className="w-4 h-4" />} iconColor="text-emerald-600 dark:text-emerald-300" />
                        <InfoRow label={t('Supplier')} value={asset.vendor?.company_name || '-'} icon={<Tag className="w-4 h-4" />} iconColor="text-sky-600 dark:text-sky-300" />
                        <InfoRow label={t('Purchase Voucher Number')} value={asset.purchase_voucher_no || '-'} icon={<Hash className="w-4 h-4" />} iconColor="text-sky-600 dark:text-sky-300" />
                        <InfoRow label={t('Quantity')} value={<Badge variant="secondary" className="font-bold px-3 py-1">{asset.quantity || 0}</Badge>} icon={<Layers className="w-4 h-4" />} iconColor="text-orange-600 dark:text-orange-300" />
                        <InfoRow label={t('Warranty Period')} value={asset.warranty_period || '-'} icon={<ShieldCheck className="w-4 h-4" />} iconColor="text-rose-600 dark:text-rose-300" />
                    </div>
                </div>

                {/* Financial + Timeline */}
                <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3">
                    <StatCard
                        label={t('Unit Price')}
                        value={asset.unit_price ? formatCurrency(asset.unit_price) : '-'}
                        icon={<DollarSign className="w-4 h-4" />}
                        iconClass="text-emerald-600 dark:text-emerald-300"
                    />
                    <StatCard
                        label={t('Purchase Cost')}
                        value={asset.purchase_cost ? formatCurrency(asset.purchase_cost) : '-'}
                        icon={<DollarSign className="w-4 h-4" />}
                        iconClass="text-blue-600 dark:text-blue-300"
                    />
                    <StatCard
                        label={t('Purchase Date')}
                        value={asset.purchase_date ? formatDate(asset.purchase_date) : '-'}
                        icon={<Calendar className="w-4 h-4" />}
                        iconClass="text-purple-600 dark:text-purple-300"
                    />
                    <StatCard
                        label={t('Supported Date')}
                        value={asset.supported_date ? formatDate(asset.supported_date) : '-'}
                        icon={<Calendar className="w-4 h-4" />}
                        iconClass="text-orange-600 dark:text-orange-300"
                    />
                </div>

                {asset.active_disposal && (
                    <div className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200">
                        <p className="font-semibold">
                            {t(asset.active_disposal.disposal_type === 'sold' ? 'Sold' : 'Scrapped')} - {formatDate(asset.active_disposal.disposal_date)}
                        </p>
                        {asset.active_disposal.disposal_type === 'sold' && <p>{t('Sale Amount')}: {formatCurrency(asset.active_disposal.proceeds)}</p>}
                        <p className="break-words">{t('Reason')}: {asset.active_disposal.reason}</p>
                    </div>
                )}

                {/* Description */}
                {asset.description && (
                    <>
                        <Separator className="my-6" />
                        <div className="bg-white dark:bg-gray-700 rounded-xl p-5 border border-gray-200 dark:border-gray-600 shadow-sm">
                            <p className="text-xs font-bold text-gray-600 dark:text-gray-300 uppercase tracking-wider mb-3 flex items-center gap-2">
                                <div className="w-1 h-4 bg-blue-500 rounded-full" />
                                {t('Description')}
                            </p>
                            <p className="text-sm text-gray-700 dark:text-gray-300 leading-relaxed">{asset.description}</p>
                        </div>
                    </>
                )}

                {/* Custom Fields */}
                {customFields && customFields.length > 0 && (
                    <>
                        <Separator className="my-6" />
                        <div className="bg-white dark:bg-gray-700 rounded-xl p-5 border border-gray-200 dark:border-gray-600 shadow-sm">
                            <p className="text-xs font-bold text-gray-600 dark:text-gray-300 uppercase tracking-wider mb-4 flex items-center gap-2">
                                <div className="w-1 h-4 bg-purple-500 rounded-full" />
                                {t('Custom Fields')}
                            </p>
                            <div className="space-y-3">
                                {customFields.map((field, index) => (
                                    <div key={index} className="flex items-center justify-between px-4 py-3 rounded-xl bg-gray-50 dark:bg-gray-600 border border-gray-200 dark:border-gray-500">
                                        <span className="text-sm font-medium text-gray-700 dark:text-gray-300">{field.label}</span>
                                        <span className="text-sm font-semibold text-gray-900 dark:text-gray-100 text-right">{field.component}</span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </>
                )}
            </div>
        </DialogContent>
    );
}
