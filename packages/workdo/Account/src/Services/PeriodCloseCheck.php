<?php

namespace Workdo\Account\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What is not finished in the months about to be closed. It warns only: after the closing these can no longer be posted with their date. */
class PeriodCloseCheck
{
    /** @return array<int, array{label: string, count: int}> */
    public function unfinished(int $companyId, string $through): array
    {
        $found = [];
        foreach ([
            [__('Sales invoices in draft'), 'sales_invoices', 'invoice_date', ['draft']],
            [__('Bills in draft'), 'purchase_invoices', 'invoice_date', ['draft']],
            [__('Credit notes in draft'), 'credit_notes', 'credit_note_date', ['draft']],
            [__('Debit notes in draft'), 'debit_notes', 'debit_note_date', ['draft']],
            [__('Expenses not posted'), 'expenses', 'expense_date', ['draft', 'approved']],
            [__('Revenues not posted'), 'revenues', 'revenue_date', ['draft', 'approved']],
            [__('Customer payments pending'), 'customer_payments', 'payment_date', ['pending']],
            [__('Vendor payments pending'), 'vendor_payments', 'payment_date', ['pending']],
            [__('Bank transfers pending'), 'bank_transfers', 'transfer_date', ['pending']],
            [__('Journal entries in draft'), 'journal_entries', 'journal_date', ['draft']],
        ] as [$label, $table, $date, $statuses]) {
            $count = DB::table($table)->where('created_by', $companyId)->whereIn('status', $statuses)->whereDate($date, '<=', $through)->count();
            if ($count) {
                $found[] = ['label' => $label, 'count' => $count];
            }
        }

        $accounts = $this->accountsNotReconciled($companyId, $through);
        if ($accounts) {
            $found[] = ['label' => __('Bank accounts not reconciled to the end of the month'), 'count' => $accounts];
        }

        return $found;
    }

    /** Only accounts that have been reconciled before: a company that does not reconcile is not reminded each time. */
    private function accountsNotReconciled(int $companyId, string $through): int
    {
        if (!Schema::hasTable('bank_reconciliations')) {
            return 0;
        }

        return DB::table('bank_reconciliations')->where('created_by', $companyId)->where('status', 'completed')
            ->groupBy('gl_account_id')->havingRaw('MAX(statement_date) < ?', [$through])
            ->get(['gl_account_id'])->count();
    }
}
