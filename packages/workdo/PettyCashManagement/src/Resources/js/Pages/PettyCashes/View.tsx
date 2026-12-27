import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { DollarSign, Eye, Calendar, TrendingDown, TrendingUp } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { DataTable } from "@/components/ui/data-table";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { formatDate, formatCurrency } from '@/utils/helpers';
import { PettyCash, PettyCashExpense } from './types';
import SavedPettyCashDocuments from '../Shared/SavedPettyCashDocuments';
interface ViewProps {
    pettycash: PettyCash;
    canEdit?: boolean;
}



export default function View({ pettycash, canEdit = false }: ViewProps) {
    const { t } = useTranslation();
    const expenses = pettycash.expenses || [];

    const expenseColumns = [
        {
            key: 'request_reimbursement_number',
            header: t('Request/Reimbursement Number'),
            sortable: false,
            render: (value: string, row: PettyCashExpense) => {
                return row.request?.request_number || row.reimbursement?.reimbursement_number || '-';
            }
        },
        {
            key: 'user',
            header: t('User'),
            sortable: false,
            render: (value: string, row: PettyCashExpense) => row.request?.user?.name || row.reimbursement?.user?.name || '-'
        },
        {
            key: 'category',
            header: t('Category'),
            sortable: false,
            render: (value: string, row: PettyCashExpense) => row.request?.category?.name || row.reimbursement?.category?.name || '-'
        },
        {
            key: 'type',
            header: t('Type'),
            sortable: false,
            render: (value: string) => {
                const options: any = {
                    "pettycash": t('Petty Cash'),
                    "reimbursement": t('Reimbursement')
                };
                return options[value] || value || '-';
            }
        },
        {
            key: 'amount',
            header: t('Amount'),
            sortable: false,
            render: (value: string) => formatCurrency(value) || '-'
        },
        {
            key: 'approved_at',
            header: t('Approved At'),
            sortable: false,
            render: (value: string) => value ? formatDate(value) : '-'
        },
        {
            key: 'approved_by',
            header: t('Approved By'),
            sortable: false,
            render: (value: string, row: PettyCashExpense) => row.approver?.name || '-'
        }
    ];

    return (
        <DialogContent className="max-w-6xl max-h-[90vh] overflow-y-auto">
            <DialogHeader className="pb-4 border-b">
                <DialogTitle className="text-xl font-semibold">{t('Petty Cash Expenses')}</DialogTitle>
            </DialogHeader>

            <div className="p-6 space-y-6">
                {/* Petty Cash Summary */}
                <div className="bg-gradient-to-br from-blue-50 dark:from-blue-950 to-blue-100 dark:to-blue-900 rounded-lg p-6 border border-blue-200 dark:border-blue-800">
                    <div className="flex items-center justify-between mb-6">
                        <h3 className="text-lg font-semibold text-blue-900 dark:text-blue-100">{t('Petty Cash Summary')}</h3>
                        <span className="text-sm font-medium px-3 py-1 bg-blue-200 dark:bg-blue-800 text-blue-900 dark:text-blue-100 rounded-full">{pettycash.pettycash_number}</span>
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div className="bg-white dark:bg-gray-800 rounded-lg p-4 border border-blue-100 dark:border-blue-700">
                            <div className="flex items-center justify-between mb-2">
                                <label className="text-xs font-medium text-gray-600 dark:text-gray-400 uppercase tracking-wide">{t('Date')}</label>
                                <Calendar className="h-4 w-4 text-blue-500" />
                            </div>
                            <p className="text-lg font-bold text-gray-900 dark:text-gray-100">{formatDate(pettycash.date)}</p>
                        </div>
                        <div className="bg-white dark:bg-gray-800 rounded-lg p-4 border border-blue-100 dark:border-blue-700">
                            <div className="flex items-center justify-between mb-2">
                                <label className="text-xs font-medium text-gray-600 dark:text-gray-400 uppercase tracking-wide">{t('Total Balance')}</label>
                                <DollarSign className="h-4 w-4 text-green-500" />
                            </div>
                            <p className="text-lg font-bold text-green-600 dark:text-green-400">{formatCurrency(pettycash.total_balance)}</p>
                            {Number(pettycash.corrected_amount) > 0 && <p className="text-xs text-amber-600 dark:text-amber-300">{t('Corrections')}: +{formatCurrency(pettycash.corrected_amount)}</p>}
                        </div>
                        <div className="bg-white dark:bg-gray-800 rounded-lg p-4 border border-blue-100 dark:border-blue-700">
                            <div className="flex items-center justify-between mb-2">
                                <label className="text-xs font-medium text-gray-600 dark:text-gray-400 uppercase tracking-wide">{t('Total Expense')}</label>
                                <TrendingDown className="h-4 w-4 text-red-500" />
                            </div>
                            <p className="text-lg font-bold text-red-600 dark:text-red-400">{formatCurrency(pettycash.total_expense)}</p>
                        </div>
                        <div className="bg-white dark:bg-gray-800 rounded-lg p-4 border border-blue-100 dark:border-blue-700">
                            <div className="flex items-center justify-between mb-2">
                                <label className="text-xs font-medium text-gray-600 dark:text-gray-400 uppercase tracking-wide">{t('Closing Balance')}</label>
                                <TrendingUp className="h-4 w-4 text-emerald-500" />
                            </div>
                            <p className="text-lg font-bold text-emerald-600 dark:text-emerald-400">{formatCurrency(pettycash.closing_balance)}</p>
                        </div>
                    </div>
                </div>

                {/* Expenses Table */}
                <div>
                    <h3 className="text-lg font-semibold mb-4">{t('Expense Details')} ({expenses.length} {t('items')})</h3>
                    {expenses.length > 0 ? (
                        <div className="border rounded-lg">
                            <DataTable
                                data={expenses}
                                columns={expenseColumns}
                                className="rounded-lg"
                            />
                        </div>
                    ) : (
                        <div className="text-center py-8 bg-gray-50 dark:bg-white/5 rounded-lg">
                            <DollarSign className="h-12 w-12 text-gray-400 mx-auto mb-2" />
                            <p className="text-gray-500 dark:text-slate-400">{t('No expenses found for this petty cash')}</p>
                        </div>
                    )}
                </div>

                <SavedPettyCashDocuments type="fund" recordId={pettycash.id} attachments={pettycash.attachments || []} canAttach={canEdit} canRemove={canEdit} />
            </div>
        </DialogContent>
    );
}
