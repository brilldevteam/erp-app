import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { formatDate, formatDateTime, formatCurrency, getImagePath } from '@/utils/helpers';
import { Reimbursement } from './types';
import { useFormFields } from '@/hooks/useFormFields';

interface ViewProps {
    reimbursement: Reimbursement;
}

export default function View({ reimbursement }: ViewProps) {
    const { t } = useTranslation();

    // Custom fields hook
    const customFields = useFormFields('getCustomFields', { ...reimbursement, module: 'PettyCashManagement', sub_module: 'Reimbursements', id: reimbursement.id }, () => { }, {}, 'view', t);

    return (
        <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
            <DialogHeader className="pb-4 border-b">
                <div className="flex items-center gap-3">
                    <div>
                        <DialogTitle className="text-xl font-semibold">{t('Reimbursement Details')}</DialogTitle>
                    </div>
                </div>
            </DialogHeader>

            <div className="overflow-y-auto flex-1 p-4 space-y-6">
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Reimbursement Number')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded">{reimbursement.reimbursement_number}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('User')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded">{reimbursement.user?.name || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Category')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded">{reimbursement.category?.name || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Request Date')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded">{(reimbursement.request_date || reimbursement.created_at) ? formatDate(reimbursement.request_date || reimbursement.created_at) : '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Amount')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded font-semibold">{reimbursement.amount ? formatCurrency(reimbursement.amount) : '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Status')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 p-2">
                            <span className={`px-2 py-1 rounded-full text-sm ${
                                reimbursement.status === '1' ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' :
                                reimbursement.status === '2' ? 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200' :
                                'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200'
                            }`}>
                                {reimbursement.status === '1' ? t('Approved') :
                                 reimbursement.status === '2' ? t('Rejected') :
                                 t('Pending')}
                            </span>
                        </p>
                    </div>
                </div>

                {reimbursement.description && (
                    <div className="space-y-2 border-t pt-3">
                        <label className="text-sm font-medium text-gray-700">{t('Description')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded whitespace-pre-wrap">{reimbursement.description}</p>
                    </div>
                )}

                {reimbursement.status === '1' && (
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 border-t pt-3">
                        <div className="space-y-2">
                            <label className="text-sm font-medium text-gray-700">{t('Approved By')}</label>
                            <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded">{reimbursement.approver?.name || '-'}</p>
                        </div>
                        <div className="space-y-2">
                            <label className="text-sm font-medium text-gray-700">{t('Approved At')}</label>
                            <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded">{reimbursement.approved_date ? formatDateTime(reimbursement.approved_date) : '-'}</p>
                        </div>
                        <div className="space-y-2 md:col-span-2">
                            <label className="text-sm font-medium text-gray-700">{t('Approved Amount')}</label>
                            <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded font-semibold text-green-600 dark:text-green-400">{reimbursement.approved_amount ? formatCurrency(reimbursement.approved_amount) : '-'}</p>
                        </div>
                    </div>
                )}

                {reimbursement.status === '2' && (
                    <div className="space-y-2 border-t pt-3">
                        <label className="text-sm font-medium text-gray-700">{t('Rejection Reason')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-red-50 dark:bg-red-900/20 p-2 rounded text-red-700 dark:text-red-300">{reimbursement.rejection_reason || '-'}</p>
                    </div>
                )}

                {reimbursement.receipt_path && (
                    <div className="space-y-2 border-t pt-3">
                        <label className="text-sm font-medium text-gray-700 block">{t('Receipt')}</label>

                        <div className="border rounded-lg p-4 bg-gray-50 dark:bg-gray-800 inline-block">
                            <a href={getImagePath(reimbursement.receipt_path)} target="_blank" rel="noopener noreferrer" className="text-sm text-blue-600 dark:text-blue-300 hover:underline">
                                {/\.pdf$/i.test(reimbursement.receipt_path) ? t('Open receipt') : (
                                    <img
                                        src={getImagePath(reimbursement.receipt_path)}
                                        alt={t('Receipt')}
                                        className="max-w-full max-h-40 object-contain rounded"
                                    />
                                )}
                            </a>
                        </div>
                    </div>
                )}

                {customFields && customFields.length > 0 && (
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 border-t pt-6">
                        {customFields.map((field) => (
                            <div key={field.id} className="space-y-2">
                                <label className="text-sm font-medium text-gray-700">{field.label || field.name}</label>
                                <div className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded">
                                    {field.component}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </DialogContent>
    );
}
