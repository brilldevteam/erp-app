import { useTranslation } from 'react-i18next';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog'; 
import { formatCurrency, formatDate } from '@/utils/helpers';
import { User } from 'lucide-react';
import { usePageButtons } from '@/hooks/usePageButtons';

interface PayrollEntry {
    id: number;
    employee: {
        id: number;
        name: string;
        email: string;
        user: {
            name: string;
            email: string;
        };
    };
    basic_salary: number;
    total_allowances: number;
    total_manual_overtimes: number;
    total_deductions: number;
    total_loans: number;
    gross_pay: number;
    net_pay: number;
    attendance_overtime_amount: number;
    attendance_overtime_rate: number;
    working_days: number;
    present_days: number;
    half_days: number;
    absent_days: number;
    paid_leave_days: number;
    unpaid_leave_days: number;
    unpaid_holiday_days: number;
    manual_overtime_hours: number;
    attendance_overtime_hours: number;
    overtime_hours: number;
    per_day_salary: number;
    unpaid_leave_deduction: number;
    half_day_deduction: number;
    absent_day_deduction: number;
    unpaid_holiday_deduction: number;
    allowances_breakdown: Record<string, number>;
    deductions_breakdown: Record<string, number>;
    manual_overtimes_breakdown: Record<string, number>;
    loans_breakdown: Record<string, number>;
    leave_breakdown: Array<{
        date: string;
        end_date: string;
        leave_type: string;
        is_half_day: boolean;
        half_day_type: string | null;
        status: string;
        days: number;
        is_paid: boolean;
        deduction: number;
    }>;
}

interface Payroll {
    id: number;
    title: string;
    payroll_frequency: string;
    pay_period_start: string;
    pay_period_end: string;
    pay_date: string;
    status: string;
}

interface PayslipModalProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    payrollEntry: PayrollEntry | null;
    payroll: Payroll;
}

