import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { Wrench, Tag, User, Calendar, DollarSign, CheckCircle2, RotateCcw, FileText, StickyNote, AlertTriangle } from "lucide-react";
import { formatDate, formatCurrency } from '@/utils/helpers';
import { AssetMaintenance } from './types';
import { useFormFields } from '@/hooks/useFormFields';

interface ViewProps {
    maintenance: AssetMaintenance;
}

const statusConfig: Record<string, { label: string; cls: string }> = {
    scheduled: { label: 'Scheduled', cls: 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400' },
    in_progress: { label: 'In Progress', cls: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400' },
    completed: { label: 'Completed', cls: 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' },
    cancelled: { label: 'Cancelled', cls: 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400' },
};

const priorityConfig: Record<string, { label: string; cls: string }> = {
    low: { label: 'Low', cls: 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' },
    medium: { label: 'Medium', cls: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400' },
    high: { label: 'High', cls: 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400' },
    critical: { label: 'Critical', cls: 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400' },
};


function InfoRow({ icon: Icon, iconColor, label, value }: {
    icon: React.ElementType; iconColor: string; label: string; value: React.ReactNode;
}) {
    return (
        <div className="flex items-center gap-2 bg-gray-100 dark:bg-gray-700 rounded-lg px-3 py-2">
            <Icon className={`h-3.5 w-3.5 flex-shrink-0 ${iconColor}`} />
            <div className="min-w-0">
                <p className="text-[10px] text-gray-600 dark:text-gray-400 uppercase tracking-wide">{label}</p>
                <p className="text-xs font-semibold text-gray-800 dark:text-gray-100">{value || '-'}</p>
            </div>
        </div>
    );
}

export default function View({ maintenance }: ViewProps) {
    const { t } = useTranslation();
    const customFields = useFormFields('getCustomFields', { ...maintenance, module: 'Assets', sub_module: 'Maintenance', id: maintenance.id }, () => { }, {}, 'view', t);

    const status = statusConfig[maintenance.status] ?? statusConfig.scheduled;
    const priority = priorityConfig[maintenance.priority] ?? priorityConfig.low;
    return (
        <DialogContent className="max-w-4xl max-h-[92vh] overflow-hidden p-0 gap-0">
            {/* Header */}

            <DialogHeader className="px-6 py-5 border-b bg-gray-50 dark:bg-gray-800">
                <div className="flex items-center gap-3 min-w-0">
                    <div className="min-w-0">
                        <DialogTitle className="text-gray-900 dark:text-gray-100 text-xl font-semibold">{t('Maintenance Details')}</DialogTitle>
                    </div>
                </div>
            </DialogHeader>
            <div className="overflow-y-auto p-6 space-y-5 bg-gray-50/30 dark:bg-gray-900/30">
                {/* Asset Header */}
                <div className="bg-white dark:bg-gray-700 rounded-lg border dark:border-gray-600 p-5 shadow-sm">
                    <div className="flex items-center justify-between mb-4">
                        <div className="flex items-center gap-3">
                            <div className="p-2 bg-purple-100 dark:bg-purple-900/30 rounded-lg">
                                <Tag className="h-5 w-5 text-purple-600 dark:text-purple-400" />
                            </div>
                            <div>
                                <p className="text-xs text-gray-500 dark:text-gray-400 font-medium">{t('Asset')}</p>
                                <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">{maintenance.asset?.name || '-'}</h3>
                            </div>
                        </div>
                        <span className="px-3 py-1.5 rounded-full text-sm font-semibold bg-gray-100 dark:bg-gray-600 text-gray-600 dark:text-gray-300 capitalize">
                            {t(maintenance.maintenance_type)}
                        </span>
                    </div>
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div className="bg-gradient-to-br from-gray-50 to-gray-100/50 dark:from-gray-600 dark:to-gray-600/50 rounded-lg p-3 border dark:border-gray-500">
                            <div className="flex items-center gap-2 mb-1.5">
                                <Wrench className="h-4 w-4 text-gray-600 dark:text-gray-400" />
                                <p className="text-xs text-gray-600 dark:text-gray-400 font-medium">{t('Title')}</p>
                            </div>
                            <p className="text-sm font-semibold text-gray-900 dark:text-gray-100">{maintenance.title}</p>
                        </div>
                        {maintenance.technician_name && (
                            <div className="bg-gradient-to-br from-indigo-50 to-indigo-100/50 dark:from-indigo-900/30 dark:to-indigo-900/10 rounded-lg p-3 border border-indigo-200 dark:border-indigo-700">
                                <div className="flex items-center gap-2 mb-1.5">
                                    <User className="h-4 w-4 text-indigo-600 dark:text-indigo-400" />
                                    <p className="text-xs text-indigo-700 dark:text-indigo-400 font-medium">{t('Technician')}</p>
                                </div>
                                <p className="text-sm font-semibold text-indigo-900 dark:text-indigo-300">{maintenance.technician_name}</p>
                            </div>
                        )}
                        {maintenance.cost && (
                            <div className="bg-gradient-to-br from-emerald-50 to-emerald-100/50 dark:from-emerald-900/30 dark:to-emerald-900/10 rounded-lg p-3 border border-emerald-200 dark:border-emerald-700">
                                <div className="flex items-center gap-2 mb-1.5">
                                    <DollarSign className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                                    <p className="text-xs text-emerald-700 dark:text-emerald-400 font-medium">{t('Cost')}</p>
                                </div>
                                <p className="text-sm font-semibold text-emerald-900 dark:text-emerald-300">{formatCurrency(maintenance.cost)}</p>
                            </div>
                        )}
                    </div>
                </div>

                {/* Status & Priority Section */}
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="bg-white dark:bg-gray-700 rounded-lg border dark:border-gray-600 p-5 shadow-sm">
                        <h4 className="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">{t('Status & Priority')}</h4>
                        <div className="space-y-2.5">
                            <div className="flex items-center justify-between p-3 bg-gray-50 dark:bg-gray-600 rounded-lg border dark:border-gray-500">
                                <span className="text-sm text-gray-700 dark:text-gray-300 font-medium">{t('Status')}</span>
                                <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold ${status.cls}`}>
                                    {t(status.label)}
                                </span>
                            </div>
                            <div className="flex items-center justify-between p-3 bg-gray-50 dark:bg-gray-600 rounded-lg border dark:border-gray-500">
                                <span className="text-sm text-gray-700 dark:text-gray-300 font-medium">{t('Priority')}</span>
                                <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold ${priority.cls}`}>
                                    {t(priority.label)}
                                </span>
                            </div>
                        </div>
                    </div>

                    {/* Timeline Section */}
                    <div className="bg-white dark:bg-gray-700 rounded-lg border dark:border-gray-600 p-5 shadow-sm">
                        <h4 className="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">{t('Timeline')}</h4>
                        <div className="grid grid-cols-2 gap-2.5">
                            <div className="flex items-center gap-3 p-3 bg-blue-50/50 dark:bg-blue-900/20 rounded-lg border border-blue-200 dark:border-blue-700">
                                <Calendar className="h-4 w-4 text-blue-600 dark:text-blue-400" />
                                <div className="flex-1">
                                    <p className="text-xs text-blue-700 dark:text-blue-400 font-medium">{t('Scheduled Date')}</p>
                                    <p className="text-sm font-semibold text-blue-900 dark:text-blue-300">{maintenance.scheduled_date ? formatDate(maintenance.scheduled_date) : '-'}</p>
                                </div>
                            </div>
                            <div className="flex items-center gap-3 p-3 bg-emerald-50/50 dark:bg-emerald-900/20 rounded-lg border border-emerald-200 dark:border-emerald-700">
                                <CheckCircle2 className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                                <div className="flex-1">
                                    <p className="text-xs text-emerald-700 dark:text-emerald-400 font-medium">{t('Completed Date')}</p>
                                    <p className="text-sm font-semibold text-emerald-900 dark:text-emerald-300">{maintenance.completed_date ? formatDate(maintenance.completed_date) : '-'}</p>
                                </div>
                            </div>
                            <div className="flex items-center gap-3 p-3 bg-violet-50 dark:bg-violet-900/20 rounded-lg border border-violet-100 dark:border-violet-700">
                                <RotateCcw className="h-4 w-4 text-violet-500 dark:text-violet-400" />
                                <div className="flex-1">
                                    <p className="text-xs text-violet-600 dark:text-violet-400 font-medium">{t('Next Maintenance')}</p>
                                    <p className="text-sm font-semibold text-violet-800 dark:text-violet-300">{maintenance.next_maintenance_date ? formatDate(maintenance.next_maintenance_date) : '-'}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Custom Fields */}
                {customFields && customFields.length > 0 && (
                    <div className="bg-white dark:bg-gray-700 rounded-lg border dark:border-gray-600 p-4 shadow-sm">
                        <p className="text-xs font-semibold text-gray-700 dark:text-gray-300 mb-3">{t('Additional Fields')}</p>
                        <div className="space-y-2">
                            {customFields.map((field, index) => {
                                const isComplex = field.field_type === 'slider' || field.field_type === 'repeater';
                                return isComplex ? (
                                    <div key={index} className="flex flex-col gap-1.5">
                                        <span className="text-xs text-gray-600 dark:text-gray-400 font-medium">{field.label}</span>
                                        <div className="w-full">{field.component}</div>
                                    </div>
                                ) : (
                                    <div key={index} className="flex items-center justify-between p-3 rounded-lg bg-gray-50 dark:bg-gray-600 border dark:border-gray-500">
                                        <span className="text-xs text-gray-600 dark:text-gray-400 font-medium">{field.label}</span>
                                        <span className="text-sm font-semibold text-gray-900 dark:text-gray-100">{field.component}</span>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                )}

                {/* Description & Notes */}
                {(maintenance.description || maintenance.notes) && (
                    <div className="bg-white dark:bg-gray-700 rounded-lg border dark:border-gray-600 p-4 shadow-sm">
                        <p className="text-xs font-semibold text-gray-700 dark:text-gray-300 mb-3">{t('Notes')}</p>
                        <div className="space-y-3">
                            {maintenance.description && (
                                <div className="flex gap-3 p-3 bg-gray-50 dark:bg-gray-600 rounded-lg">
                                    <FileText className="h-4 w-4 text-gray-600 dark:text-gray-400 mt-0.5 flex-shrink-0" />
                                    <div className="flex-1">
                                        <p className="text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">{t('Description')}</p>
                                        <p className="text-sm text-gray-900 dark:text-gray-100 leading-relaxed">{maintenance.description}</p>
                                    </div>
                                </div>
                            )}
                            {maintenance.notes && (
                                <div className="flex gap-3 p-3 bg-amber-50/50 dark:bg-amber-900/20 rounded-lg border border-amber-200 dark:border-amber-700">
                                    <StickyNote className="h-4 w-4 text-amber-600 dark:text-amber-400 mt-0.5 flex-shrink-0" />
                                    <div className="flex-1">
                                        <p className="text-xs font-medium text-amber-700 dark:text-amber-400 mb-1">{t('Additional Notes')}</p>
                                        <p className="text-sm text-gray-900 dark:text-gray-100 leading-relaxed">{maintenance.notes}</p>
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </DialogContent>
    );
}
