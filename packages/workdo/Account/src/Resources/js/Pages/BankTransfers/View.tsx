import { useTranslation } from 'react-i18next';
import { DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { BankTransfer } from './types';
import { formatDate, formatCurrency } from '@/utils/helpers';
import { ArrowRight, Banknote, FileText } from 'lucide-react';

interface ViewProps {
    banktransfer: BankTransfer;
}

export default function View({ banktransfer }: ViewProps) {
    const { t } = useTranslation();

    const statusConfig: Record<string, { label: string; className: string }> = {
        completed: { label: t('Completed'), className: 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300' },
        pending:   { label: t('Pending'),   className: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300' },
        failed:    { label: t('Failed'),    className: 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300' },
    };
    const status = statusConfig[banktransfer.status] ?? statusConfig.pending;

    const totalAmount = Number(banktransfer.transfer_amount) + Number(banktransfer.transfer_charges ?? 0);

    return (
        <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
            <DialogHeader className="pb-4 border-b dark:border-slate-700">
                <DialogTitle className="text-xl font-semibold">{t('Bank Transfer Details')}</DialogTitle>
            </DialogHeader>

            <div className="py-4 space-y-4">

                {/* Transfer Number + Date + Status */}
                <div className="grid grid-cols-3 gap-3">
                    <div className="space-y-1">
                        <p className="text-xs text-gray-500 dark:text-gray-400">{t('Transfer No.')}</p>
                        <p className="text-sm font-semibold text-gray-900 dark:text-white">{banktransfer.transfer_number}</p>
                    </div>
                    <div className="space-y-1">
                        <p className="text-xs text-gray-500 dark:text-gray-400">{t('Date')}</p>
                        <p className="text-sm font-medium text-gray-900 dark:text-white">{formatDate(banktransfer.transfer_date)}</p>
                    </div>
                    <div className="space-y-1">
                        <p className="text-xs text-gray-500 dark:text-gray-400">{t('Status')}</p>
                        <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-xs ${status.className}`}>
                            {status.label}
                        </span>
                    </div>
                </div>

                {/* From → To Account */}
                <div className="bg-gray-50 dark:bg-slate-800 rounded-lg p-4">
                    <p className="text-xs text-gray-500 dark:text-gray-400 mb-3">{t('Transfer Route')}</p>
                    <div className="flex items-center gap-2">
                        {/* From */}
                        <div className="flex-1 bg-white dark:bg-slate-700 rounded-md p-3 border border-gray-200 dark:border-slate-600">
                            <p className="text-xs text-gray-500 dark:text-gray-400 mb-1">{t('From')}</p>
                            <p className="text-sm font-semibold text-gray-900 dark:text-white leading-tight">{banktransfer.from_account.account_name}</p>
                            <p className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{banktransfer.from_account.account_number}</p>
                        </div>

                        {/* Arrow */}
                        <div className="flex-shrink-0 w-8 h-8 rounded-full bg-primary/10 flex items-center justify-center">
                            <ArrowRight className="w-4 h-4 text-primary" />
                        </div>

                        {/* To */}
                        <div className="flex-1 bg-white dark:bg-slate-700 rounded-md p-3 border border-gray-200 dark:border-slate-600">
                            <p className="text-xs text-gray-500 dark:text-gray-400 mb-1">{t('To')}</p>
                            <p className="text-sm font-semibold text-gray-900 dark:text-white leading-tight">{banktransfer.to_account.account_name}</p>
                            <p className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{banktransfer.to_account.account_number}</p>
                        </div>
                    </div>
                </div>

                {/* Amount Summary */}
                <div className="bg-gray-50 dark:bg-slate-800 rounded-lg p-4">
                    <p className="text-xs text-gray-500 dark:text-gray-400 mb-3">{t('Amount Summary')}</p>
                    <div className="space-y-2">
                        <div className="flex justify-between items-center">
                            <span className="text-sm text-gray-600 dark:text-gray-400">{t('Transfer Amount')}</span>
                            <span className="text-sm font-semibold text-gray-900 dark:text-white">{formatCurrency(banktransfer.transfer_amount)}</span>
                        </div>
                        <div className="flex justify-between items-center">
                            <span className="text-sm text-gray-600 dark:text-gray-400">{t('Transfer Charges')}</span>
                            <span className="text-sm font-medium text-orange-600 dark:text-orange-400">{formatCurrency(banktransfer.transfer_charges)}</span>
                        </div>
                        <div className="border-t dark:border-slate-600 pt-2 flex justify-between items-center">
                            <span className="text-sm font-semibold text-gray-700 dark:text-gray-300">{t('Total Amount')}</span>
                            <span className="text-base font-bold text-red-600 dark:text-red-400">{formatCurrency(totalAmount)}</span>
                        </div>
                    </div>
                </div>

                {/* Reference + Description */}
                <div className="grid grid-cols-1 gap-3">
                    {banktransfer.reference_number && (
                        <div className="space-y-1">
                            <p className="text-xs text-gray-500 dark:text-gray-400">{t('Reference Number')}</p>
                            <p className="text-sm font-medium text-gray-900 dark:text-white bg-gray-50 dark:bg-slate-800 px-3 py-2 rounded-md">{banktransfer.reference_number}</p>
                        </div>
                    )}
                    {banktransfer.description && (
                        <div className="space-y-1">
                            <p className="text-xs text-gray-500 dark:text-gray-400">{t('Description')}</p>
                            <p className="text-sm text-gray-700 dark:text-gray-300 bg-gray-50 dark:bg-slate-800 px-3 py-2 rounded-md">{banktransfer.description}</p>
                        </div>
                    )}
                </div>

                {/* Created At */}
                <div className="pt-2 border-t dark:border-slate-700">
                    <p className="text-xs text-gray-400 dark:text-gray-500">{t('Created At')}: {formatDate(banktransfer.created_at)}</p>
                </div>

            </div>
        </DialogContent>
    );
}