export function PayslipModal({ open, onOpenChange, payrollEntry, payroll }: PayslipModalProps) {
    const { t } = useTranslation();
    
    const signaturePrintButtons = usePageButtons('signaturePrintBtn', {
        invoice: payroll,
        invoiceType: 'payroll'
    });

    if (!payrollEntry) return null;

    const employeeName = payrollEntry.employee?.user?.name || payrollEntry.employee?.name;
    const employeeEmail = payrollEntry.employee?.user?.email || payrollEntry.employee?.email;

    // Group leave by type only (combining half-day and full-day instances of
    // the same type) so the payslip shows one summary line per leave type
    // (e.g. "Personal Leave 1.5 days") covering all leave taken, paid or unpaid.
    const leaveSummary = Object.values(
        (payrollEntry.leave_breakdown || [])
            .reduce((acc: Record<string, { leave_type: string; days: number; deduction: number }>, leave) => {
                const key = leave.leave_type;
                if (!acc[key]) {
                    acc[key] = { leave_type: leave.leave_type, days: 0, deduction: 0 };
                }
                acc[key].days += leave.days;
                acc[key].deduction += leave.deduction;
                return acc;
            }, {})
    );

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-w-4xl max-h-[90vh] overflow-hidden">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2 pb-4 dark:text-gray-100">
                        {t('Payslip')} - {employeeName}
                    </DialogTitle>
                </DialogHeader>

                <div className="space-y-6 overflow-y-auto max-h-[calc(90vh-8rem)]">
                    {/* Header Info */}
                    <div className="bg-white dark:bg-card p-4 border rounded-lg">
                        <div className="grid grid-cols-2 gap-6">
                            <div>
                                <div className="space-y-1 text-sm">
                                    <p className="font-bold dark:text-gray-100">{employeeName}</p>
                                    <p className="dark:text-gray-300">{employeeEmail}</p>
                                </div>
                            </div>
                            <div className="text-right">
                                <div className="space-y-1 text-sm">
                                    <p className="font-medium dark:text-gray-100">{payroll.title}</p>
                                    <p className="dark:text-gray-300">{formatDate(payroll.pay_period_start)} - {formatDate(payroll.pay_period_end)}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    {/* Attendance Summary */}
                    <div className="bg-white dark:bg-card border rounded-lg p-4">
                        <h3 className="font-semibold text-gray-700 dark:text-slate-300 mb-4">{t('Attendance Summary')}</h3>
                        <div className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-4">
                            <div className="text-center p-2 bg-blue-50 dark:bg-blue-950/40 rounded">
                                <p className="text-sm text-gray-600 dark:text-slate-300">{t('Working Days')}</p>
                                <p className="text-lg font-bold text-blue-600 dark:text-blue-300">{payrollEntry.working_days}</p>
                            </div>
                            <div className="text-center p-2 bg-green-50 dark:bg-green-950/40 rounded">
                                <p className="text-sm text-gray-600 dark:text-slate-300">{t('Present Days')}</p>
                                <p className="text-lg font-bold text-green-600 dark:text-green-300">{payrollEntry.present_days}</p>
                            </div>
                            <div className="text-center p-2 bg-red-50 dark:bg-red-950/40 rounded">
                                <p className="text-sm text-gray-600 dark:text-slate-300">{t('Absent Days')}</p>
                                <p className="text-lg font-bold text-red-600 dark:text-red-300">{payrollEntry.absent_days}</p>
                            </div>
                            <div className="text-center p-2 bg-orange-50 rounded">
                                <p className="text-sm text-gray-600">{t('Unpaid Holidays')}</p>
                                <p className="text-lg font-bold text-orange-600">{payrollEntry.unpaid_holiday_days}</p>
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-4">
                            <div className="text-center p-2 bg-purple-50 dark:bg-purple-950/40 rounded">
                                <p className="text-sm text-gray-600 dark:text-slate-300">{t('Manual OT Hours')}</p>
                                <p className="text-lg font-bold text-purple-600 dark:text-purple-300">{payrollEntry.manual_overtime_hours}</p>
                            </div>
                            <div className="text-center p-2 bg-indigo-50 dark:bg-indigo-950/40 rounded">
                                <p className="text-sm text-gray-600 dark:text-slate-300">{t('Attendance OT Hours')}</p>
                                <p className="text-lg font-bold text-indigo-600 dark:text-indigo-300">{payrollEntry.attendance_overtime_hours}</p>
                            </div>
                        </div>
                    </div>
                    {/* Pay Formula Summary */}
                    <div className="bg-blue-50 dark:bg-blue-900/20 dark:border dark:border-blue-800/30 rounded-lg p-3">

                        <div className="space-y-2">
                            <div className="text-xs">
                                <span className="font-semibold text-blue-800 dark:text-blue-300">{t('Gross Pay Formula')} :</span>
                                <span className="text-blue-800 dark:text-blue-300 ml-2 font-mono">{t('Total Earnings (Basic Salary + Allowances + Overtimes) - Total Leave Deductions')}</span>
                            </div>
                            <div className="text-xs">
                                <span className="font-semibold text-blue-800 dark:text-blue-300">{t('Net Pay Formula')} :</span>
                                <span className="text-blue-800 dark:text-blue-300 ml-2 font-mono">{t('Gross Pay - Total Deductions')}</span>
                            </div>
                        </div>
                    </div>
                    {/* Main Payslip Table */}
                    <div className="bg-white dark:bg-card border rounded-lg overflow-hidden">
                        <div className="grid grid-cols-2 gap-0">
                            {/* Earnings Section */}
                            <div className="border-r">
                                <div className="bg-green-50 dark:bg-green-950/40 px-4 py-3 border-b">
                                    <h3 className="font-semibold text-green-700 dark:text-green-300">{t('Earnings')}</h3>
                                </div>
                                <div className="p-4 space-y-3">
                                    <div className="flex justify-between py-2 border-b border-gray-100 dark:border-white/10">
                                        <span className="text-sm font-semibold">{t('Basic Salary')}</span>
                                        <span className="font-medium">{formatCurrency(payrollEntry.basic_salary)}</span>
                                    </div>

                                    {/* Allowances with breakdown */}
                                    {payrollEntry.total_allowances > 0 && (
                                        <div className="space-y-2">
                                            <div className="flex justify-between py-2 border-b border-gray-200 dark:border-zinc-700 font-medium">
                                                <span className="text-sm dark:text-gray-100">{t('Allowances')}</span>
                                                <span className="dark:text-gray-100">{formatCurrency(payrollEntry.total_allowances)}</span>
                                            </div>
                                            {Object.entries(payrollEntry.allowances_breakdown || {}).map(([name, amount]) => (
                                                <div key={name} className="flex justify-between py-1 text-xs text-gray-600 dark:text-gray-400 ml-4">
                                                    <span>• {name}</span>
                                                    <span>{formatCurrency(amount)}</span>
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                    {/* Manual Overtime with breakdown */}
                                    {payrollEntry.total_manual_overtimes > 0 && (
                                        <div className="space-y-2">
                                            <div className="flex justify-between py-2 border-b border-gray-200 dark:border-zinc-700 font-medium">
                                                <span className="text-sm dark:text-gray-100">{t('Manual Overtime')}</span>
                                                <span className="dark:text-gray-100">{formatCurrency(payrollEntry.total_manual_overtimes)}</span>
                                            </div>
                                            {Object.entries(payrollEntry.manual_overtimes_breakdown || {}).map(([name, amount]) => (
                                                <div key={name} className="flex justify-between py-1 text-xs text-gray-600 dark:text-gray-400 ml-4">
                                                    <span>• {name}</span>
                                                    <span>{formatCurrency(amount)}</span>
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                    {payrollEntry.attendance_overtime_amount > 0 && (
                                        <div className="flex justify-between py-2 border-b border-gray-100 dark:border-zinc-700 font-medium">
                                            <span className="text-sm dark:text-gray-100">{t('Attendance Overtime')}</span>
                                            <span className="dark:text-gray-100">{formatCurrency(payrollEntry.attendance_overtime_amount)}</span>
                                        </div>
                                    )}

                                    <div className="flex justify-between py-3 bg-green-50 dark:bg-green-900/20 px-3 rounded font-semibold text-green-700 dark:text-green-300">
                                        <span>{t('Total Earnings')}</span>
                                        <span>{formatCurrency(
                                            Number(payrollEntry.basic_salary) +
                                            Number(payrollEntry.total_allowances || 0) +
                                            Number(payrollEntry.total_manual_overtimes || 0) +
                                            Number(payrollEntry.attendance_overtime_amount || 0)
                                        )}</span>
                                    </div>
                                </div>
                            </div>

                            {/* Deductions Section */}
                            <div>
                                <div className="bg-red-50 dark:bg-red-900/20 px-4 py-3 border-b dark:border-zinc-700">
                                    <h3 className="font-semibold text-red-700 dark:text-red-300">{t('Deductions')}</h3>
                                </div>
                                <div className="p-4 space-y-3">
                                    {leaveSummary.map((leave, idx) => (
                                        <div key={idx} className="flex justify-between py-2 border-b border-gray-100 dark:border-zinc-700">
                                            <span className="text-sm dark:text-gray-100">{leave.leave_type} {leave.days} {t('days')}</span>
                                            <span className={leave.deduction > 0 ? 'font-medium text-red-600 dark:text-red-400' : 'text-gray-600 dark:text-gray-400'}>
                                                {leave.deduction > 0 ? formatCurrency(leave.deduction) : t('No deduction')}
                                            </span>
                                        </div>
                                    ))}

                                    <div className="flex justify-between py-2 border-b border-gray-100 dark:border-zinc-700">
                                        <span className="text-sm dark:text-gray-100">{t('Absent Days')} ({payrollEntry.absent_days} {t('days')})</span>
                                        <span className="font-medium text-red-600 dark:text-red-400">{formatCurrency(payrollEntry.absent_day_deduction)}</span>

                                    </div>

                                    <div className="flex justify-between py-2 border-b border-gray-100 dark:border-zinc-700">
                                        <span className="text-sm dark:text-gray-100">{t('Unpaid Holidays')} ({payrollEntry.unpaid_holiday_days} {t('days')})</span>
                                        <span className="font-medium text-red-600 dark:text-red-400">{formatCurrency(payrollEntry.unpaid_holiday_deduction)}</span>
                                    </div>

                                    {/* Total Leave Deductions */}
                                    {(payrollEntry.unpaid_leave_deduction > 0 || payrollEntry.absent_day_deduction > 0 || payrollEntry.unpaid_holiday_deduction > 0) && (
                                        <div className="flex justify-between py-3 bg-red-50 dark:bg-red-900/20 px-3 rounded font-semibold text-red-700 dark:text-red-300">
                                            <span>{t('Total Leave Deductions')}</span>
                                            <span>{formatCurrency(
                                                Number(payrollEntry.unpaid_leave_deduction) +
                                                Number(payrollEntry.absent_day_deduction) +
                                                Number(payrollEntry.unpaid_holiday_deduction)
                                            )}</span>
                                        </div>
                                    )}

                                    {/* Other Deductions with breakdown */}
                                    {payrollEntry.total_deductions > 0 && (
                                        <div className="space-y-2">
                                            <div className="flex justify-between py-2 border-b border-gray-200 dark:border-zinc-700 font-medium">
                                                <span className="text-sm dark:text-gray-100">{t('Other Deductions')}</span>
                                                <span className="dark:text-gray-100">{formatCurrency(payrollEntry.total_deductions)}</span>
                                            </div>
                                            {Object.entries(payrollEntry.deductions_breakdown || {}).map(([name, amount]) => (
                                                <div key={name} className="flex justify-between py-1 text-xs text-gray-600 dark:text-gray-400 ml-4">
                                                    <span>• {name}</span>
                                                    <span className="text-red-600 dark:text-red-400">{formatCurrency(amount)}</span>
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                    {/* Loans with breakdown */}
                                    {payrollEntry.total_loans > 0 && (
                                        <div className="space-y-2">
                                            <div className="flex justify-between py-2 border-b border-gray-200 dark:border-zinc-700 font-medium">
                                                <span className="text-sm dark:text-gray-100">{t('Loans')}</span>
                                                <span className="dark:text-gray-100">{formatCurrency(payrollEntry.total_loans)}</span>
                                            </div>
                                            {Object.entries(payrollEntry.loans_breakdown || {}).map(([name, amount]) => (
                                                <div key={name} className="flex justify-between py-1 text-xs text-gray-600 dark:text-gray-400 ml-4">
                                                    <span>• {name}</span>
                                                    <span className="text-red-600 dark:text-red-400">{formatCurrency(amount)}</span>
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                    <div className="flex justify-between py-3 bg-red-50 dark:bg-red-950/40 px-3 rounded font-semibold text-red-700 dark:text-red-300">
                                        <span>{t('Total Deductions')}</span>
                                        <span>{formatCurrency(
                                            Number(payrollEntry.total_deductions || 0) +
                                            Number(payrollEntry.total_loans || 0)
                                        )}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Gross Pay and Net Pay Section */}
                        <div className="px-5 py-4 border-t-2 border-gray-200 dark:border-white/10 space-y-3">
                            <div className="bg-green-50 dark:bg-green-950/40 px-4 py-3 rounded-lg">
                                <div className="flex justify-between items-center">
                                    <div className="flex items-center gap-2">
                                        <span className="text-lg font-bold text-green-800 dark:text-green-300">{t('Gross Pay')}</span>
                                        <span className="text-xs text-green-600 dark:text-green-300">
                                            ( {formatCurrency(
                                                Number(payrollEntry.basic_salary) +
                                                Number(payrollEntry.total_allowances || 0) +
                                                Number(payrollEntry.total_manual_overtimes || 0) +
                                                Number(payrollEntry.attendance_overtime_amount || 0)
                                            )} - {formatCurrency(
                                                Number(payrollEntry.unpaid_leave_deduction || 0) +
                                                Number(payrollEntry.absent_day_deduction || 0) +
                                                Number(payrollEntry.unpaid_holiday_deduction || 0)
                                            )} )
                                        </span>
                                    </div>
                                    <span className="text-lg font-bold text-green-800 dark:text-green-300">{formatCurrency(payrollEntry.gross_pay)}</span>
                                </div>
                            </div>
                            <div className="bg-blue-50 dark:bg-blue-950/40 px-4 py-3 rounded-lg">
                                <div className="flex justify-between items-center">
                                    <div className="flex items-center gap-2">
                                        <span className="text-lg font-bold text-blue-800 dark:text-blue-300">{t('Net Pay')}</span>
                                        <span className="text-xs text-blue-600 dark:text-blue-300">
                                            ( {formatCurrency(payrollEntry.gross_pay)} - {formatCurrency(
                                                Number(payrollEntry.total_deductions || 0) +
                                                Number(payrollEntry.total_loans || 0)
                                            )} )
                                        </span>
                                    </div>
                                    <span className="text-lg font-bold text-blue-800 dark:text-blue-300">{formatCurrency(payrollEntry.net_pay)}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    {/* Signature */}
                    {signaturePrintButtons.length > 0 && signaturePrintButtons.map((button) => (
                        <div key={button.id}>{button.component}</div>
                    ))}
                </div>
            </DialogContent>
        </Dialog>
    );
}