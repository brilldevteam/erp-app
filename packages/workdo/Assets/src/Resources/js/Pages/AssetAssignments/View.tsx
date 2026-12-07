import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { Package, User, Calendar, Clock, CheckCircle, AlertCircle, Hash, Tag, Mail, UserCheck, RotateCcw, FileText, ClipboardList } from 'lucide-react';
import { formatDate } from '@/utils/helpers';

interface AssetAssignment {
    id: number;
    asset: {
        id: number;
        name: string;
        image?: string;
        serial_code?: string;
        category?: { name: string };
    };
    user: { id: number; name: string; email: string };
    assigned_date: string;
    expected_return_date?: string;
    returned_date?: string;
    status: 'active' | 'returned' | 'overdue';
    condition_on_assignment: 'excellent' | 'good' | 'fair' | 'poor';
    condition_on_return?: 'excellent' | 'good' | 'fair' | 'poor';
    assignment_notes?: string;
    return_notes?: string;
    assigned_by: { name: string };
    returned_by?: { name: string };
}

interface ViewProps {
    assignment: AssetAssignment;
}

export default function View({ assignment }: ViewProps) {
    const { t } = useTranslation();

    const statusConfig: Record<string, { label: string; class: string; icon: React.ReactNode }> = {
        active: { label: 'Active', class: 'bg-blue-100 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300', icon: <Clock className="w-3.5 h-3.5" /> },
        returned: { label: 'Returned', class: 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300', icon: <CheckCircle className="w-3.5 h-3.5" /> },
        overdue: { label: 'Overdue', class: 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300', icon: <AlertCircle className="w-3.5 h-3.5" /> },
    };

    const conditionConfig: Record<string, string> = {
        excellent: 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300',
        good: 'bg-blue-100 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300',
        fair: 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300',
        poor: 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300',
    };

    const status = statusConfig[assignment.status] ?? statusConfig.active;

    return (
        <DialogContent className="max-w-3xl max-h-[90vh] overflow-hidden p-0 gap-0 rounded-xl">
            {/* Header */}

            <DialogHeader className="px-6 py-5 border-b bg-gray-50 dark:bg-gray-800">
                <div className="flex items-center gap-3 min-w-0">
                    <div className="min-w-0">
                        <DialogTitle className="text-gray-900 dark:text-gray-100 text-xl font-semibold">{t('Assignment Details')}</DialogTitle>
                    </div>
                </div>
            </DialogHeader>
            <div className="overflow-y-auto p-6 space-y-5 bg-gradient-to-br from-gray-50/50 to-blue-50/30 dark:from-gray-900/50 dark:to-blue-900/10">
                {/* Two column grid */}
                <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
                    {/* Asset Info */}
                    <div className="rounded-xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 p-5 shadow-sm">
                        <div className="flex items-center gap-2 mb-4">
                            <div className="w-1 h-5 bg-blue-500 rounded-full" />
                            <p className="text-xs font-bold text-gray-600 dark:text-gray-300 uppercase tracking-wider">{t('Asset Information')}</p>
                        </div>
                        <div className="space-y-3">
                            <div className="bg-white dark:bg-gray-600 border border-gray-200 dark:border-gray-500 rounded-xl px-3 py-2.5 shadow-sm hover:shadow-md transition-shadow">
                                <div className="flex items-center gap-1.5 mb-1">
                                    <Package className="h-3 w-3 text-blue-500" />
                                    <p className="text-[9px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{t('Asset Name')}</p>
                                </div>
                                <p className="text-xs font-semibold text-gray-900 dark:text-gray-100">{assignment.asset.name}</p>
                            </div>
                            <div className="bg-white dark:bg-gray-600 border border-gray-200 dark:border-gray-500 rounded-xl px-3 py-2.5 shadow-sm hover:shadow-md transition-shadow">
                                <div className="flex items-center gap-1.5 mb-1">
                                    <Hash className="h-3 w-3 text-orange-500" />
                                    <p className="text-[9px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{t('Serial Code')}</p>
                                </div>
                                <p className="text-xs font-semibold text-gray-900 dark:text-gray-100">{assignment.asset.serial_code || '-'}</p>
                            </div>
                            <div className="bg-white dark:bg-gray-600 border border-gray-200 dark:border-gray-500 rounded-xl px-3 py-2.5 shadow-sm hover:shadow-md transition-shadow">
                                <div className="flex items-center gap-1.5 mb-1">
                                    <Tag className="h-3 w-3 text-purple-500" />
                                    <p className="text-[9px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{t('Category')}</p>
                                </div>
                                <p className="text-xs font-semibold text-gray-900 dark:text-gray-100">{assignment.asset.category?.name || '-'}</p>
                            </div>
                        </div>
                    </div>

                    {/* Assignment Info */}
                    <div className="rounded-xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 p-5 shadow-sm">
                        <div className="flex items-center gap-2 mb-4">
                            <div className="w-1 h-5 bg-purple-500 rounded-full" />
                            <p className="text-xs font-bold text-gray-600 dark:text-gray-300 uppercase tracking-wider">{t('Assignment Information')}</p>
                        </div>
                        <div className="space-y-3">
                            <div className="bg-white dark:bg-gray-600 border border-gray-200 dark:border-gray-500 rounded-xl px-3 py-2.5 shadow-sm hover:shadow-md transition-shadow">
                                <div className="flex items-center gap-1.5 mb-1">
                                    <User className="h-3 w-3 text-blue-500" />
                                    <p className="text-[9px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{t('Assigned To')}</p>
                                </div>
                                <p className="text-xs font-semibold text-gray-900 dark:text-gray-100">{assignment.user.name}</p>
                            </div>
                            <div className="bg-white dark:bg-gray-600 border border-gray-200 dark:border-gray-500 rounded-xl px-3 py-2.5 shadow-sm hover:shadow-md transition-shadow">
                                <div className="flex items-center gap-1.5 mb-1">
                                    <Mail className="h-3 w-3 text-green-500" />
                                    <p className="text-[9px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{t('Email')}</p>
                                </div>
                                <p className="text-xs font-semibold text-gray-900 dark:text-gray-100">{assignment.user.email}</p>
                            </div>
                            <div className="bg-white dark:bg-gray-600 border border-gray-200 dark:border-gray-500 rounded-xl px-3 py-2.5 shadow-sm hover:shadow-md transition-shadow">
                                <div className="flex items-center gap-1.5 mb-1">
                                    <UserCheck className="h-3 w-3 text-indigo-500" />
                                    <p className="text-[9px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{t('Assigned By')}</p>
                                </div>
                                <p className="text-xs font-semibold text-gray-900 dark:text-gray-100">{assignment.assigned_by.name}</p>
                            </div>
                            {assignment.returned_by && (
                                <div className="bg-white dark:bg-gray-600 border border-gray-200 dark:border-gray-500 rounded-xl px-3 py-2.5 shadow-sm hover:shadow-md transition-shadow">
                                    <div className="flex items-center gap-1.5 mb-1">
                                        <RotateCcw className="h-3 w-3 text-rose-500" />
                                        <p className="text-[9px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{t('Returned By')}</p>
                                    </div>
                                    <p className="text-xs font-semibold text-gray-900 dark:text-gray-100">{assignment.returned_by.name}</p>
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                {/* Timeline */}
                <div className="rounded-xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 p-5 shadow-sm">
                    <div className="flex items-center gap-2 mb-4">
                        <div className="w-1 h-5 bg-green-500 rounded-full" />
                        <p className="text-xs font-bold text-gray-600 dark:text-gray-300 uppercase tracking-wider">{t('Timeline')}</p>
                    </div>
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div className="bg-gradient-to-br from-blue-50 to-blue-100 dark:from-blue-900/30 dark:to-blue-800/20 rounded-xl px-4 py-3 border border-blue-200 dark:border-blue-700 shadow-sm">
                            <div className="flex items-center gap-2 mb-2">
                                <Calendar className="h-4 w-4 text-blue-600 dark:text-blue-400" />
                                <p className="text-[10px] font-bold text-blue-700 dark:text-blue-400 uppercase tracking-wide">{t('Assigned Date')}</p>
                            </div>
                            <p className="text-sm font-extrabold text-blue-900 dark:text-blue-300">{formatDate(assignment.assigned_date)}</p>
                        </div>
                        {assignment.expected_return_date && (
                            <div className="bg-gradient-to-br from-orange-50 to-orange-100 dark:from-orange-900/30 dark:to-orange-800/20 rounded-xl px-4 py-3 border border-orange-200 dark:border-orange-700 shadow-sm">
                                <div className="flex items-center gap-2 mb-2">
                                    <Clock className="h-4 w-4 text-orange-600 dark:text-orange-400" />
                                    <p className="text-[10px] font-bold text-orange-700 dark:text-orange-400 uppercase tracking-wide">{t('Expected Return')}</p>
                                </div>
                                <p className="text-sm font-extrabold text-orange-900 dark:text-orange-300">{formatDate(assignment.expected_return_date)}</p>
                            </div>
                        )}
                        {assignment.returned_date && (
                            <div className="bg-gradient-to-br from-green-50 to-green-100 dark:from-green-900/30 dark:to-green-800/20 rounded-xl px-4 py-3 border border-green-200 dark:border-green-700 shadow-sm">
                                <div className="flex items-center gap-2 mb-2">
                                    <CheckCircle className="h-4 w-4 text-green-600 dark:text-green-400" />
                                    <p className="text-[10px] font-bold text-green-700 dark:text-green-400 uppercase tracking-wide">{t('Returned Date')}</p>
                                </div>
                                <p className="text-sm font-extrabold text-green-900 dark:text-green-300">{formatDate(assignment.returned_date)}</p>
                            </div>
                        )}
                    </div>
                </div>

                {/* Status & Condition */}
                <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div className="rounded-xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 p-4 shadow-sm">
                        <p className="text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-3">{t('Status')}</p>
                        <span className={`inline-flex items-center px-3 py-1.5 rounded-full text-xs font-semibold ${status.class}`}>
                            {t(status.label)}
                        </span>
                    </div>
                    <div className="rounded-xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 p-4 shadow-sm">
                        <p className="text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-3">{t('Condition on Assignment')}</p>
                        <span className={`inline-flex items-center px-3 py-1.5 rounded-full text-xs font-semibold ${conditionConfig[assignment.condition_on_assignment] ?? 'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100'}`}>
                            {t(assignment.condition_on_assignment?.charAt(0).toUpperCase() + assignment.condition_on_assignment?.slice(1))}
                        </span>
                    </div>
                    {assignment.condition_on_return && (
                        <div className="rounded-xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 p-4 shadow-sm">
                            <p className="text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-3">{t('Condition on Return')}</p>
                            <span className={`inline-flex items-center px-3 py-1.5 rounded-full text-xs font-semibold ${conditionConfig[assignment.condition_on_return] ?? 'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100'}`}>
                                {t(assignment.condition_on_return?.charAt(0).toUpperCase() + assignment.condition_on_return?.slice(1))}
                            </span>
                        </div>
                    )}
                </div>

                {/* Notes */}
                {(assignment.assignment_notes || assignment.return_notes) && (
                    <div className="rounded-xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 p-5 shadow-sm">
                        <div className="flex items-center gap-2 mb-4">
                            <div className="w-1 h-5 bg-yellow-500 rounded-full" />
                            <p className="text-xs font-bold text-gray-600 dark:text-gray-300 uppercase tracking-wider">{t('Notes')}</p>
                        </div>
                        <div className="space-y-3">
                            {assignment.assignment_notes && (
                                <div>
                                    <p className="text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-2">{t('Assignment Notes')}</p>
                                    <div className="bg-white dark:bg-gray-600 border border-gray-200 dark:border-gray-500 rounded-lg p-3 shadow-sm">
                                        <p className="text-sm text-gray-700 dark:text-gray-300 leading-relaxed">{assignment.assignment_notes}</p>
                                    </div>
                                </div>
                            )}
                            {assignment.return_notes && (
                                <div>
                                    <p className="text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-2">{t('Return Notes')}</p>
                                    <div className="bg-white dark:bg-gray-600 border border-gray-200 dark:border-gray-500 rounded-lg p-3 shadow-sm">
                                        <p className="text-sm text-gray-700 dark:text-gray-300 leading-relaxed">{assignment.return_notes}</p>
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
