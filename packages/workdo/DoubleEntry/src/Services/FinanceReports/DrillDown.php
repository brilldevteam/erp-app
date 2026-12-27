<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Services\ReportService as AccountReportService;
use Workdo\DoubleEntry\Services\JournalSource;

/**
 * What is behind a figure in a finance report.
 *
 * Reports put a small instruction next to a figure (see ledger() and documents()); the page sends it
 * back and gets the ledger lines or documents that add up to exactly that figure. Read only, and
 * always limited to the signed-in company.
 */
class DrillDown
{
    public const PER_PAGE = 100;

    public const DOCUMENT_KINDS = [
        'vendor_bills', 'vendor_debit_notes', 'vendor_unallocated', 'bill_aging', 'purchase_bills',
        'customer_invoices', 'customer_credit_notes', 'customer_unallocated', 'customer_payments', 'sales_invoices',
        'product_sales', 'petty_cash_requests', 'petty_cash_reimbursements', 'po_commitments',
    ];

    private const OPEN_STATUSES = ['posted', 'partial', 'overdue'];
    private const ISSUED_STATUSES = ['posted', 'partial', 'overdue', 'paid'];
    private const OPEN_NOTE_STATUSES = ['approved', 'partial'];

    public function __construct(private LedgerHelper $ledger, private PartyNames $parties, private SourceDocuments $sources)
    {
    }

    /**
     * Instruction for a figure that comes from ledger accounts.
     * From null = a balance (master opening + everything up to the date). Sign -1 turns credits positive.
     * Side: net, debit or credit.
     */
    public static function ledger(array $accountIds, ?string $from, string $to, int $sign = 1, string $side = 'net', ?string $costCentre = null, ?string $project = null): ?array
    {
        if (!$accountIds) {
            return null;
        }

        return ['kind' => 'ledger', 'accounts' => implode(',', $accountIds), 'from' => $from, 'to' => $to, 'sign' => $sign, 'side' => $side]
            + ($costCentre === null ? [] : ['cost_centre' => $costCentre])
            + ($project === null || $project === '' ? [] : ['project' => $project]);
    }

    /** Instruction for a figure that comes from documents (bills, invoices, payments). */
    public static function documents(string $kind, array $filters = []): array
    {
        return ['kind' => $kind] + $filters;
    }

