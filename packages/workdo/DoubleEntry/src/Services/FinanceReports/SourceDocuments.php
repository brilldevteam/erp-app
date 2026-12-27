<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Workdo\DoubleEntry\Services\JournalSource;

/**
 * Finds the document behind a journal and the page that opens it.
 *
 * Only the document types listed here get a link, only when the document exists in the signed-in
 * company, and only when the user has the permission its own page asks for. Nothing is guessed:
 * a journal without a certain match says that its source document is not available.
 */
class SourceDocuments
{
    /** Journal reference type => document type. The journal's reference_id is that document's id. */
    private const REFERENCES = [
        'sales_invoice' => 'sales_invoice', 'sales_invoice_cogs' => 'sales_invoice', 'service_invoice' => 'sales_invoice',
        'purchase_invoice' => 'purchase_invoice',
        'credit_note' => 'credit_note', 'credit_note_cogs' => 'credit_note', 'credit_note_refund' => 'credit_note',
        'debit_note' => 'debit_note',
        'customer_payment' => 'customer_payment', 'customer_deposit_application' => 'customer_payment',
        'vendor_payment' => 'vendor_payment',
        'bank_transfer' => 'bank_transfer',
        'expense' => 'expense', 'revenue' => 'revenue',
        'petty_cash' => 'petty_cash', 'petty_cash_expense' => 'petty_cash_expense',
        'pos' => 'pos', 'pos_sale' => 'pos', 'pos_sale_cogs' => 'pos',
        'pos_return' => 'pos_return', 'pos_return_cogs' => 'pos_return',
        'project_payment' => 'project_payment',
        'retainer_to_invoice' => 'retainer',
        'payroll' => 'payroll',
    ];

    /** Document type => table, number column, permission, route, and how the route finds it (id or a search field). */
    private const DOCUMENTS = [
        'sales_invoice' => ['sales_invoices', 'invoice_number', 'view-sales-invoices', 'sales-invoices.show', 'id'],
        'purchase_invoice' => ['purchase_invoices', 'invoice_number', 'view-purchase-invoices', 'purchase-invoices.show', 'id'],
        'credit_note' => ['credit_notes', 'credit_note_number', 'view-credit-notes', 'account.credit-notes.show', 'id'],
        'debit_note' => ['debit_notes', 'debit_note_number', 'view-debit-notes', 'account.debit-notes.show', 'id'],
        'customer_payment' => ['customer_payments', 'payment_number', 'manage-customer-payments', 'account.customer-payments.index', 'search'],
        'vendor_payment' => ['vendor_payments', 'payment_number', 'manage-vendor-payments', 'account.vendor-payments.index', 'search'],
        'bank_transfer' => ['bank_transfers', 'transfer_number', 'manage-bank-transfers', 'account.bank-transfers.index', 'search'],
        'expense' => ['expenses', 'expense_number', 'manage-expenses', 'account.expenses.index', 'search'],
        'revenue' => ['revenues', 'revenue_number', 'manage-revenues', 'account.revenues.index', 'search'],
        'petty_cash' => ['petty_cashes', 'pettycash_number', 'manage-petty-cashes', 'petty-cash-management.petty-cashes.index', 'pettycash_number'],
        'petty_cash_request' => ['petty_cash_requests', 'request_number', 'manage-petty-cash-requests', 'petty-cash-management.petty-cash-requests.index', 'request_number'],
        'pos_return' => ['pos_returns', 'return_number', 'view-pos-returns', 'pos.returns.show', 'id'],
        'project_payment' => ['project_payments', 'payment_number', 'view-project-payments', 'project-payments.show', 'id'],
        'retainer' => ['sales_retainers', 'retainer_number', 'view-retainer', 'retainers.show', 'id'],
        'purchase_order' => ['purchase_orders', 'purchase_order_number', 'view-purchase-orders', 'purchase-orders.show', 'id'],
        'journal' => ['journal_entries', 'journal_number', 'view-journal-entries', 'account.journal-entries.show', 'id'],
    ];

