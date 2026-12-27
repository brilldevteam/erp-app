import { formatCurrency } from '@/utils/helpers';

export type TrialBalanceSection = 'assets' | 'liabilities' | 'equity' | 'income' | 'expense' | 'other';

export interface TrialBalanceAccount {
    id: number | null;
    account_code: string;
    account_name: string;
    section: TrialBalanceSection;
    /** Signed: positive = debit, negative = credit. */
    opening_balance: number;
    net_debit: number;
    net_credit: number;
    /** Signed: positive = debit, negative = credit. */
    closing_balance: number;
}

export interface TrialBalanceTotals {
    opening_debit: number;
    opening_credit: number;
    net_debit: number;
    net_credit: number;
    closing_debit: number;
    closing_credit: number;
}

export interface TrialBalanceData {
    accounts: TrialBalanceAccount[];
    totals: TrialBalanceTotals;
    total_debit: number;
    total_credit: number;
    /** null when an account range is chosen: a partial report has no balance check. */
    is_balanced: boolean | null;
    account_range?: { from: string | null; to: string | null } | null;
    from_date: string;
    to_date: string;
    diagnostics?: {
        active_accounts: number;
        posted_journals: number;
        has_accounts: boolean;
        has_period_journals: boolean;
    };
}

/** C1b (#63): label for a trial balance limited to an account-code range. */
export function partialLabel(range: { from: string | null; to: string | null }, t: (key: string, options?: Record<string, string>) => string): string {
    return t('Partial: accounts {{from}} to {{to}}', { from: range.from ?? t('first'), to: range.to ?? t('last') });
}

const SECTION_ORDER: Array<[TrialBalanceSection, string]> = [
    ['assets', 'Assets'],
    ['liabilities', 'Liabilities'],
    ['equity', 'Equity'],
    ['income', 'Income'],
    ['expense', 'Expense'],
    ['other', 'Other'],
];

/** Accounts grouped under their report section, in balance sheet then income statement order. */
export function groupBySection(accounts: TrialBalanceAccount[]) {
    return SECTION_ORDER
        .map(([section, label]) => ({ section, label, accounts: accounts.filter((account) => account.section === section) }))
        .filter((group) => group.accounts.length > 0);
}

/** A signed balance shown the Zoho way, e.g. "10,606.40 Cr". */
export function formatBalance(value: number): string {
    if (Math.abs(value) < 0.005) return '-';
    return `${formatCurrency(Math.abs(value))} ${value > 0 ? 'Dr' : 'Cr'}`;
}

export function formatAmount(value: number): string {
    return Math.abs(value) < 0.005 ? '-' : formatCurrency(value);
}
