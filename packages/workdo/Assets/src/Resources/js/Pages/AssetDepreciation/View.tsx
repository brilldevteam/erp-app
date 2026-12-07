import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { TrendingDown, Tag, Calendar, DollarSign, FileText, BarChart3, PiggyBank } from "lucide-react";
import { formatDate, formatCurrency } from '@/utils/helpers';
import { AssetDepreciation } from './types';
import { useFormFields } from '@/hooks/useFormFields';

interface ViewProps {
    depreciation: AssetDepreciation;
}

const methodConfig: Record<string, { label: string; cls: string }> = {
    straight_line:      { label: 'Straight Line',      cls: 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400'     },
    declining_balance:  { label: 'Declining Balance',  cls: 'bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-400' },
    sum_of_years:       { label: 'Sum Of Years',       cls: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/30 dark:text-indigo-400' },
};

export default function View({ depreciation }: ViewProps) {
    const { t } = useTranslation();
    const customFields = useFormFields('getCustomFields', { ...depreciation, module: 'Assets', sub_module: 'Depreciation', id: depreciation.id }, () => { }, {}, 'view', t);

    const method = methodConfig[depreciation.depreciation_method] ?? methodConfig.straight_line;

    return (
        <DialogContent className="max-w-3xl max-h-[90vh] overflow-hidden p-0 gap-0 rounded-xl">
            {/* Header */}
            <DialogHeader className="px-6 py-5 border-b bg-gray-50 dark:bg-gray-800">
                <div className="flex items-center gap-3 min-w-0">
                    <div className="min-w-0">
                        <DialogTitle className="text-gray-900 dark:text-gray-100 text-xl font-semibold">{t('Depreciation Details')}</DialogTitle>
                    </div>
                </div>
            </DialogHeader>

            <div className="overflow-y-auto p-6 space-y-4">
                {/* Asset Information */}
                <div className="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-5">
                    <div className="flex items-center gap-3 mb-4">
                        <div className="p-2 bg-purple-100 dark:bg-purple-900/30 rounded-lg">
                            <Tag className="h-5 w-5 text-purple-600 dark:text-purple-400" />
                        </div>
                        <div>
                            <p className="text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide">{t('Asset Name')}</p>
                            <h3 className="text-lg font-bold text-gray-900 dark:text-gray-100">{depreciation.asset?.name}</h3>
                        </div>
                    </div>
                    <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                        <div className="bg-blue-50 dark:bg-blue-900/30 rounded-lg p-3 border border-blue-100 dark:border-blue-800">
                            <div className="flex items-center gap-2 mb-1">
                                <BarChart3 className="h-4 w-4 text-blue-600 dark:text-blue-400" />
                                <p className="text-xs text-blue-700 dark:text-blue-400 font-medium">{t('Method')}</p>
                            </div>
                            <p className="text-sm font-bold text-blue-900 dark:text-blue-300">{t(method.label)}</p>
                        </div>
                        <div className="bg-indigo-50 dark:bg-indigo-900/30 rounded-lg p-3 border border-indigo-100 dark:border-indigo-800">
                            <div className="flex items-center gap-2 mb-1">
                                <Calendar className="h-4 w-4 text-indigo-600 dark:text-indigo-400" />
                                <p className="text-xs text-indigo-700 dark:text-indigo-400 font-medium">{t('Useful Life')}</p>
                            </div>
                            <p className="text-sm font-bold text-indigo-900 dark:text-indigo-300">{depreciation.useful_life_years} {t('years')}</p>
                        </div>
                        <div className="bg-green-50 dark:bg-green-900/30 rounded-lg p-3 border border-green-100 dark:border-green-800">
                            <div className="flex items-center gap-2 mb-1">
                                <DollarSign className="h-4 w-4 text-green-600 dark:text-green-400" />
                                <p className="text-xs text-green-700 dark:text-green-400 font-medium">{t('Purchase Cost')}</p>
                            </div>
                            <p className="text-sm font-bold text-green-900 dark:text-green-300">{formatCurrency(depreciation.asset?.purchase_cost || 0)}</p>
                        </div>
                        <div className="bg-orange-50 dark:bg-orange-900/30 rounded-lg p-3 border border-orange-100 dark:border-orange-800">
                            <div className="flex items-center gap-2 mb-1">
                                <PiggyBank className="h-4 w-4 text-orange-600 dark:text-orange-400" />
                                <p className="text-xs text-orange-700 dark:text-orange-400 font-medium">{t('Salvage Value')}</p>
                            </div>
                            <p className="text-sm font-bold text-orange-900 dark:text-orange-300">{formatCurrency(depreciation.salvage_value || 0)}</p>
                        </div>
                    </div>
                </div>

                {/* Status & Timeline in Two Columns */}
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {/* Status */}
                    <div className="rounded-xl border border-gray-200 dark:border-gray-700 bg-gradient-to-br from-white to-gray-50 dark:from-gray-800 dark:to-gray-800/80 p-5">
                        <h4 className="text-sm font-bold text-gray-900 dark:text-gray-100 mb-4 flex items-center gap-2">
                            <div className="h-1 w-1 rounded-full bg-primary"></div>
                            {t('Status & Method')}
                        </h4>
                        <div className="space-y-3">
                            <div className="flex items-center justify-between p-3 bg-white dark:bg-gray-700 rounded-lg shadow-sm border border-gray-100 dark:border-gray-600">
                                <span className="text-xs text-gray-600 dark:text-gray-400 font-medium">{t('Depreciation Method')}</span>
                                <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold ${method.cls}`}>
                                    {t(method.label)}
                                </span>
                            </div>
                            <div className="flex items-center justify-between p-3 bg-white dark:bg-gray-700 rounded-lg shadow-sm border border-gray-100 dark:border-gray-600">
                                <span className="text-xs text-gray-600 dark:text-gray-400 font-medium">{t('Current Status')}</span>
                                <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold ${
                                    depreciation.is_fully_depreciated ? 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400' : 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400'
                                }`}>
                                    {depreciation.is_fully_depreciated ? t('Fully Depreciated') : t('Active')}
                                </span>
                            </div>
                        </div>
                    </div>

                    {/* Timeline */}
                    <div className="rounded-xl border border-gray-200 dark:border-gray-700 bg-gradient-to-br from-white to-blue-50 dark:from-gray-800 dark:to-blue-900/20 p-5">
                        <h4 className="text-sm font-bold text-gray-900 dark:text-gray-100 mb-4 flex items-center gap-2">
                            <div className="h-1 w-1 rounded-full bg-blue-600"></div>
                            {t('Timeline')}
                        </h4>
                        <div className="space-y-3">
                            <div className="flex items-start gap-3 p-3 bg-white dark:bg-gray-700 rounded-lg shadow-sm border border-blue-100 dark:border-blue-800">
                                <div className="p-2 bg-blue-100 dark:bg-blue-900/30 rounded-lg mt-0.5">
                                    <Calendar className="h-4 w-4 text-blue-700 dark:text-blue-400" />
                                </div>
                                <div className="flex-1">
                                    <p className="text-xs text-blue-700 dark:text-blue-400 font-medium mb-0.5">{t('Start Date')}</p>
                                    <p className="text-sm font-bold text-blue-900 dark:text-blue-300">{formatDate(depreciation.depreciation_start_date)}</p>
                                </div>
                            </div>
                            {depreciation.last_calculated_date ? (
                                <div className="flex items-start gap-3 p-3 bg-white dark:bg-gray-700 rounded-lg shadow-sm border border-green-100 dark:border-green-800">
                                    <div className="p-2 bg-green-100 dark:bg-green-900/30 rounded-lg mt-0.5">
                                        <Calendar className="h-4 w-4 text-green-700 dark:text-green-400" />
                                    </div>
                                    <div className="flex-1">
                                        <p className="text-xs text-green-700 dark:text-green-400 font-medium mb-0.5">{t('Last Calculated')}</p>
                                        <p className="text-sm font-bold text-green-900 dark:text-green-300">{formatDate(depreciation.last_calculated_date)}</p>
                                    </div>
                                </div>
                            ) : (
                                <div className="flex items-start gap-3 p-3 bg-white dark:bg-gray-700 rounded-lg shadow-sm border border-gray-100 dark:border-gray-600">
                                    <div className="p-2 bg-gray-100 dark:bg-gray-600 rounded-lg mt-0.5">
                                        <Calendar className="h-4 w-4 text-gray-500 dark:text-gray-400" />
                                    </div>
                                    <div className="flex-1">
                                        <p className="text-xs text-gray-500 dark:text-gray-400 font-medium mb-0.5">{t('Last Calculated')}</p>
                                        <p className="text-sm font-bold text-gray-500 dark:text-gray-400">-</p>
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                {/* Financial Summary */}
                <div className="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4">
                    <p className="text-[10px] font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-3">{t('Financial Summary')}</p>
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div className="bg-red-50 dark:bg-red-900/30 rounded-lg p-4">
                            <div className="flex items-center gap-2 mb-2">
                                <TrendingDown className="h-4 w-4 text-red-600 dark:text-red-400" />
                                <p className="text-[10px] text-red-700 dark:text-red-400 uppercase tracking-wide font-medium">{t('Annual Depreciation')}</p>
                            </div>
                            <p className="text-lg font-bold text-red-900 dark:text-red-300">{formatCurrency(depreciation.annual_depreciation)}</p>
                        </div>
                        <div className="bg-orange-50 dark:bg-orange-900/30 rounded-lg p-4">
                            <div className="flex items-center gap-2 mb-2">
                                <BarChart3 className="h-4 w-4 text-orange-600 dark:text-orange-400" />
                                <p className="text-[10px] text-orange-700 dark:text-orange-400 uppercase tracking-wide font-medium">{t('Accumulated Depreciation')}</p>
                            </div>
                            <p className="text-lg font-bold text-orange-900 dark:text-orange-300">{formatCurrency(depreciation.accumulated_depreciation || 0)}</p>
                        </div>
                        <div className="bg-green-50 dark:bg-green-900/30 rounded-lg p-4">
                            <div className="flex items-center gap-2 mb-2">
                                <DollarSign className="h-4 w-4 text-green-600 dark:text-green-400" />
                                <p className="text-[10px] text-green-700 dark:text-green-400 uppercase tracking-wide font-medium">{t('Current Book Value')}</p>
                            </div>
                            <p className="text-lg font-bold text-green-900 dark:text-green-300">{formatCurrency(depreciation.book_value)}</p>
                        </div>
                    </div>
                </div>

                {/* Custom Fields */}
                {customFields && customFields.length > 0 && (
                    <div className="bg-white dark:bg-gray-800 rounded-lg border dark:border-gray-700 p-4 shadow-sm">
                        <p className="text-xs font-semibold text-gray-700 dark:text-gray-300 mb-3">{t('Additional Fields')}</p>
                        <div className="space-y-2">
                            {customFields.map((field, index) => {
                                const isComplex = field.field_type === 'slider' || field.field_type === 'repeater';
                                return isComplex ? (
                                    <div key={index} className="flex flex-col gap-1.5">
                                        <span className="text-xs text-gray-600 dark:text-slate-300 font-medium">{field.label}</span>
                                        <div className="w-full">{field.component}</div>
                                    </div>
                                ) : (
                                    <div key={index} className="flex items-center justify-between p-3 rounded-lg bg-gray-50 dark:bg-gray-700 border dark:border-gray-600">
                                        <span className="text-xs text-gray-600 dark:text-gray-400 font-medium">{field.label}</span>
                                        <span className="text-sm font-semibold text-gray-900 dark:text-gray-100">{field.component}</span>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                )}

                {/* Notes */}
                {depreciation.notes && (
                    <div className="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4">
                        <p className="text-[10px] font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-widest mb-3">{t('Notes')}</p>
                        <div className="flex gap-2.5">
                            <FileText className="h-3.5 w-3.5 text-gray-700 dark:text-gray-400 mt-0.5 flex-shrink-0" />
                            <div>
                                <p className="text-xs text-gray-900 dark:text-gray-300 leading-relaxed">{depreciation.notes}</p>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </DialogContent>
    );
}
