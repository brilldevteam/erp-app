import type { ComponentType, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle } from 'lucide-react';
import { Pill } from '@/components/list-kit';

/* Shared types, labels and small widgets for the HR Advanced leave pages (Release 2). */

export interface PolicyRow {
    id: number;
    kind: string;
    leave_type_id: number | null;
    leave_type_name: string | null;
    grade_id: number | null;
    grade: { id: number; name_en: string; name_ar?: string | null } | null;
    establishment_id: number | null;
    establishment: { id: number; name_en: string; name_ar?: string | null } | null;
    is_default: boolean;
    is_paid: string;
    entitlement_days_per_year: number | null;
    accrual: string;
    paid_days: number | null;
    max_days_per_request: number | null;
    max_requests_per_year: number | null;
    day_basis: string;
    half_day_allowed: boolean;
    requires_attachment: boolean;
    requires_reason: boolean;
    once_in_service: boolean;
    female_only: boolean;
    excess_from_annual: boolean;
    counts_holidays_in_delay: boolean;
    ticket_mode: string;
    notes: string | null;
    is_active: boolean;
    values_unconfirmed: boolean;
}

export interface BalanceSummary { opening: number; accrued: number; taken: number; adjusted: number; closing: number }
export interface PersonOpt { id: number; employee_no: string | null; name: string | null }
export interface NamePair { name_en: string | null; name_ar: string | null }

export const num = (value: number | null | undefined) => (value === null || value === undefined ? '-' : String(Math.round(value * 100) / 100));

export function useKindLabels(): Record<string, string> {
    const { t } = useTranslation();
    return {
        annual: t('Annual leave'),
        business: t('Business leave'),
        emergency: t('Emergency leave'),
        unpaid: t('Unpaid leave'),
        local: t('Local leave'),
        sick: t('Sick leave'),
        undertime: t('Undertime'),
        maternity: t('Maternity leave'),
        hajj: t('Hajj leave'),
        omrah: t('Umrah leave'),
    };
}

export function useStateLabels(): Record<string, string> {
    const { t } = useTranslation();
    return { requested: t('Requested'), approved: t('Approved'), rejected: t('Rejected'), cancelled: t('Cancelled'), ended: t('Ended') };
}

export function useTicketLabels(): Record<string, string> {
    const { t } = useTranslation();
    return {
        none: t('No ticket'),
        company: t('Company ticket'),
        allowance: t('Ticket allowance'),
        not_required: t('Ticket not required'),
        employee_choice: t('Employee chooses'),
    };
}

export function useEntryLabels(): Record<string, string> {
    const { t } = useTranslation();
    return { opening: t('Opening balance'), accrual: t('Accrual'), taken: t('Leave taken'), adjustment: t('Adjustment'), reversal: t('Reversal') };
}

export function useWarningLabel() {
    const { t } = useTranslation();
    return (code: string): string => {
        switch (code) {
            case 'policy_not_set': return t('Policy values not confirmed. HR has not confirmed the entitlement for this leave, so the balance cannot be checked.');
            case 'excess_from_annual': return t('Days above the limit for this leave are taken from the annual leave balance.');
            case 'expiry_overlap:qid': return t('The QID expires on or before the end of this leave.');
            case 'expiry_overlap:passport': return t('The passport expires on or before the end of this leave.');
            case 'handover_not_confirmed': return t('The handover has not been confirmed yet.');
            case 'on_leave_overdue': return t('The employee should have returned already and has not been recorded back.');
            default: return code;
        }
    };
}

export const stateTone = (state: string): 'blue' | 'emerald' | 'amber' | 'rose' | 'slate' =>
    ({ requested: 'amber', approved: 'emerald', rejected: 'rose', cancelled: 'slate', ended: 'blue' } as const)[state as 'requested'] ?? 'slate';

export function StatePill({ state }: { state: string }) {
    const labels = useStateLabels();
    return <Pill tone={stateTone(state)}>{labels[state] ?? state}</Pill>;
}

/** Amber notice box, used for warnings and "policy values not confirmed". */
export function Notice({ children, tone = 'amber', icon: Icon = AlertTriangle }: { children: ReactNode; tone?: 'amber' | 'rose' | 'blue'; icon?: ComponentType<{ className?: string }> }) {
    const tones = {
        amber: 'border-amber-200 dark:border-amber-800/60 bg-amber-50 dark:bg-amber-950/40 text-amber-900 dark:text-amber-200',
        rose: 'border-rose-200 dark:border-rose-800/60 bg-rose-50 dark:bg-rose-950/40 text-rose-900 dark:text-rose-200',
        blue: 'border-blue-200 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-900 dark:text-blue-200',
    };
    return (
        <div role="alert" className={`flex items-start gap-2.5 rounded-xl border px-3.5 py-3 text-sm ${tones[tone]}`}>
            <Icon className="mt-0.5 h-4 w-4 shrink-0" />
            <div className="min-w-0 flex-1">{children}</div>
        </div>
    );
}

/** A small summary card, optionally a link/button. */
export function SummaryCard({ label, value, tone = 'slate', onClick, active }: { label: string; value: ReactNode; tone?: 'blue' | 'emerald' | 'amber' | 'rose' | 'slate'; onClick?: () => void; active?: boolean }) {
    const colours = {
        blue: 'text-blue-700 dark:text-blue-300',
        emerald: 'text-emerald-700 dark:text-emerald-300',
        amber: 'text-amber-700 dark:text-amber-300',
        rose: 'text-rose-700 dark:text-rose-300',
        slate: 'text-slate-900 dark:text-slate-100',
    };
    const cls = `rounded-2xl border bg-background p-4 text-start shadow-sm shadow-slate-200/30 ${active ? 'ring-2 ring-primary' : ''} ${onClick ? 'transition-colors hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary' : ''}`;
    const body = (<>
        <p className="text-xs font-medium text-muted-foreground">{label}</p>
        <p className={`mt-1 text-2xl font-semibold tabular-nums ${colours[tone]}`}>{value}</p>
    </>);
    return onClick ? <button type="button" onClick={onClick} className={cls}>{body}</button> : <div className={cls}>{body}</div>;
}

/** A titled card section for detail pages. */
export function Section({ title, children, actions }: { title: string; children: ReactNode; actions?: ReactNode }) {
    return (
        <section className="rounded-2xl border bg-background p-4 shadow-sm shadow-slate-200/30 sm:p-5">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-sm font-semibold text-slate-800 dark:text-slate-200">{title}</h2>
                {actions}
            </div>
            {children}
        </section>
    );
}

/** A label/value pair for detail pages. */
export function Info({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="min-w-0">
            <dt className="text-xs font-medium text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 break-words text-sm">{children === null || children === undefined || children === '' ? <span className="text-slate-400">-</span> : children}</dd>
        </div>
    );
}
