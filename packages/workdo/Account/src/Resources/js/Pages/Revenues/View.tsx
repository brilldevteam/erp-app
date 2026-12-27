import { DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useTranslation } from 'react-i18next';
import { formatDate, formatCurrency } from '@/utils/helpers';

interface Revenue {
    cost_centre?: { code: string; name: string } | null;
    id: number;
    revenue_number: string;
    revenue_date: string;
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

interface ShowRevenueProps {
    revenue: Revenue;
}

export default function Show({ revenue }: ShowRevenueProps) {
    const { t } = useTranslation();

    return (
        <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
            <DialogHeader className="pb-4 border-b">
                <div className="flex items-center gap-3">
                    <div>
                        <DialogTitle className="text-xl font-semibold">{t('Revenue Details')}</DialogTitle>
                    </div>
                </div>
            </DialogHeader>

            <div className="overflow-y-auto flex-1 p-4 space-y-6">
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Revenue Number')}</label>
                        <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{revenue.revenue_number}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Revenue Date')}</label>
                        <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{formatDate(revenue.revenue_date)}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Category')}</label>
                        <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{revenue.category?.category_name || '-'}</p>
                    </div>
                    {revenue.cost_centre && <div className="space-y-2"><label className="text-sm font-medium">{t('Cost Centre')}</label><p className="text-sm">{revenue.cost_centre.code} - {revenue.cost_centre.name}</p></div>}
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Bank Account')}</label>
                        <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{revenue.bank_account?.account_name || '-'}</p>
                    </div>
                    {revenue.chart_of_account && (
                        <div className="space-y-2">
                            <label className="text-sm font-medium text-gray-700">{t('Chart of Account')}</label>
                            <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{revenue.chart_of_account.account_code} - {revenue.chart_of_account.account_name}</p>
                        </div>
                    )}
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Amount')}</label>
                        <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{formatCurrency(revenue.amount)}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Status')}</label>
                        <p className="text-sm text-gray-900 p-2">
                            <span className={`px-2 py-1 rounded-full text-sm ${
                                revenue.status === 'posted' ? 'bg-green-100 text-green-800' :
                                revenue.status === 'approved' ? 'bg-blue-100 text-blue-800' :
                                'bg-yellow-100 text-yellow-800'
                            }`}>
                                {revenue.status === 'posted' ? t('Posted') :
                                 revenue.status === 'approved' ? t('Approved') :
                                 t('Draft')}
                            </span>
                        </p>
                    </div>
                    {revenue.reference_number && (
                        <div className="space-y-2">
                            <label className="text-sm font-medium text-gray-700">{t('Reference Number')}</label>
                            <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{revenue.reference_number}</p>
                        </div>
                    )}
                    {revenue.approved_by && (
                        <div className="space-y-2">
                            <label className="text-sm font-medium text-gray-700">{t('Approved By')}</label>
                            <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{revenue.approved_by.name}</p>
                        </div>
                    )}
                </div>

                {revenue.description && (
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700">{t('Description')}</label>
                        <p className="text-sm text-gray-900 bg-gray-50 dark:bg-white/5 p-2 rounded">{revenue.description}</p>
                    </div>
                )}
            </div>
        </DialogContent>
    );
}