    /** Zoho reference => document type, matched by the document number written in the reference. */
    private const IMPORTED = [
        'Zoho Invoice' => 'sales_invoice',
        'Zoho Customer Payment' => 'sales_invoice',
        'Zoho Bill' => 'purchase_invoice',
        'Zoho Credit Note' => 'credit_note',
    ];

    /** @var array<string,bool> */
    private array $allowed = [];

    /** Link to a document the caller already knows belongs to this company; null when the user may not open it. */
    public function url(string $type, int $id, ?string $number = null): ?string
    {
        if (!isset(self::DOCUMENTS[$type])) {
            return null;
        }
        [, , $permission, $route, $by] = self::DOCUMENTS[$type];
        $this->allowed[$type] ??= Route::has($route) && Auth::user()->can($permission);
        if (!$this->allowed[$type]) {
            return null;
        }
        if ($by === 'id') {
            return route($route, $id);
        }

        return $number === null || $number === '' ? null : route($route, [$by => $number]);
    }

    /**
     * @param iterable<object> $journals rows with id, entry_type, reference_type, reference_id, journal_number
     * @return array<int,array{label:string,url:?string}> journal id => its source document
     */
    public function forJournals(iterable $journals): array
    {
        $result = [];
        $byId = [];
        $byNumber = [];

        foreach ($journals as $journal) {
            $reference = trim((string) $journal->reference_type);
            $source = JournalSource::source($journal->entry_type, $reference);
            $type = JournalSource::type($journal->entry_type, $reference);

            if ($type === 'manual') {
                $result[$journal->id] = ['label' => __('Journal').' '.$journal->journal_number, 'url' => $this->url('journal', (int) $journal->id)];
                continue;
            }

            $result[$journal->id] = ['label' => $type === 'imported' ? $reference : $source, 'url' => null];
            if ($type === 'imported') {
                $number = trim(substr($reference, strlen($source)));
                if (isset(self::IMPORTED[$source]) && $number !== '') {
                    $byNumber[self::IMPORTED[$source]][$journal->id] = $number;
                }
                continue;
            }

            $document = self::REFERENCES[preg_replace('/_reversal$/', '', $reference)] ?? null;
            if ($document && $journal->reference_id) {
                $byId[$document][$journal->id] = (int) $journal->reference_id;
            }
        }

        foreach ($byId as $type => $ids) {
            $found = $this->find($type, array_values($ids));
            foreach ($ids as $journalId => $id) {
                if (isset($found[$id])) {
                    $result[$journalId] = $found[$id];
                }
            }
        }
        foreach ($byNumber as $type => $numbers) {
            $found = $this->findByNumber($type, array_values($numbers));
            foreach ($numbers as $journalId => $number) {
                if (isset($found[$number])) {
                    $result[$journalId] = $found[$number];
                }
            }
        }

        return $result;
    }

