import { useTranslation } from 'react-i18next';
import { Money } from './loan-kit';

/* Types and helpers shared by the exit case page and the settlement pages (Release 4). Money is always shown through the loan-kit Money component. */

export type LineKind = 'salary' | 'leave' | 'eos' | 'ticket' | 'addition' | 'loan' | 'charge' | 'deduction';

export interface SettlementLine {
    id: number;
    kind: LineKind;
    label: string;
    direction: 'payment' | 'deduction';
    amount: number | string | null;
    post_to_payroll: boolean;
    is_manual: boolean;
    notes: string | null;
}

export interface SettlementView {
    id: number;
    number: string;
    exit_case_id: number;
    employee_id: number;
    status: string;
    as_of_date: string | null;
    masked: boolean;
    years_of_service: number | null;
    unpaid_days: number | null;
    leave_balance_days: number | null;
    basic_salary: number | string | null;
    salary_amount: number | string | null;
    leave_amount: number | string | null;
    eos_amount: number | string | null;
    eos_override_amount: number | string | null;
    eos_override_reason: string | null;
    eos_is_overridden: boolean;
    ticket_amount: number | string | null;
    additions_total: number | string | null;
    loan_balance: number | string | null;
    charges_total: number | string | null;
    deductions_total: number | string | null;
    net_amount: number | string | null;
    employee_owes: boolean;
    calculated_at: string | null;
    submitted_at: string | null;
    approved_at: string | null;
    posted_at: string | null;
    has_pdf: boolean;
    approval_request_id: number | null;
    lines: SettlementLine[];
    unpriced_items: Array<{ label: string; status: 'damaged' | 'missing' }>;
    notes: { leave_clamped: boolean; eos_eligible: boolean | null; eos_days_per_year: number | null };
}

export function useLineKindLabels(): Record<string, string> {
    const { t } = useTranslation();
    return {
        salary: t('Salary to the last working day'),
        leave: t('Unused leave payout'),
        eos: t('End of service'),
        ticket: t('Ticket'),
        addition: t('Addition'),
        loan: t('Loan recovery'),
        charge: t('Charge for missing or damaged items'),
        deduction: t('Other deduction'),
    };
}

export const kindDirection = (kind: string): 'payment' | 'deduction' => (kind === 'ticket' || kind === 'addition' || kind === 'salary' || kind === 'leave' || kind === 'eos' ? 'payment' : 'deduction');

/** Sum of line amounts that count in the net (the salary line is information only). Null when the amounts are hidden. */
export function sumLines(lines: SettlementLine[], direction: 'payment' | 'deduction'): number | null {
    const counted = lines.filter(l => l.direction === direction && l.post_to_payroll);
    if (counted.some(l => l.amount === null || l.amount === undefined || l.amount === '' || !Number.isFinite(Number(l.amount)))) return null;
    return counted.reduce((total, l) => total + Number(l.amount), 0);
}

/** The signed net amount: a negative figure means the employee owes the company. */
export function NetAmount({ value, owes, className = '' }: { value: number | string | null; owes: boolean; className?: string }) {
    const { t } = useTranslation();
    return (
        <div className={className}>
            <p className={`text-3xl font-semibold tabular-nums sm:text-4xl ${value === null ? 'text-slate-400' : owes ? 'text-rose-700 dark:text-rose-300' : 'text-emerald-700 dark:text-emerald-300'}`}>
                <Money value={value} />
            </p>
            {value !== null && <p className={`mt-1 text-sm font-medium ${owes ? 'text-rose-700 dark:text-rose-300' : 'text-emerald-700 dark:text-emerald-300'}`}>{owes ? t('The employee owes the company this amount.') : t('The company pays the employee this amount.')}</p>}
        </div>
    );
}
