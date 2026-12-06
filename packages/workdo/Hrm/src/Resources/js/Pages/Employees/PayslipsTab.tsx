import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Card, CardContent } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Eye, DollarSign } from 'lucide-react';
import { formatCurrency } from '@/utils/helpers';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { PayslipModal } from "../Payrolls/payslip/PayslipModal";

interface PayslipData {
    id: number;
    payroll_id: number;
    employee_id: number;
    basic_salary: number;
    total_allowances: number;
    total_manual_overtimes: number;
    total_deductions: number;
    total_loans: number;
    gross_pay: number;
    net_pay: number;
    total_earnings: number;
    total_deductions_with_loans: number;
    status: string;
    month: string;
    pay_period_start: string;
    pay_period_end: string;
    pay_date: string;
    payroll: {
        id: number;
        title: string;
        payroll_frequency: string;
        pay_period_start: string;
        pay_period_end: string;
        pay_date: string;
        status: string;
    };
}

export default function PayslipsTab({ payslips }: { payslips: PayslipData[] }) {
    const { t } = useTranslation();
    const [isPayslipModalOpen, setIsPayslipModalOpen] = useState(false);
    const [selectedPayslip, setSelectedPayslip] = useState<PayslipData | null>(null);

    const getStatusBadgeColor = (status: string) => {
        const statusColors: Record<string, string> = {
            'approved': 'bg-green-100 text-green-800',
            'pending': 'bg-yellow-100 text-yellow-800',
            'rejected': 'bg-red-100 text-red-800',
            'draft': 'bg-gray-100 text-gray-800',
        };
        return statusColors[status?.toLowerCase()] || 'bg-gray-100 text-gray-800';
    };

    const formatMonth = (dateString: string) => {
        if (!dateString) return '-';
        const date = new Date(dateString);
        return date.toLocaleDateString('en-US', { year: 'numeric', month: 'short' });
    };

    return (
        <>
            <Card className="shadow-sm border-0">
                <CardContent className="p-6">
                    {payslips && payslips.length > 0 ? (
                        <div className={`overflow-x-auto ${
                            payslips.length > 10 ? 'max-h-[500px] overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100' : ''
                        }`}>
                            <table className="w-full text-sm">
                                <thead className="sticky top-0 bg-gray-50 dark:bg-slate-700 z-10">
                                    <tr className="border-b-2 border-gray-200 dark:border-slate-600">
                                        <th className="px-4 py-4 text-left font-semibold text-gray-900 dark:text-gray-200">{t('Month')}</th>
                                        <th className="px-4 py-4 text-right font-semibold text-gray-900 dark:text-gray-200">{t('Net Salary')}</th>
                                        <th className="px-4 py-4 text-right font-semibold text-gray-900 dark:text-gray-200">{t('Basic Salary')}</th>
                                        <th className="px-4 py-4 text-right font-semibold text-gray-900 dark:text-gray-200">{t('Total Earnings')}</th>
                                        <th className="px-4 py-4 text-right font-semibold text-gray-900 dark:text-gray-200">{t('Total Deductions')}</th>
                                        <th className="px-4 py-4 text-center font-semibold text-gray-900 dark:text-gray-200">{t('Status')}</th>
                                        <th className="px-4 py-4 text-center font-semibold text-gray-900 dark:text-gray-200">{t('Action')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100 dark:divide-slate-700">
                                    {payslips.map((payslip: PayslipData) => (
                                        <tr key={payslip.id} className="hover:bg-gray-50 dark:hover:bg-slate-600 transition-colors">
                                            <td className="px-4 py-4 text-gray-900 dark:text-gray-100">
                                                {formatMonth(payslip.month || payslip.pay_period_start)}
                                            </td>
                                            <td className="px-4 py-4 text-right text-gray-900 dark:text-gray-100">
                                                {formatCurrency(payslip.net_pay || 0)}
                                            </td>
                                            <td className="px-4 py-4 text-right text-gray-900 dark:text-gray-100">
                                                {formatCurrency(payslip.basic_salary || 0)}
                                            </td>
                                            <td className="px-4 py-4 text-right text-gray-900 dark:text-gray-100">
                                                {formatCurrency(payslip.total_earnings || 0)}
                                            </td>
                                            <td className="px-4 py-4 text-right text-gray-900 dark:text-gray-100">
                                                {formatCurrency(payslip.total_deductions_with_loans || 0)}
                                            </td>
                                            <td className="px-4 py-4 text-center">
                                                <Badge className={`capitalize ${getStatusBadgeColor(payslip.status)}`}>
                                                    {payslip.status || 'draft'}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-4 text-center">
                                                <TooltipProvider>
                                                    <Tooltip delayDuration={0}>
                                                        <TooltipTrigger asChild>
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                onClick={() => {
                                                                    setSelectedPayslip(payslip);
                                                                    setIsPayslipModalOpen(true);
                                                                }}
                                                                className="h-8 w-8 p-0 text-green-500 hover:text-green-600 hover:bg-green-50"
                                                            >
                                                                <Eye className="h-4 w-4" />
                                                            </Button>
                                                        </TooltipTrigger>
                                                        <TooltipContent><p>{t('View')}</p></TooltipContent>
                                                    </Tooltip>
                                                </TooltipProvider>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <div className="flex flex-col items-center justify-center py-12 text-center">
                            <DollarSign className="h-10 w-10 text-gray-300 mb-3" />
                            <h4 className="font-medium text-gray-700">{t('No Payslips Found')}</h4>
                            <p className="text-sm text-gray-500 mt-1">{t('No payslips have been generated for this employee since joining.')}</p>
                        </div>
                    )}
                </CardContent>
            </Card>

            {/* Payslip Modal */}
            {selectedPayslip && (
                <PayslipModal
                    open={isPayslipModalOpen}
                    onOpenChange={(open) => {
                        setIsPayslipModalOpen(open);
                        if (!open) setSelectedPayslip(null);
                    }}
                    payrollEntry={selectedPayslip}
                    payroll={{
                        id: selectedPayslip.payroll_id || 1,
                        title: selectedPayslip.payroll?.title || 'Payslip',
                        payroll_frequency: selectedPayslip.payroll?.payroll_frequency || 'monthly',
                        pay_period_start: selectedPayslip.payroll?.pay_period_start || selectedPayslip.pay_period_start || '',
                        pay_period_end: selectedPayslip.payroll?.pay_period_end || selectedPayslip.pay_period_end || '',
                        pay_date: selectedPayslip.payroll?.pay_date || selectedPayslip.pay_date || '',
                        status: selectedPayslip.status || 'draft'
                    }}
                />
            )}
        </>
    );
}
