export interface Account {
    id: number;
    account_code: string;
    account_name: string;
}

export interface JournalEntryItem {
    id: number;
    account_id: number;
    account_code: string;
    account_name: string;
    description: string;
    debit_amount: number;
    credit_amount: number;
}

export interface JournalEntry {
    id: number;
    journal_number: string;
    journal_date: string;
    entry_type: string;
    reference_type: string;
    description: string;
    total_debit: number;
    total_credit: number;
    status: string;
    items: JournalEntryItem[];
}

export interface LedgerSummaryProps {
    entries: {
        data: JournalEntry[];
        links: any[];
        meta: any;
    };
    accounts: Account[];
    auth: {
        user: {
            permissions: string[];
        };
    };
}
