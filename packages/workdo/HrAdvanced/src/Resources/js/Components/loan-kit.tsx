import { useTranslation } from 'react-i18next';
import { Pill } from '@/components/list-kit';
import { formatMoney } from '../Pages/Employees/types';

/* Shared labels, status pills, money and progress widgets for the HR Advanced loan pages (Release 4). */

export type Tone = 'blue' | 'emerald' | 'amber' | 'rose' | 'slate';

export interface EmployeeLoanBalance {
    open_balance: number;
    frozen_balance: number;
    outstanding_balance: number;
    open_loans_count: number;
    next_instalment: { loan_id: number; due_month: string; amount: number } | null;
    two_years_count: number;
    two_years_total: number;
}

/** Money as a number with 2 decimals, no currency symbol (the same helper the employee profile uses), always left-to-right. */
export function Money({ value, className = '' }: { value: number | string | null | undefined; className?: string }) {
    return <bdi dir="ltr" className={`tabular-nums ${className}`}>{formatMoney(value)}</bdi>;
}

export function useLoanStatusLabels(): Record<string, string> {
    const { t } = useTranslation();
    return {
        active: t('Active'),
        closed: t('Closed'),
        written_off: t('Written off'),
        settled_early: t('Settled early'),
        moved_to_settlement: t('Moved to settlement'),
        cancelled: t('Cancelled'),
    };
}

export const loanTone = (status: string): Tone =>
    ({ active: 'blue', closed: 'emerald', written_off: 'rose', settled_early: 'emerald', moved_to_settlement: 'amber', cancelled: 'slate' } as const)[status as 'active'] ?? 'slate';

export function LoanStatusPill({ status }: { status: string }) {
    const labels = useLoanStatusLabels();
    return <Pill tone={loanTone(status)}>{labels[status] ?? status}</Pill>;
}

export function useInstalmentStatusLabels(): Record<string, string> {
    const { t } = useTranslation();
    return {
        scheduled: t('Scheduled'),
        posted: t('Waiting for payroll'),
        paid: t('Paid'),
        skipped: t('Skipped'),
        written_off: t('Written off'),
        settled: t('Settled'),
        cancelled: t('Cancelled'),
    };
}

export const instalmentTone = (status: string): Tone =>
    ({ scheduled: 'slate', posted: 'amber', paid: 'emerald', skipped: 'amber', written_off: 'rose', settled: 'emerald', cancelled: 'slate' } as const)[status as 'paid'] ?? 'slate';

export function InstalmentPill({ status }: { status: string }) {
    const labels = useInstalmentStatusLabels();
    return <Pill tone={instalmentTone(status)}>{labels[status] ?? status}</Pill>;
}

export function useEventLabels(): Record<string, string> {
    const { t } = useTranslation();
    return {
        created: t('Loan created'),
        skip: t('Instalment skipped'),
        reschedule: t('Instalment rescheduled'),
        early_settle: t('Early settlement'),
        write_off: t('Written off'),
        moved_to_settlement: t('Moved to settlement'),
        restored: t('Restored'),
        settlement_closed: t('Closed by settlement'),
        payroll_posted: t('Deducted in payroll'),
        payroll_reversed: t('Payroll reversed'),
        cancelled: t('Cancelled'),
        import: t('Imported'),
    };
}

/** Share of the approved amount already recovered, 0-100. */
export const paidPercent = (approved: number, balance: number) => (typeof approved === 'number' && typeof balance === 'number' && approved > 0 ? Math.max(0, Math.min(100, Math.round(((approved - balance) / approved) * 100))) : 0);

/** A thin progress bar showing how much of the loan is repaid. */
export function LoanProgress({ approved, balance, className = '' }: { approved: number; balance: number; className?: string }) {
    const { t } = useTranslation();
    // Masked figures arrive as the string "****": no progress can be shown for them.
    if (typeof approved !== 'number' || typeof balance !== 'number') return null;
    const percent = paidPercent(approved, balance);
    return (
        <div className={className}>
            <div
                className="h-1.5 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-white/10"
                role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={percent} aria-label={t('Repaid')}
            >
                <div className="h-full rounded-full bg-emerald-500" style={{ width: `${percent}%` }} />
            </div>
            <p className="mt-1 text-[11px] text-muted-foreground"><bdi dir="ltr">{percent}%</bdi> {t('repaid')}</p>
        </div>
    );
}

/** A "YYYY-MM" label from a 'Y-m-d' month start. */
export const monthOf = (value: string | null | undefined) => (value ? value.slice(0, 7) : null);
