import { DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useTranslation } from 'react-i18next';
import { formatDate, formatCurrency } from '@/utils/helpers';

interface Expense {
    cost_centre?: { code: string; name: string } | null;
    id: number;
    expense_number: string;
    expense_date: string;
    category: { id: number; category_name: string };
    bank_account: { id: number; account_name: string };
    chart_of_account?: { id: number; account_code: string; account_name: string };
    amount: string;
    description: string;
    reference_number: string;
    status: 'draft' | 'approved' | 'posted';
    approved_by: { id: number; name: string } | null;
    creator: { id: number; name: string };
    created_at: string;
}

interface ShowExpenseProps {
    expense: Expense;
}

export default function Show({ expense }: ShowExpenseProps) {
    const { t } = useTranslation();

    return (
        <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
            <DialogHeader className="pb-4 border-b">
                <div className="flex items-center gap-3">
                    <div>
                        <DialogTitle className="text-xl font-semibold">{t('Expense Details')}</DialogTitle>
                    </div>
                </div>
            </DialogHeader>

            <div className="overflow-y-auto flex-1 p-4 space-y-6">
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Expense Number')}</label>
                        <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{expense.expense_number}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Expense Date')}</label>
                        <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{formatDate(expense.expense_date)}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Category')}</label>
                        <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{expense.category?.category_name || '-'}</p>
                    </div>
                    {expense.cost_centre && <div className="space-y-2"><label className="text-sm font-medium">{t('Cost Centre')}</label><p className="text-sm">{expense.cost_centre.code} - {expense.cost_centre.name}</p></div>}
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Bank Account')}</label>
                        <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{expense.bank_account?.account_name || '-'}</p>
                    </div>
                    {expense.chart_of_account && (
                        <div className="space-y-2">
                            <label className="text-sm font-medium text-gray-700">{t('Chart of Account')}</label>
                            <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{expense.chart_of_account.account_code} - {expense.chart_of_account.account_name}</p>
                        </div>
                    )}
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Amount')}</label>
                        <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{formatCurrency(expense.amount)}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Status')}</label>
                        <p className="text-sm text-gray-900 p-2">
                            <span className={`px-2 py-1 rounded-full text-sm ${
                                expense.status === 'posted' ? 'bg-green-100 text-green-800' :
                                expense.status === 'approved' ? 'bg-blue-100 text-blue-800' :
                                'bg-yellow-100 text-yellow-800'
                            }`}>
                                {expense.status === 'posted' ? t('Posted') :
                                 expense.status === 'approved' ? t('Approved') :
                                 t('Draft')}
                            </span>
                        </p>
                    </div>
                    {expense.reference_number && (
                        <div className="space-y-2">
                            <label className="text-sm font-medium text-gray-700">{t('Reference Number')}</label>
                            <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{expense.reference_number}</p>
                        </div>
                    )}
                    {expense.approved_by && (
                        <div className="space-y-2">
                            <label className="text-sm font-medium text-gray-700">{t('Approved By')}</label>
                            <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{expense.approved_by.name}</p>
                        </div>
                    )}
                </div>

                {expense.description && (
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Description')}</label>
                        <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{expense.description}</p>
                    </div>
                )}
            </div>
        </DialogContent>
    );
}