    /** @return array<int,array{label:string,url:?string}> document id => label and link */
    private function find(string $type, array $ids): array
    {
        $ids = array_values(array_unique($ids));

        // Petty cash spending has no page of its own: open the request (or the fund) it belongs to.
        if ($type === 'petty_cash_expense') {
            if (!Schema::hasTable('petty_cash_expenses')) {
                return [];
            }
            $rows = DB::table('petty_cash_expenses as e')
                ->leftJoin('petty_cash_requests as r', 'r.id', '=', 'e.request_id')
                ->leftJoin('petty_cashes as c', 'c.id', '=', 'e.pettycash_id')
                ->where('e.created_by', creatorId())->whereIn('e.id', $ids)
                ->get(['e.id', 'e.request_id', 'r.request_number', 'e.pettycash_id', 'c.pettycash_number']);
            $found = [];
            foreach ($rows as $row) {
                $number = $row->request_number ?: $row->pettycash_number;
                $found[(int) $row->id] = [
                    'label' => trim(__('Petty Cash').' '.$number),
                    'url' => $row->request_number
                        ? $this->url('petty_cash_request', (int) $row->request_id, $row->request_number)
                        : $this->url('petty_cash', (int) $row->pettycash_id, $row->pettycash_number),
                ];
            }

            return $found;
        }

        // A payroll journal points at one employee's payslip; its page is the payroll run.
        if ($type === 'payroll') {
            if (!Schema::hasTable('payroll_entries')) {
                return [];
            }
            $canOpen = Route::has('hrm.payrolls.show') && Auth::user()->can('view-payrolls');

            return DB::table('payroll_entries as e')->join('payrolls as p', 'p.id', '=', 'e.payroll_id')
                ->where('e.created_by', creatorId())->whereIn('e.id', $ids)
                ->get(['e.id', 'p.id as payroll_id', 'p.title'])
                ->mapWithKeys(fn ($row) => [(int) $row->id => [
                    'label' => trim(__('Payroll').' '.$row->title),
                    'url' => $canOpen ? route('hrm.payrolls.show', $row->payroll_id) : null,
                ]])->all();
        }

        // A sale page opens only for its customer or the user who made the sale.
        if ($type === 'pos') {
            if (!Schema::hasTable('pos')) {
                return [];
            }
            $canOpen = Route::has('pos.show') && Auth::user()->can('view-pos-orders');

            return DB::table('pos')->where('created_by', creatorId())->whereIn('id', $ids)
                ->get(['id', 'sale_number', 'creator_id', 'customer_id'])
                ->mapWithKeys(fn ($row) => [(int) $row->id => [
                    'label' => trim(__('POS Sale').' '.$row->sale_number),
                    'url' => $canOpen && in_array(Auth::id(), [(int) $row->creator_id, (int) $row->customer_id], true) ? route('pos.show', $row->id) : null,
                ]])->all();
        }

        [$table, $numberColumn] = self::DOCUMENTS[$type];
        if (!Schema::hasTable($table)) {
            return [];
        }

        return DB::table($table)->where('created_by', creatorId())->whereIn('id', $ids)
            ->get(['id', $numberColumn.' as number'])
            ->mapWithKeys(fn ($row) => [(int) $row->id => [
                'label' => trim($this->label($type).' '.$row->number),
                'url' => $this->url($type, (int) $row->id, $row->number),
            ]])->all();
    }

    /** Exact number match only, and only when one document of the company has that number. */
    private function findByNumber(string $type, array $numbers): array
    {
        [$table, $numberColumn] = self::DOCUMENTS[$type];
        $rows = DB::table($table)->where('created_by', creatorId())->whereIn($numberColumn, array_values(array_unique($numbers)))
            ->get(['id', $numberColumn.' as number'])->groupBy('number');

        $found = [];
        foreach ($numbers as $number) {
            $matches = $rows[$number] ?? null;
            if ($matches && $matches->count() === 1) {
                $found[$number] = ['label' => $this->label($type).' '.$number, 'url' => $this->url($type, (int) $matches->first()->id, $number)];
            }
        }

        return $found;
    }

    private function label(string $type): string
    {
        return match ($type) {
            'sales_invoice' => __('Sales Invoice'),
            'purchase_invoice' => __('Bill'),
            'credit_note' => __('Credit Note'),
            'debit_note' => __('Debit Note'),
            'customer_payment' => __('Customer Payment'),
            'vendor_payment' => __('Vendor Payment'),
            'bank_transfer' => __('Bank Transfer'),
            'expense' => __('Expense'),
            'revenue' => __('Revenue'),
            'petty_cash' => __('Petty Cash'),
            'pos_return' => __('POS Return'),
            'project_payment' => __('Project Payment'),
            'retainer' => __('Retainer'),
            default => __('Document'),
        };
    }
}
