import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { ArrowRight, Building } from 'lucide-react';
import { EmployeeTransfer } from './types';
import { formatDate } from '@/utils/helpers';

interface ViewProps {
    employeetransfer: EmployeeTransfer;
}

export default function View({ employeetransfer }: ViewProps) {
    const { t } = useTranslation();

    return (
        <DialogContent className="max-w-4xl max-h-[90vh] overflow-y-auto dark:bg-slate-900 dark:border-slate-700">
            <DialogHeader className="pb-4 border-b dark:border-slate-700">
                <div className="flex items-center gap-3">
                    <div>
                        <DialogTitle className="text-xl font-semibold dark:text-white">{t('Employee Transfer Details')}</DialogTitle>
                    </div>
                </div>
            </DialogHeader>
            <div className="overflow-y-auto flex-1 p-6 space-y-6 dark:text-white">
                {/* Transfer Path Visualization */}
                <div className="bg-blue-50 dark:bg-blue-900/20 p-4 rounded-lg dark:border dark:border-blue-800">
                    {/* Transfer Summary */}
                    <div className="text-center mb-2">
                        <p className="text-lg font-semibold text-blue-800 dark:text-blue-300">
                            {employeetransfer.from_branch?.branch_name || '-'} → {employeetransfer.to_branch?.branch_name || '-'}
                        </p>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4 items-center">
                        {/* From */}
                        <div className="text-center">
                            <div className="bg-white dark:bg-slate-800 p-4 rounded-lg border-2 border-red-200 dark:border-red-800">
                                <Building className="h-8 w-8 mx-auto mb-2 text-red-600 dark:text-red-400" />
                                <h5 className="font-semibold text-red-800 dark:text-red-300">{t('From')}</h5>
                                <div className="mt-2 space-y-1 text-sm dark:text-gray-300">
                                    <p><strong>{t('Branch')}:</strong> {employeetransfer.from_branch?.branch_name || '-'}</p>
                                    <p><strong>{t('Department')}:</strong> {employeetransfer.from_department?.department_name || '-'}</p>
                                    <p><strong>{t('Designation')}:</strong> {employeetransfer.from_designation?.designation_name || '-'}</p>
                                </div>
                            </div>
                        </div>

                        {/* Arrow */}
                        <div className="flex justify-center">
                            <ArrowRight className="h-8 w-8 text-blue-600 dark:text-blue-400" />
                        </div>

                        {/* To */}
                        <div className="text-center">
                            <div className="bg-white dark:bg-slate-800 p-4 rounded-lg border-2 border-green-200 dark:border-green-800">
                                <Building className="h-8 w-8 mx-auto mb-2 text-green-600 dark:text-green-400" />
                                <h5 className="font-semibold text-green-800 dark:text-green-300">{t('To')}</h5>
                                <div className="mt-2 space-y-1 text-sm dark:text-gray-300">
                                    <p><strong>{t('Branch')}:</strong> {employeetransfer.to_branch?.branch_name || '-'}</p>
                                    <p><strong>{t('Department')}:</strong> {employeetransfer.to_department?.department_name || '-'}</p>
                                    <p><strong>{t('Designation')}:</strong> {employeetransfer.to_designation?.designation_name || '-'}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Transfer Details */}
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Transfer Date')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-slate-800 p-2 rounded">
                            {employeetransfer.transfer_date ? formatDate(employeetransfer.transfer_date) : '-'}
                        </p>
                    </div>
                    
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Employee Name')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-slate-800 p-2 rounded">{employeetransfer.employee?.name || '-'}</p>
                    </div>

                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Effective Date')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-slate-800 p-2 rounded">{employeetransfer.effective_date ? formatDate(employeetransfer.effective_date) : '-'}</p>
                    </div>

                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Approved By')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-slate-800 p-2 rounded">{employeetransfer.approved_by?.name || '-'}</p>
                    </div>

                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Status')}</label>
                        <div className="p-1 rounded">
                            <span className={`px-2 py-1 rounded-full text-sm font-medium ${
                                employeetransfer.status?.toLowerCase() === 'pending' ? 'bg-yellow-100 dark:bg-yellow-900 text-yellow-800 dark:text-yellow-200' :
                                employeetransfer.status?.toLowerCase() === 'approved' ? 'bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200' :
                                employeetransfer.status?.toLowerCase() === 'in progress' ? 'bg-blue-100 dark:bg-blue-900 text-blue-800 dark:text-blue-200' :
                                employeetransfer.status?.toLowerCase() === 'completed' ? 'bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200' :
                                employeetransfer.status?.toLowerCase() === 'rejected' ? 'bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-200' :
                                employeetransfer.status?.toLowerCase() === 'cancelled' ? 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200' :
                                'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200'
                            }`}>
                                {t(employeetransfer.status?.toLowerCase() === 'in progress' ? 'In Progress' : (employeetransfer.status?.charAt(0).toUpperCase() + employeetransfer.status?.slice(1) || '-'))}
                            </span>
                        </div>
                    </div>
                </div>

                <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Reason')}</label>
                    <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-slate-800 p-2 rounded">{employeetransfer.reason || '-'}</p>
                </div>
            </div>
        </DialogContent>
    );
}
