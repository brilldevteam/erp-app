import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { PettyCashRequest } from './types';
import { formatDate, formatDateTime, formatCurrency } from '@/utils/helpers';
import SavedPettyCashDocuments from '../Shared/SavedPettyCashDocuments';
import { useFormFields } from '@/hooks/useFormFields';

interface ViewProps {
    pettycashrequest: PettyCashRequest;
    canEdit?: boolean;
}

export default function View({ pettycashrequest, canEdit = false }: ViewProps) {
    const { t } = useTranslation();

    // Custom fields hook
    const customFields = useFormFields('getCustomFields', { ...pettycashrequest, module: 'PettyCashManagement', sub_module: 'Petty Cash Requests', id: pettycashrequest.id }, () => { }, {}, 'view', t);

    return (
        <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
            <DialogHeader className="pb-4 border-b">
                <div className="flex items-center gap-3">
                    <div>
                        <DialogTitle className="text-xl font-semibold">{t('Petty Cash Request Details')}</DialogTitle>
                    </div>
                </div>
            </DialogHeader>

            <div className="overflow-y-auto flex-1 p-4 space-y-6">
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Request Number')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded">{pettycashrequest.request_number}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Requested By')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded">{pettycashrequest.user?.name || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Category')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded">{pettycashrequest.category?.name || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Request Date')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded">{formatDate(pettycashrequest.request_date || pettycashrequest.created_at)}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Requested Amount')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded font-semibold">{formatCurrency(pettycashrequest.requested_amount)}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Status')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 p-2">
                            <span className={`px-2 py-1 rounded-full text-sm ${
                                pettycashrequest.status === '1' ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' :
                                pettycashrequest.status === '2' ? 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200' :
                                'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200'
                            }`}>
                                {pettycashrequest.status === '1' ? t('Approved') :
                                 pettycashrequest.status === '2' ? t('Rejected') :
                                 t('Pending')}
                            </span>
                        </p>
                    </div>
                </div>

                {pettycashrequest.status === '1' && (
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 border-t pt-3">
                        <div className="space-y-2">
                            <label className="text-sm font-medium text-gray-700">{t('Approved By')}</label>
                            <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded">{pettycashrequest.approver?.name || '-'}</p>
                        </div>
                        <div className="space-y-2">
                            <label className="text-sm font-medium text-gray-700">{t('Approved At')}</label>
                            <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded">{pettycashrequest.approved_at ? formatDateTime(pettycashrequest.approved_at) : '-'}</p>
                        </div>
                        <div className="space-y-2">
                            <label className="text-sm font-medium text-gray-700">{t('Approved Amount')}</label>
                            <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded font-semibold text-green-600 dark:text-green-400">{pettycashrequest.approved_amount ? formatCurrency(pettycashrequest.approved_amount) : '-'}</p>
                        </div>
                    </div>
                )}

                {pettycashrequest.status === '2' && (
                    <div className="space-y-2 border-t pt-3">
                        <label className="text-sm font-medium text-gray-700">{t('Rejection Reason')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-red-50 dark:bg-red-900/20 p-2 rounded text-red-700 dark:text-red-300">{pettycashrequest.rejection_reason || '-'}</p>
                    </div>
                )}

                {pettycashrequest.remarks && (
                    <div className="space-y-2 border-t pt-3">
                        <label className="text-sm font-medium text-gray-700">{t('Remarks')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-gray-800 p-2 rounded">{pettycashrequest.remarks}</p>
                    </div>
                )}

                {customFields && customFields.length > 0 && (
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 border-t pt-3">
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

                <SavedPettyCashDocuments type="request" recordId={pettycashrequest.id} attachments={pettycashrequest.attachments || []} canAttach={canEdit} canRemove={canEdit} />
            </div>
        </DialogContent>
    );
}