    /** Ledger lines behind a figure, newest first. The total always covers every line, not only the page. */
    public function ledgerLines(array $accountIds, ?string $from, string $to, int $sign, string $side, int $page = 1, ?string $costCentre = null, ?string $project = null): array
    {
        $accounts = array_intersect_key($this->ledger->accounts(), array_flip($accountIds));
        $amount = match ($side) {
            'debit' => 'i.debit_amount',
            'credit' => 'i.credit_amount',
            default => $sign === -1 ? '(i.credit_amount - i.debit_amount)' : '(i.debit_amount - i.credit_amount)',
        };

        $query = DB::table('journal_entry_items as i')
            ->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', creatorId())
            ->where('j.status', 'posted')
            ->whereIn('i.account_id', array_keys($accounts) ?: [0])
            ->when($from, fn ($q) => $q->where('j.journal_date', '>=', $from))
            ->where('j.journal_date', '<=', $to)
            ->when($side !== 'net', fn ($q) => $q->where(DB::raw($amount), '!=', 0));
        if ($filter = \Workdo\Account\Services\CostCentres::filter($costCentre)) {
            $filter->apply($query, 'i');
        }
        // C1b: optional project, checked as this company's project ('none' = lines without one).
        $project = ProjectReports::projectFilter($project);
        if ($project === 'none') {
            $query->whereNull('i.project_id');
        } elseif ($project !== '' && $project !== null) {
            $query->where('i.project_id', (int) $project);
        }

        $totals = (clone $query)->selectRaw("COUNT(*) as lines_count, COALESCE(SUM($amount), 0) as total")->first();
        $opening = $from === null && !$filter && ($project === '' || $project === null) ? $sign * array_sum(array_column($accounts, 'opening')) : 0.0;

        $lines = $query->orderByDesc('j.journal_date')->orderByDesc('i.id')
            ->forPage($page, self::PER_PAGE)
            ->selectRaw("i.account_id, i.description as line_description, $amount as amount, j.id, j.journal_number, j.journal_date,
                j.description, j.entry_type, j.reference_type, j.reference_id")
            ->get();
        $sources = $this->sources->forJournals($lines->unique('id'));

        return [
            'kind' => 'ledger',
            'total' => round($opening + (float) $totals->total, 2),
            'opening' => round($opening, 2),
            'count' => (int) $totals->lines_count,
            'page' => $page,
            'last_page' => max((int) ceil($totals->lines_count / self::PER_PAGE), 1),
            'rows' => $lines->map(fn ($line) => [
                'journal_id' => (int) $line->id,
                'number' => $line->journal_number,
                'date' => substr((string) $line->journal_date, 0, 10),
                'account' => $accounts[$line->account_id]['label'] ?? '',
                'description' => $line->line_description ?: $line->description,
                'type' => JournalSource::typeLabel(JournalSource::type($line->entry_type, $line->reference_type)),
                'source' => $sources[$line->id] ?? null,
                'amount' => round((float) $line->amount, 2),
            ])->all(),
        ];
    }

    /** One journal with all its lines and its source document; null when it is not this company's. */
    public function journal(int $id): ?array
    {
        $journal = DB::table('journal_entries')->where('created_by', creatorId())->where('id', $id)->first();
        if (!$journal) {
            return null;
        }
        $items = DB::table('journal_entry_items as i')
            ->leftJoin('chart_of_accounts as a', 'a.id', '=', 'i.account_id')
            ->where('i.journal_entry_id', $journal->id)
            ->orderBy('i.id')
            ->get(['a.id as account_id', 'a.account_code', 'a.account_name', 'i.description', 'i.debit_amount', 'i.credit_amount']);
        $mask = app(BankNameMask::class);
        $cash = array_map(fn ($account) => $account['is_cash'], $this->ledger->accounts());

        return [
            'id' => (int) $journal->id,
            'number' => $journal->journal_number ?: 'JE-'.$journal->id,
            'date' => substr((string) $journal->journal_date, 0, 10),
            'description' => $journal->description,
            'reference' => $journal->reference_type,
            'status' => $journal->status,
            'type' => JournalSource::typeLabel(JournalSource::type($journal->entry_type, $journal->reference_type)),
            'created_by' => $this->parties->users([$journal->creator_id])[(int) $journal->creator_id] ?? '',
            'source' => $this->sources->forJournals([$journal])[$journal->id] ?? null,
            'total_debit' => round((float) $items->sum('debit_amount'), 2),
            'total_credit' => round((float) $items->sum('credit_amount'), 2),
            'items' => $items->map(fn ($item) => [
                'account' => trim($item->account_code.' - '.($item->account_id ? $mask->glName((int) $item->account_id, $item->account_name, $cash[(int) $item->account_id] ?? false) : ''), ' -'),
                'description' => $item->description,
                'debit' => round((float) $item->debit_amount, 2),
                'credit' => round((float) $item->credit_amount, 2),
            ])->all(),
        ];
    }

    /** Documents behind a figure. Each kind uses the same rules as the report that shows the figure. */
    public function documentList(string $kind, array $filters, int $page = 1): array
    {
        $rows = match ($kind) {
            'vendor_bills' => $this->bills($filters, 'balance_amount', self::OPEN_STATUSES),
            'purchase_bills' => $this->bills($filters, 'COALESCE(base_amount, total_amount)', self::ISSUED_STATUSES),
            'vendor_debit_notes' => $this->notes('debit_notes', 'debit_note', 'vendor', $filters),
            'vendor_unallocated' => $this->unallocated('vendor', $filters),
            'bill_aging' => $this->agingBills($filters),
            'customer_invoices' => $this->invoices($filters, 'balance_amount', self::OPEN_STATUSES),
            'sales_invoices' => $this->invoices($filters, 'COALESCE(base_amount, total_amount)', self::ISSUED_STATUSES),
            'customer_credit_notes' => $this->notes('credit_notes', 'credit_note', 'customer', $filters),
            'customer_unallocated' => $this->unallocated('customer', $filters),
            'customer_payments' => $this->customerPayments($filters),
            'product_sales' => $this->productSales($filters),
            'petty_cash_requests' => $this->pettyCashRequests($filters),
            'petty_cash_reimbursements' => $this->pettyCashReimbursements($filters),
            'po_commitments' => $this->poCommitments($filters),
        };

        return [
            'kind' => 'documents',
            'total' => round((float) $rows->sum('amount'), 2),
            'opening' => 0,
            'count' => $rows->count(),
            'page' => $page,
            'last_page' => max((int) ceil($rows->count() / self::PER_PAGE), 1),
            'rows' => $rows->forPage($page, self::PER_PAGE)->values()->all(),
        ];
    }

    private function bills(array $filters, string $amount, array $statuses): Collection
    {
        $bills = DB::table('purchase_invoices')
            ->where('created_by', creatorId())
            ->whereIn('status', $statuses)
            ->when($filters['party'] ?? null, fn ($q, $party) => $q->where('vendor_id', $party))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('invoice_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('invoice_date', '<=', $to))
            ->orderByDesc('invoice_date')->orderByDesc('id')
            ->selectRaw("id, invoice_number as number, invoice_date as date, vendor_id as party_id, status, $amount as amount")
            ->get();

        return $this->present($bills, 'purchase_invoice', $this->parties->vendors($bills->pluck('party_id')->all()));
    }

    private function invoices(array $filters, string $amount, array $statuses): Collection
    {
        $invoices = DB::table('sales_invoices')
            ->where('created_by', creatorId())
            ->whereIn('status', $statuses)
            ->when($filters['party'] ?? null, fn ($q, $party) => $q->where('customer_id', $party))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('invoice_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('invoice_date', '<=', $to))
            ->orderByDesc('invoice_date')->orderByDesc('id')
            ->selectRaw("id, invoice_number as number, invoice_date as date, customer_id as party_id, status, $amount as amount")
            ->get();

        return $this->present($invoices, 'sales_invoice', $this->parties->customers($invoices->pluck('party_id')->all()));
    }

    private function notes(string $table, string $type, string $partyType, array $filters): Collection
    {
        $notes = DB::table($table)
            ->where('created_by', creatorId())
            ->whereIn('status', self::OPEN_NOTE_STATUSES)
            ->when($filters['party'] ?? null, fn ($q, $party) => $q->where($partyType.'_id', $party))
            ->orderByDesc($type.'_date')->orderByDesc('id')
            ->selectRaw("id, {$type}_number as number, {$type}_date as date, {$partyType}_id as party_id, status, balance_amount as amount")
            ->get();

        return $this->present($notes, $type, $this->names($partyType, $notes));
    }

    /** Payments with money not yet matched to a bill or invoice. */
    private function unallocated(string $partyType, array $filters): Collection
    {
        $payments = DB::table($partyType.'_payments as p')
            ->leftJoin(DB::raw("(SELECT payment_id, SUM(allocated_amount) as allocated FROM {$partyType}_payment_allocations GROUP BY payment_id) a"), 'a.payment_id', '=', 'p.id')
            ->where('p.created_by', creatorId())
            ->where('p.status', 'cleared')
            ->when($filters['party'] ?? null, fn ($q, $party) => $q->where("p.{$partyType}_id", $party))
            ->whereRaw('ABS(p.payment_amount - COALESCE(a.allocated, 0)) >= 0.005')
            ->orderByDesc('p.payment_date')->orderByDesc('p.id')
            ->selectRaw("p.id, p.payment_number as number, p.payment_date as date, p.{$partyType}_id as party_id, p.status, p.payment_amount - COALESCE(a.allocated, 0) as amount")
            ->get()
            // The report counts a party only when its payments exceed what was matched, so the list does the same.
            ->groupBy('party_id')->filter(fn ($rows) => $rows->sum('amount') > 0)->flatten(1)
            ->sortBy([['date', 'desc'], ['id', 'desc']])->values();

        return $this->present($payments, $partyType.'_payment', $this->names($partyType, $payments));
    }

    private function agingBills(array $filters): Collection
    {
        $bills = app(AccountReportService::class)->openBills((string) $filters['to'])
            ->when($filters['party'] ?? null, fn ($rows, $party) => $rows->where('vendor_id', $party))
            ->when($filters['bucket'] ?? null, fn ($rows, $bucket) => $rows->where('bucket', $bucket))
            ->sortBy('due_date')
            ->map(fn ($bill) => (object) [
                'id' => $bill->id, 'number' => $bill->bill_number, 'date' => $bill->due_date, 'party_id' => $bill->vendor_id,
                'party' => $bill->vendor_name, 'status' => $bill->status, 'amount' => $bill->balance,
            ])->values();

        return $this->present($bills, 'purchase_invoice', []);
    }

    private function customerPayments(array $filters): Collection
    {
        $payments = DB::table('customer_payments')
            ->where('created_by', creatorId())
            ->where('status', 'cleared')
            ->whereBetween('payment_date', [$filters['from'], $filters['to']])
            ->when($filters['party'] ?? null, fn ($q, $party) => $q->where('customer_id', $party))
            ->orderByDesc('payment_date')->orderByDesc('id')
            ->selectRaw('id, payment_number as number, payment_date as date, customer_id as party_id, status, payment_amount as amount')
            ->get();

        return $this->present($payments, 'customer_payment', $this->parties->customers($payments->pluck('party_id')->all()));
    }

    private function productSales(array $filters): Collection
    {
        $sales = DB::table('sales_invoice_items as it')
            ->join('sales_invoices as i', 'i.id', '=', 'it.invoice_id')
            ->where('i.created_by', creatorId())
            ->whereIn('i.status', self::ISSUED_STATUSES)
            ->whereBetween('i.invoice_date', [$filters['from'], $filters['to']])
            ->when($filters['product'] ?? null, fn ($q, $product) => $q->where('it.product_id', $product))
            ->groupBy('i.id', 'i.invoice_number', 'i.invoice_date', 'i.customer_id', 'i.status')
            ->orderByDesc('i.invoice_date')->orderByDesc('i.id')
            ->selectRaw('i.id, i.invoice_number as number, i.invoice_date as date, i.customer_id as party_id, i.status,
                SUM(it.quantity * it.unit_price - COALESCE(it.discount_amount, 0)) as amount')
            ->get();

        return $this->present($sales, 'sales_invoice', $this->parties->customers($sales->pluck('party_id')->all()));
    }

    /** Measure: pending, approved, spent or open, as in the Petty Cash by Employee report. */
    private function pettyCashRequests(array $filters): Collection
    {
        $measure = $filters['measure'] ?? 'approved';
        $approved = 'COALESCE(r.approved_amount, r.requested_amount)';
        $amount = match ($measure) {
            'pending' => 'r.requested_amount',
            'spent' => 'COALESCE(e.spent, 0)',
            'open' => "$approved - COALESCE(e.spent, 0)",
            default => $approved,
        };
        $requests = DB::table('petty_cash_requests as r')
            ->leftJoin(DB::raw('(SELECT request_id, SUM(amount) as spent FROM petty_cash_expenses WHERE status = 1 AND request_id IS NOT NULL GROUP BY request_id) e'), 'e.request_id', '=', 'r.id')
            ->where('r.created_by', creatorId())
            ->where('r.status', $measure === 'pending' ? '0' : '1')
            ->whereBetween(DB::raw('COALESCE(r.request_date, DATE(r.created_at))'), [$filters['from'], $filters['to']])
            ->when($filters['party'] ?? null, fn ($q, $party) => $q->where('r.user_id', $party))
            ->orderByDesc('r.id')
            ->selectRaw("r.id, r.request_number as number, COALESCE(r.request_date, DATE(r.created_at)) as date, r.user_id as party_id,
                CASE WHEN r.status = '0' THEN 'pending' ELSE 'approved' END as status, $amount as amount")
            ->get();

        return $this->present($requests, 'petty_cash_request', $this->parties->users($requests->pluck('party_id')->all()));
    }

    private function pettyCashReimbursements(array $filters): Collection
    {
        $rows = DB::table('petty_cash_reimbursements')
            ->where('created_by', creatorId())
            ->where('status', '1')
            ->whereBetween(DB::raw('COALESCE(request_date, DATE(created_at))'), [$filters['from'], $filters['to']])
            ->when($filters['party'] ?? null, fn ($q, $party) => $q->where('user_id', $party))
            ->orderByDesc('id')
            ->selectRaw("id, reimbursement_number as number, COALESCE(request_date, DATE(created_at)) as date, user_id as party_id, 'approved' as status, COALESCE(approved_amount, amount) as amount")
            ->get();

        return $this->present($rows, 'petty_cash_reimbursement', $this->parties->users($rows->pluck('party_id')->all()));
    }

    /** Outstanding PO lines behind a Budget vs Actual commitment figure. bucket: stock, none, unknown or all. */
    private function poCommitments(array $filters): Collection
    {
        $lines = app(PoCommitments::class)->lines($filters['from'], $filters['to']);
        $bucket = $filters['bucket'] ?? 'all';
        $lines = match ($bucket) {
            'stock', 'none' => $lines->where('account', $bucket)->whereNotNull('amount'),
            'unknown' => $lines->whereNull('amount'),
            default => $lines,
        };
        $names = $this->parties->vendors($lines->pluck('vendor_id')->filter()->unique()->all());

        return $lines->values()->map(fn ($line) => [
            'number' => $line['number'].' / '.$line['item'],
            'date' => $line['date'],
            'party' => $names[$line['vendor_id']] ?? '',
            'status' => trim(__('Ordered :o, posted billed :b, outstanding :q', ['o' => $line['ordered'] + 0, 'b' => $line['posted_billed'] + 0, 'q' => $line['outstanding_qty'] + 0])
                .($line['currency'] && $line['rate'] != 1.0 ? ' · '.$line['currency'].' @ '.$line['rate'] : '')
                .($line['flags'] ? ' · '.implode(', ', $line['flags']) : '')),
            'url' => $this->sources->url('purchase_order', $line['po_id'], $line['number']),
            'amount' => $line['amount'] ?? 0.0,
        ]);
    }

    private function names(string $partyType, Collection $rows): array
    {
        $ids = $rows->pluck('party_id')->all();

        return $partyType === 'vendor' ? $this->parties->vendors($ids) : $this->parties->customers($ids);
    }

    private function present(Collection $rows, string $type, array $names): Collection
    {
        return $rows->map(fn ($row) => [
            'number' => $row->number,
            'date' => substr((string) $row->date, 0, 10),
            'party' => $row->party ?? $names[$row->party_id] ?? '',
            'status' => ucfirst((string) $row->status),
            'url' => $this->sources->url($type, (int) $row->id, $row->number),
            'amount' => round((float) $row->amount, 2),
        ]);
    }
}
