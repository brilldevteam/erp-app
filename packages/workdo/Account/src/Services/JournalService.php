<?php

namespace Workdo\Account\Services;

use App\Services\Audit\AuditTrail;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Models\ChartOfAccount;
use Illuminate\Support\Facades\Auth;
use Workdo\Account\Events\UpdateBudgetSpending;
use Workdo\Account\Models\BankAccount;
use Workdo\Retainer\Models\RetainerPaymentAllocation;

/**
 * JournalService - Automatic double-entry journal creation for all transactions
 * Usage: Call from transaction controllers after creating records (Invoice, Payment, etc.)
 */
class JournalService
{
    /** Company setting holding the petty cash ledger account id chosen in the Zoho migration. */
    public const PETTY_CASH_ACCOUNT_SETTING = 'pettyCashAccountId';

    private function baseAmount(object $transaction, mixed $amount): float
    {
        return round((float) $amount * (float) ($transaction->exchange_rate ?: 1), 2);
    }

    private function currencySnapshot(object $transaction, mixed $foreignAmount): array
    {
        return [
            'currency_code' => $transaction->currency_code ?: company_setting('defaultCurrency', creatorId()),
            'base_currency_code' => $transaction->base_currency_code ?: company_setting('defaultCurrency', creatorId()),
            'exchange_rate' => $transaction->exchange_rate ?: 1,
            'foreign_amount' => $foreignAmount,
            'base_amount' => $this->baseAmount($transaction, $foreignAmount),
        ];
    }

    private function exchangeDifferenceAccount(string $type): ChartOfAccount
    {
        $setting = $type === 'gain' ? 'exchangeGainAccountId' : 'exchangeLossAccountId';
        $account = ChartOfAccount::query()
            ->whereKey(company_setting($setting, creatorId()))
            ->where('created_by', creatorId())
            ->first();

        if (!$account) {
            throw new \RuntimeException(__(':account must be configured before posting a foreign-currency settlement.', [
                'account' => $type === 'gain' ? 'Exchange Gain account' : 'Exchange Loss account',
            ]));
        }

        return $account;
    }

    private function validateAccounts(array $accountCodes , $userID = null)
    {
        foreach ($accountCodes as $code) {
            $account = ChartOfAccount::where('account_code', $code)
                ->where('created_by', $userID ?? creatorId())
                ->first();
            if (!$account) {
                throw new \Exception("Account with code {$code} not found");
            }
        }
    }

    private function validateBalance($totalDebit, $totalCredit)
    {
        if (abs($totalDebit - $totalCredit) > 0.01) {
            throw new \Exception("Journal entry not balanced: Debit {$totalDebit} != Credit {$totalCredit}");
        }
    }

    /**
     * Revenue account chosen on the invoice (Revenue Category), or the default account for its type.
     */
    private function invoiceRevenueAccount($salesInvoice, string $defaultCode): ?ChartOfAccount
    {
        if ($salesInvoice->revenue_account_id) {
            $chosen = ChartOfAccount::salesRevenueOptions(creatorId())
                ->where('id', $salesInvoice->revenue_account_id)
                ->first();
            if ($chosen) {
                return $chosen;
            }
        }

        $this->validateAccounts([$defaultCode]);

        return ChartOfAccount::where('account_code', $defaultCode)->where('created_by', creatorId())->first();
    }

    private function existingPostedJournal(string $referenceType, $referenceId): ?JournalEntry
    {
        if (!$referenceId) {
            return null;
        }

        return JournalEntry::where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->where('created_by', creatorId())
            ->where('status', 'posted')
            ->first();
    }

    /**
     * Creates journal entry for sales invoice: Dr: A/R, Cr: Sales Revenue + Tax
     * Usage: SalesInvoiceController->store() after creating invoice
     */
    /**
     * Shakir #51 (C1a 8b): splits $target over the projects of the given lines ([project_id, weight] pairs) or returns
     * null when no line has a project, so the caller keeps its current single-line posting. Each group gets its share
     * of $target by weight, rounded to the cent; the last group (projects by id, unassigned last) takes the residual,
     * so the groups always add up to $target. Groups worth 0 are left out. A negative weight or a total of 0 is refused:
     * attribution is never dropped or guessed.
     */
    /** Finance phase 2 E1d: the cost history service when it is authoritative for this company, otherwise null. */
    private function costHistory(): ?\Workdo\ProductService\Services\StockCosting
    {
        return class_exists(\Workdo\ProductService\Services\StockCosting::class)
            && \Workdo\ProductService\Services\StockCosting::authoritative((int) creatorId())
            ? app(\Workdo\ProductService\Services\StockCosting::class) : null;
    }

    /**
     * E1d: the stored cost a document line left stock with. A stocked line with no history, or with units of unknown
     * cost, stops the posting: cost of sales is never guessed or posted as 0.
     */
    private function historyCost(\Workdo\ProductService\Services\StockCosting $history, string $sourceType, int $sourceId, $item, array $prefixes): float
    {
        $company = (int) creatorId();
        $cost = $history->sourceCost($company, $sourceType, $sourceId, $prefixes, 'out');
        $stocked = $history->stocked($company, (int) $item->product_id);
        if ($cost['unknown'] > 0 || ($stocked && $cost['layers'] === 0)) {
            throw new \RuntimeException(__('Cost of sales cannot be posted: :item has no known cost in the cost history.', ['item' => $item->product->name ?? '']));
        }

        return $cost['value'];
    }

    /**
     * Finance phase 2 E1d (PROVISIONAL): posts the bill price difference on units sold before the bill came in.
     * Positive: Dr cost of sales / Cr Inventory; negative: the reverse. Once per bill; reversed with the bill.
     */
    public function createPurchaseTrueUpJournal($bill, float $amount)
    {
        if (abs($amount) < 0.01) {
            return null;
        }
        if ($existing = $this->existingPostedJournal('purchase_invoice_true_up', $bill->id)) {
            return $existing;
        }
        $this->validateAccounts(['5100', '1200']);
        $cogsAccount = ChartOfAccount::where('account_code', '5100')->where('created_by', creatorId())->first();
        $inventoryAccount = ChartOfAccount::where('account_code', '1200')->where('created_by', creatorId())->first();
        $value = round(abs($amount), 2);

        $journalEntry = JournalEntry::create([
            'journal_date' => $bill->invoice_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'purchase_invoice_true_up',
            'reference_id' => $bill->id,
            'description' => 'Bill price true-up on sold units for Purchase Invoice #' . $bill->invoice_number,
            'total_debit' => $value,
            'total_credit' => $value,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);
        foreach ([[$cogsAccount, 'Cost of goods sold (bill price true-up)'], [$inventoryAccount, 'Inventory (bill price true-up)']] as $i => [$account, $text]) {
            $debit = ($i === 0) === ($amount > 0);
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $account->id,
                'description' => $text,
                'debit_amount' => $debit ? $value : 0,
                'credit_amount' => $debit ? 0 : $value,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }
        $this->updateAccountBalances($journalEntry);

        return $journalEntry;
    }

    private function projectGroups(array $lines, float $target, string $documentNumber): ?array
    {
        if (!collect($lines)->contains(fn ($line) => !empty($line[0]))) {
            return null;
        }
        $weights = [];
        foreach ($lines as [$projectId, $weight]) {
            if ((float) $weight < 0) {
                throw new \Exception(__('Document :number has a line with a negative amount, so it cannot be split by project.', ['number' => $documentNumber]));
            }
            $key = $projectId ? (int) $projectId : 0;
            $weights[$key] = ($weights[$key] ?? 0) + (float) $weight;
        }
        $weights = array_filter($weights, fn ($weight) => $weight > 0);
        $total = array_sum($weights);
        if ($total <= 0) {
            throw new \Exception(__('Document :number has no amount to split by project.', ['number' => $documentNumber]));
        }
        uksort($weights, fn ($a, $b) => ($a === 0) <=> ($b === 0) ?: $a <=> $b);

        $groups = [];
        $left = round($target, 2);
        $keys = array_keys($weights);
        foreach ($keys as $index => $key) {
            $amount = $index === count($keys) - 1 ? round($left, 2) : round($target * $weights[$key] / $total, 2);
            $left -= $amount;
            if (abs($amount) >= 0.005) {
                $groups[] = ['project_id' => $key ?: null, 'amount' => $amount];
            }
        }

        return $groups;
    }

    /**
     * Shakir #51 (C1a 8b): the revenue groups of a sales invoice whose lines carry projects, or null. A tagged invoice
     * whose header does not match its lines (for example an imported invoice) is refused rather than guessed.
     */
    private function salesRevenueGroups($salesInvoice, float $revenue): ?array
    {
        $salesInvoice->loadMissing('items');
        $items = $salesInvoice->items;
        if (!$items->contains(fn ($item) => !empty($item->project_id))) {
            return null;
        }
        $subtotal = round($items->sum(fn ($item) => round((float) $item->quantity * (float) $item->unit_price, 2)), 2);
        $discount = round($items->sum(fn ($item) => (float) $item->discount_amount), 2);
        if (abs($subtotal - (float) $salesInvoice->subtotal) > 0.01 || abs($discount - (float) $salesInvoice->discount_amount) > 0.01) {
            throw new \Exception(__('Invoice :number does not match its lines, so it cannot be split by project. Review the lines first.', ['number' => $salesInvoice->invoice_number]));
        }

        return $this->projectGroups(
            $items->map(fn ($item) => [$item->project_id, round((float) $item->quantity * (float) $item->unit_price, 2) - (float) $item->discount_amount])->all(),
            $revenue,
            (string) $salesInvoice->invoice_number
        );
    }

    /** One revenue credit per project group, all with the invoice's account, cost centre and description. */
    private function createRevenueGroupLines(JournalEntry $journalEntry, ChartOfAccount $account, $salesInvoice, array $groups, string $description): void
    {
        foreach ($groups as $group) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $account->id,
                'cost_centre_id' => CostCentres::forLine($account, $salesInvoice->cost_centre_id),
                'project_id' => Projects::forLine($account, $group['project_id']),
                'description' => $description,
                'debit_amount' => 0,
                'credit_amount' => $group['amount'],
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }
    }

    /**
     * Shakir #51 (C1a 8d): the revenue groups of a credit note whose lines carry projects, or null (single line as before).
     * A tagged note whose header does not match its lines is refused, as for invoices.
     */
    private function creditNoteRevenueGroups($creditNote, float $revenue): ?array
    {
        $creditNote->loadMissing('items');
        $items = $creditNote->items;
        if (!$items->contains(fn ($item) => !empty($item->project_id))) {
            return null;
        }
        $subtotal = round($items->sum(fn ($item) => round((float) $item->quantity * (float) $item->unit_price, 2)), 2);
        $discount = round($items->sum(fn ($item) => (float) $item->discount_amount), 2);
        if (abs($subtotal - (float) $creditNote->subtotal) > 0.01 || abs($discount - (float) $creditNote->discount_amount) > 0.01) {
            throw new \Exception(__('Credit note :number does not match its lines, so it cannot be split by project. Review the lines first.', ['number' => $creditNote->credit_note_number]));
        }

        return $this->projectGroups(
            $items->map(fn ($item) => [$item->project_id, round((float) $item->quantity * (float) $item->unit_price, 2) - (float) $item->discount_amount])->all(),
            $revenue,
            (string) $creditNote->credit_note_number
        );
    }

    public function createSalesInvoiceJournal($salesInvoice)
    {
        if ($existing = $this->existingPostedJournal('sales_invoice', $salesInvoice->id)) {
            return $existing;
        }

        // Validate required accounts exist
        $requiredAccounts = ['1100'];
        if ($salesInvoice->tax_amount > 0) {
            $requiredAccounts[] = '2210';
        }
        $this->validateAccounts($requiredAccounts);
        // Validate amounts balance
        $totalDebit = $this->baseAmount($salesInvoice, $salesInvoice->total_amount);
        $totalCredit = $this->baseAmount($salesInvoice, $salesInvoice->subtotal - $salesInvoice->discount_amount + ($salesInvoice->tax_amount ?? 0));
        $this->validateBalance($totalDebit, $totalCredit);

        $arAccount = ChartOfAccount::where('account_code', '1100')->where('created_by', creatorId())->first();
        $salesAccount = $this->invoiceRevenueAccount($salesInvoice, '4100');
        $taxAccount = ChartOfAccount::where('account_code', '2210')->where('created_by', creatorId())->first();
        $revenueGroups = $this->salesRevenueGroups($salesInvoice, $this->baseAmount($salesInvoice, $salesInvoice->subtotal - $salesInvoice->discount_amount));

        $journalEntry = JournalEntry::create(array_merge([
            'journal_date' => $salesInvoice->invoice_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'sales_invoice',
            'reference_id' => $salesInvoice->id,
            'description' => 'Sales Invoice #' . $salesInvoice->invoice_number,
            'total_debit' => $totalDebit,
            'total_credit' => $totalDebit,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ], $this->currencySnapshot($salesInvoice, $salesInvoice->total_amount)));

        // Debit: Accounts Receivable
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $arAccount->id,
            'description' => 'Sales to ' . $salesInvoice->customer->name,
            'debit_amount' => $totalDebit,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Credit: Sales Revenue (one line per project when the lines carry projects)
        if ($revenueGroups === null) {
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $salesAccount->id,
            'cost_centre_id' => CostCentres::forLine($salesAccount, $salesInvoice->cost_centre_id),
            'description' => 'Product sales',
            'debit_amount' => 0,
            'credit_amount' => $this->baseAmount($salesInvoice, $salesInvoice->subtotal - $salesInvoice->discount_amount),
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);
        } else {
            $this->createRevenueGroupLines($journalEntry, $salesAccount, $salesInvoice, $revenueGroups, 'Product sales');
        }

        // Credit: Tax Payable (if tax exists)
        if ($salesInvoice->tax_amount > 0) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $taxAccount->id,
                'description' => 'Sales tax collected',
                'debit_amount' => 0,
                'credit_amount' => $this->baseAmount($salesInvoice, $salesInvoice->tax_amount),
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }

    public function createSalesRetainerToInvoiceJournal($retainer)
    {

        $allocations = RetainerPaymentAllocation::whereHas('payment', function($q) {
                $q->where('status', 'cleared');
            })
            ->where('retainer_id', $retainer->id)
            ->get();

        $totalAmount = $allocations->sum('allocated_amount');

        if ($totalAmount <= 0) {
            return null;
        }

        $this->validateAccounts(['2350', '1100']);
        $this->validateBalance($totalAmount, $totalAmount);

        $customerDepositsAccount = ChartOfAccount::where('account_code', '2350')->where('created_by', creatorId())->first();
        $arAccount = ChartOfAccount::where('account_code', '1100')->where('created_by', creatorId())->first();

        $journalEntry = JournalEntry::create([
            'journal_date' => now(),
            'entry_type' => 'automatic',
            'reference_type' => 'retainer_to_invoice',
            'reference_id' => $retainer->id,
            'description' => 'Retainer converted to invoice',
            'total_debit' => $totalAmount,
            'total_credit' => $totalAmount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $customerDepositsAccount->id,
            'description' => 'Retainer converted to invoice',
            'debit_amount' => $totalAmount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $arAccount->id,
            'description' => 'Retainer converted to invoice',
            'debit_amount' => 0,
            'credit_amount' => $totalAmount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }
    /**
     * Creates journal entry for service invoice: Dr: A/R, Cr: Service Revenue + Tax
     * Usage: PostSalesInvoiceListener for service type invoices
     */
    public function createServiceInvoiceJournal($salesInvoice)
    {
        if ($existing = $this->existingPostedJournal('service_invoice', $salesInvoice->id)) {
            return $existing;
        }

        $requiredAccounts = ['1100'];
        if ($salesInvoice->tax_amount > 0) {
            $requiredAccounts[] = '2210';
        }
        $this->validateAccounts($requiredAccounts);

        $totalDebit = $this->baseAmount($salesInvoice, $salesInvoice->total_amount);
        $totalCredit = $this->baseAmount($salesInvoice, $salesInvoice->subtotal - $salesInvoice->discount_amount + ($salesInvoice->tax_amount ?? 0));
        $this->validateBalance($totalDebit, $totalCredit);

        $arAccount = ChartOfAccount::where('account_code', '1100')->where('created_by', creatorId())->first();
        $serviceRevenueAccount = $this->invoiceRevenueAccount($salesInvoice, '4200');
        $taxAccount = ChartOfAccount::where('account_code', '2210')->where('created_by', creatorId())->first();
        $revenueGroups = $this->salesRevenueGroups($salesInvoice, $this->baseAmount($salesInvoice, $salesInvoice->subtotal - $salesInvoice->discount_amount));

        $journalEntry = JournalEntry::create(array_merge([
            'journal_date' => $salesInvoice->invoice_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'service_invoice',
            'reference_id' => $salesInvoice->id,
            'description' => 'Service Invoice #' . $salesInvoice->invoice_number,
            'total_debit' => $totalDebit,
            'total_credit' => $totalDebit,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ], $this->currencySnapshot($salesInvoice, $salesInvoice->total_amount)));

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $arAccount->id,
            'description' => 'Service to ' . $salesInvoice->customer->name,
            'debit_amount' => $totalDebit,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        if ($revenueGroups === null) {
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $serviceRevenueAccount->id,
            'cost_centre_id' => CostCentres::forLine($serviceRevenueAccount, $salesInvoice->cost_centre_id),
            'description' => 'Service revenue',
            'debit_amount' => 0,
            'credit_amount' => $this->baseAmount($salesInvoice, $salesInvoice->subtotal - $salesInvoice->discount_amount),
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);
        } else {
            $this->createRevenueGroupLines($journalEntry, $serviceRevenueAccount, $salesInvoice, $revenueGroups, 'Service revenue');
        }

        if ($salesInvoice->tax_amount > 0) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $taxAccount->id,
                'description' => 'Sales tax collected',
                'debit_amount' => 0,
                'credit_amount' => $this->baseAmount($salesInvoice, $salesInvoice->tax_amount),
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }

    /**
     * Creates journal entry for a bill: Dr: each line's account (expense, inventory or asset) + Tax, Cr: A/P
     * Usage: PostPurchaseInvoiceListener after creating invoice
     */
    public function createPurchaseInventoryJournal($purchaseInvoice)
    {
        $requiredAccounts = ['2000'];
        if ($purchaseInvoice->tax_amount > 0) {
            $requiredAccounts[] = '1500';
        }

        $this->validateAccounts($requiredAccounts);

        $totalDebit = $this->baseAmount($purchaseInvoice, $purchaseInvoice->subtotal - $purchaseInvoice->discount_amount + ($purchaseInvoice->tax_amount ?? 0));
        $totalCredit = $this->baseAmount($purchaseInvoice, $purchaseInvoice->total_amount);
        $this->validateBalance($totalDebit, $totalCredit);

        $apAccount = ChartOfAccount::where('account_code', '2000')->where('created_by', creatorId())->first();
        $taxAccount = ChartOfAccount::where('account_code', '1500')->where('created_by', creatorId())->first();
        $lineDebits = $this->purchaseLineDebits($purchaseInvoice);
        // A negative line (credit) would grow both totals; since D1a no bill line is negative, so this is 0.
        $negative = round(-array_sum(array_map(fn ($line) => min(0, $line['amount']), $lineDebits)), 2);

        $journalEntry = JournalEntry::create(array_merge([
            'journal_date' => $purchaseInvoice->invoice_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'purchase_invoice',
            'reference_id' => $purchaseInvoice->id,
            'description' => 'Purchase Invoice #' . $purchaseInvoice->invoice_number,
            'total_debit' => round($totalCredit + $negative, 2),
            'total_credit' => round($totalCredit + $negative, 2),
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ], $this->currencySnapshot($purchaseInvoice, $purchaseInvoice->total_amount)));

        foreach ($lineDebits as $line) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $line['account']->id,
                'cost_centre_id' => CostCentres::forLine($line['account'], $line['cost_centre_id']),
                'project_id' => $line['project_id'] ?? null,
                'description' => ($line['label'] ?? 'Purchase from ' . $purchaseInvoice->vendor->name) . ' - ' . $line['account']->account_name,
                'debit_amount' => max(0, $line['amount']),
                'credit_amount' => max(0, -$line['amount']),
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }

        if ($purchaseInvoice->tax_amount > 0) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $taxAccount->id,
                'description' => 'Purchase tax paid',
                'debit_amount' => $this->baseAmount($purchaseInvoice, $purchaseInvoice->tax_amount),
                'credit_amount' => 0,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $apAccount->id,
            'description' => 'Purchase from vendor',
            'debit_amount' => 0,
            'credit_amount' => $totalCredit,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }

    /**
     * A bill's net amount (before tax) grouped by the account each line is charged to, in base currency.
     * Lines without an account fall back to Inventory only for stock products; service and free-text
     * lines must have an account. Rounding is absorbed by the largest line so the entry stays balanced.
     */
    private function purchaseLineDebits($purchaseInvoice): array
    {
        $purchaseInvoice->loadMissing('items.product');
        $allowed = ChartOfAccount::billAccountOptions(creatorId())->keyBy('id');
        $inventory = null;
        $groups = [];
        // Finance phase 2 D1a: goods received on a receipt post no journal, so every bill line debits its own
        // account here, with or without goods receipts (no GRNI clearing, no price variance).

        foreach ($purchaseInvoice->items as $item) {
            $net = (float) $item->quantity * (float) $item->unit_price - (float) $item->discount_amount;
            $account = $item->account_id ? $allowed->get($item->account_id) : null;

            if (!$account) {
                if ($item->product?->type !== 'product') {
                    throw new \Exception(__('Select the account for each service line on bill :number before posting.', ['number' => $purchaseInvoice->invoice_number]));
                }
                $this->validateAccounts(['1200']);
                $inventory ??= ChartOfAccount::where('account_code', '1200')->where('created_by', creatorId())->first();
                $account = $inventory;
            }

            $centreId = CostCentres::forLine($account, $item->cost_centre_id);
            // Shakir #51 (C1a 8c): the project joins the key; an untagged line keeps today's key, so its group is unchanged.
            $projectId = Projects::forLine($account, $item->project_id);
            if ($item->project_id && !$projectId) {
                throw new \Exception(__('A line on bill :number has a project but posts to :account, which cannot carry one. Remove the project first.', ['number' => $purchaseInvoice->invoice_number, 'account' => $account->account_code]));
            }
            $key = $account->id.':'.($centreId ?? 'none').($projectId ? ':p'.$projectId : '');
            $groups[$key] ??= ['account' => $account, 'cost_centre_id' => $centreId, 'project_id' => $projectId, 'amount' => 0.0, 'items' => []];
            $groups[$key]['amount'] += $net;
            $groups[$key]['items'][$item->id] = $net;
        }

        $target = round($this->baseAmount($purchaseInvoice, $purchaseInvoice->subtotal - $purchaseInvoice->discount_amount), 2);
        foreach ($groups as &$group) {
            $group['amount'] = round($this->baseAmount($purchaseInvoice, $group['amount']), 2);
        }
        unset($group);

        if ($groups) {
            $largest = array_key_first(array_filter($groups, fn ($group) => $group['amount'] === max(array_column($groups, 'amount'))));
            $groups[$largest]['amount'] = round($groups[$largest]['amount'] + $target - array_sum(array_column($groups, 'amount')), 2);
        }

        return array_values(array_filter($groups, fn ($group) => abs($group['amount']) >= 0.005));
    }

    /**
     * Finance phase 2 E1a: the base-currency amount each bill line contributes to the posted debit, so a stock line's
     * cost equals what the bill journal put into its account (header discount and rounding included). Each group's
     * posted amount is shared over its lines by net amount; the largest line takes the rounding.
     *
     * @return array<int, float> bill item id => amount
     */
    public function purchaseLineValues($purchaseInvoice): array
    {
        $values = [];
        foreach ($this->purchaseLineDebits($purchaseInvoice) as $group) {
            $items = $group['items'] ?? [];
            $sum = array_sum($items);
            $shares = [];
            foreach ($items as $id => $net) {
                $shares[$id] = $sum != 0 ? round($group['amount'] * $net / $sum, 2) : 0.0;
            }
            if ($shares) {
                $largest = array_search(max($items), $items, true);
                $shares[$largest] = round($shares[$largest] + $group['amount'] - array_sum($shares), 2);
            }
            $values += $shares;
        }

        return $values;
    }

    /**
     * Creates a cleared customer payment journal. Applied cash credits A/R,
     * while any unallocated balance credits Customer Deposits.
     */
    public function createCustomerPaymentJournal($customerPayment)
    {
        if ($existing = $this->existingPostedJournal('customer_payment', $customerPayment->id)) {
            return $existing;
        }

        // Get the specific bank account's GL account
        $bankGLAccount = $customerPayment->bankAccount->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $basePaymentAmount = $this->baseAmount($customerPayment, $customerPayment->payment_amount);
        $allocations = $customerPayment->allocations()->with('invoice')->get();
        $baseAllocatedAmount = (float) $allocations->sum(fn ($allocation) =>
            (float) ($allocation->carrying_base_amount ?? ((float) $allocation->allocated_amount * (float) ($allocation->invoice?->exchange_rate ?: 1)))
        );
        $baseSettlementAmount = (float) $allocations->sum(fn ($allocation) =>
            (float) ($allocation->settlement_base_amount ?? ((float) $allocation->allocated_amount * (float) ($customerPayment->exchange_rate ?: 1)))
        );
        $baseCreditNoteAmount = (float) $customerPayment->creditNoteApplications()
            ->with('creditNote')
            ->get()
            ->sum(fn ($application) => (float) $application->applied_amount * (float) ($application->creditNote?->exchange_rate ?: 1));
        $creditForeignAmount = (float) $customerPayment->creditNoteApplications()->sum('applied_amount');
        $baseCashCarryingAmount = max(0, $baseAllocatedAmount - $baseCreditNoteAmount);
        $baseCashSettlementAmount = min($basePaymentAmount, max(0, $baseSettlementAmount - ($creditForeignAmount * (float) ($customerPayment->exchange_rate ?: 1))));
        $exchangeDifference = round($baseCashSettlementAmount - $baseCashCarryingAmount, 2);
        $baseDepositAmount = max(0, $basePaymentAmount - $baseCashSettlementAmount);

        $requiredAccounts = [];
        if ($baseCashCarryingAmount > 0) {
            $requiredAccounts[] = '1100';
        }
        if ($baseDepositAmount > 0) {
            $requiredAccounts[] = '2350';
        }
        $this->validateAccounts($requiredAccounts);

        $arAccount = ChartOfAccount::where('account_code', '1100')->where('created_by', creatorId())->first();
        $depositAccount = ChartOfAccount::where('account_code', '2350')->where('created_by', creatorId())->first();

        // Validate amounts balance
        $totalDebit = $basePaymentAmount + max(0, -$exchangeDifference);
        $totalCredit = $baseCashCarryingAmount + $baseDepositAmount + max(0, $exchangeDifference);
        $this->validateBalance($totalDebit, $totalCredit);

        $journalEntry = JournalEntry::create(array_merge([
            'journal_date' => $customerPayment->payment_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'customer_payment',
            'reference_id' => $customerPayment->id,
            'description' => 'Customer Payment #' . $customerPayment->payment_number,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ], $this->currencySnapshot($customerPayment, $customerPayment->payment_amount)));

        // Debit: Specific Bank Account (from GL Account)
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Payment received from ' . $customerPayment->customer->name,
            'debit_amount' => $basePaymentAmount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        if ($baseCashCarryingAmount > 0) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $arAccount->id,
                'description' => 'Customer payment applied to invoices',
                'debit_amount' => 0,
                'credit_amount' => $baseCashCarryingAmount,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }

        if ($baseDepositAmount > 0) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $depositAccount->id,
                'description' => 'Unallocated customer deposit',
                'debit_amount' => 0,
                'credit_amount' => $baseDepositAmount,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }

        if ($exchangeDifference > 0) {
            $gainAccount = $this->exchangeDifferenceAccount('gain');
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id, 'account_id' => $gainAccount->id,
                'description' => 'Realized exchange gain', 'debit_amount' => 0,
                'credit_amount' => $exchangeDifference, 'creator_id' => Auth::id(), 'created_by' => creatorId(),
            ]);
        } elseif ($exchangeDifference < 0) {
            $lossAccount = $this->exchangeDifferenceAccount('loss');
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id, 'account_id' => $lossAccount->id,
                'description' => 'Realized exchange loss', 'debit_amount' => abs($exchangeDifference),
                'credit_amount' => 0, 'creator_id' => Auth::id(), 'created_by' => creatorId(),
            ]);
        }

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function createCustomerDepositApplicationJournal($customerPayment, $invoice, float $amount)
    {
        $this->validateAccounts(['1100', '2350']);
        $arAccount = ChartOfAccount::where('account_code', '1100')->where('created_by', creatorId())->first();
        $depositAccount = ChartOfAccount::where('account_code', '2350')->where('created_by', creatorId())->first();
        $this->validateBalance($amount, $amount);

        $journalEntry = JournalEntry::create([
            'journal_date' => now(),
            'entry_type' => 'automatic',
            'reference_type' => 'customer_deposit_application',
            'reference_id' => $customerPayment->id,
            'description' => 'Customer Deposit Application #' . $customerPayment->payment_number,
            'total_debit' => $amount,
            'total_credit' => $amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $depositAccount->id,
            'description' => 'Deposit applied to invoice ' . $invoice->invoice_number,
            'debit_amount' => $amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $arAccount->id,
            'description' => 'Deposit applied to invoice ' . $invoice->invoice_number,
            'debit_amount' => 0,
            'credit_amount' => $amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }

    /**
     * Creates journal entry for vendor payment: Dr: A/P, Cr: Bank
     * Usage: VendorPaymentController->store() after making payment
     */
    public function createVendorPaymentJournal($vendorPayment)
    {
        if ($existing = $this->existingPostedJournal('vendor_payment', $vendorPayment->id)) {
            return $existing;
        }

        // Get the specific bank account's GL account
        $bankGLAccount = $vendorPayment->bankAccount->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $basePaymentAmount = $this->baseAmount($vendorPayment, $vendorPayment->payment_amount);
        $allocations = $vendorPayment->allocations()->with('invoice')->get();
        $baseAllocatedCarryingAmount = (float) $allocations->sum(fn ($allocation) =>
            (float) ($allocation->carrying_base_amount ?? ((float) $allocation->allocated_amount * (float) ($allocation->invoice?->exchange_rate ?: 1)))
        );
        $baseAllocatedSettlementAmount = (float) $allocations->sum(fn ($allocation) =>
            (float) ($allocation->settlement_base_amount ?? ((float) $allocation->allocated_amount * (float) ($vendorPayment->exchange_rate ?: 1)))
        );
        $baseDebitNoteAmount = (float) $vendorPayment->debitNoteApplications()
            ->with('debitNote')
            ->get()
            ->sum(fn ($application) => (float) $application->applied_amount * (float) ($application->debitNote?->exchange_rate ?: 1));
        $debitNoteForeignAmount = (float) $vendorPayment->debitNoteApplications()->sum('applied_amount');
        $basePayableCarryingAmount = max(0, $baseAllocatedCarryingAmount - $baseDebitNoteAmount);
        $baseCashSettlementAmount = min($basePaymentAmount, max(0, $baseAllocatedSettlementAmount - ($debitNoteForeignAmount * (float) ($vendorPayment->exchange_rate ?: 1))));
        $exchangeDifference = round($baseCashSettlementAmount - $basePayableCarryingAmount, 2);
        $baseUnallocatedAmount = max(0, $basePaymentAmount - $baseCashSettlementAmount);
        // Validate A/P account exists
        $this->validateAccounts(['2000']);
        $apAccount = ChartOfAccount::where('account_code', '2000')->where('created_by', creatorId())->first();
        if ($baseUnallocatedAmount > 0.01) {
            throw new \RuntimeException(__('Vendor payments must be fully allocated before posting.'));
        }
        $totalDebit = $basePayableCarryingAmount + max(0, $exchangeDifference);
        $totalCredit = $baseCashSettlementAmount + max(0, -$exchangeDifference);
        $this->validateBalance($totalDebit, $totalCredit);

        $journalEntry = JournalEntry::create(array_merge([
            'journal_date' => $vendorPayment->payment_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'vendor_payment',
            'reference_id' => $vendorPayment->id,
            'description' => 'Vendor Payment #' . $vendorPayment->payment_number,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ], $this->currencySnapshot($vendorPayment, $vendorPayment->payment_amount)));
        // Debit: Accounts Payable
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $apAccount->id,
            'description' => 'Payment to ' . $vendorPayment->vendor->name,
            'debit_amount' => $basePayableCarryingAmount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Credit: Specific Bank Account (from GL Account)
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Payment from ' . $vendorPayment->bankAccount->account_name,
            'debit_amount' => 0,
            'credit_amount' => $baseCashSettlementAmount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        if ($exchangeDifference > 0) {
            $lossAccount = $this->exchangeDifferenceAccount('loss');
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id, 'account_id' => $lossAccount->id,
                'description' => 'Realized exchange loss', 'debit_amount' => $exchangeDifference,
                'credit_amount' => 0, 'creator_id' => Auth::id(), 'created_by' => creatorId(),
            ]);
        } elseif ($exchangeDifference < 0) {
            $gainAccount = $this->exchangeDifferenceAccount('gain');
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id, 'account_id' => $gainAccount->id,
                'description' => 'Realized exchange gain', 'debit_amount' => 0,
                'credit_amount' => abs($exchangeDifference), 'creator_id' => Auth::id(), 'created_by' => creatorId(),
            ]);
        }

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    /**
     * Creates journal entry for revenue: Dr: Bank, Cr: Revenue
     * Usage: RevenueController->store() after recording revenue
     */
    public function createRevenueEntryJournal($revenueEntry)
    {
        if ($existing = $this->existingPostedJournal('revenue', $revenueEntry->id)) {
            return $existing;
        }

        // Get the specific bank account's GL account
        $bankGLAccount = $revenueEntry->bankAccount->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        // Use selected chart of account
        $revenueAccount = $revenueEntry->chartOfAccount;
        if (!$revenueAccount) {
            throw new \Exception("Revenue account not found");
        }

        $baseAmount = $this->baseAmount($revenueEntry, $revenueEntry->amount);
        // Validate amounts balance
        $this->validateBalance($baseAmount, $baseAmount);

        $journalEntry = JournalEntry::create(array_merge([
            'journal_date' => $revenueEntry->revenue_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'revenue',
            'reference_id' => $revenueEntry->id,
            'description' => 'Revenue Entry - #' . $revenueEntry->revenue_number,
            'total_debit' => $baseAmount,
            'total_credit' => $baseAmount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ], $this->currencySnapshot($revenueEntry, $revenueEntry->amount)));

        // Debit: Specific Bank Account (from GL Account)
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Revenue received',
            'debit_amount' => $baseAmount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Credit: Selected Revenue Account
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $revenueAccount->id,
            'cost_centre_id' => CostCentres::forLine($revenueAccount, $revenueEntry->cost_centre_id),
            // Shakir #51 (C1a 8d): checked again here in case the account changed; refused, never dropped.
            'project_id' => Projects::forEnteredLine($revenueAccount, $revenueEntry->project_id ? (int) $revenueEntry->project_id : null),
            'description' => 'Revenue earned',
            'debit_amount' => 0,
            'credit_amount' => $baseAmount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // A failure here is passed on, so the caller saves nothing.
        UpdateBudgetSpending::dispatch($journalEntry);

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }

    /**
     * Creates journal entry for expense: Dr: Expense, Cr: Bank
     * Usage: ExpenseController->store() after recording expense
     */
    public function createExpenseEntryJournal($expenseEntry)
    {
        if ($existing = $this->existingPostedJournal('expense', $expenseEntry->id)) {
            return $existing;
        }

        // Get the specific bank account's GL account
        $bankGLAccount = $expenseEntry->bankAccount->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        // Use selected chart of account
        $expenseAccount = $expenseEntry->chartOfAccount;
        if (!$expenseAccount) {
            throw new \Exception("Expense account not found");
        }

        $baseAmount = $this->baseAmount($expenseEntry, $expenseEntry->amount);
        // Validate amounts balance
        $this->validateBalance($baseAmount, $baseAmount);

        $journalEntry = JournalEntry::create(array_merge([
            'journal_date' => $expenseEntry->expense_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'expense',
            'reference_id' => $expenseEntry->id,
            'description' => 'Expense Entry - #' . $expenseEntry->expense_number,
            'total_debit' => $baseAmount,
            'total_credit' => $baseAmount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ], $this->currencySnapshot($expenseEntry, $expenseEntry->amount)));

        // Debit: Selected Expense Account
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $expenseAccount->id,
            'cost_centre_id' => CostCentres::forLine($expenseAccount, $expenseEntry->cost_centre_id),
            // Shakir #51 (C1a 8d): checked again here in case the account changed; refused, never dropped.
            'project_id' => Projects::forEnteredLine($expenseAccount, $expenseEntry->project_id ? (int) $expenseEntry->project_id : null),
            'description' => 'Expense incurred',
            'debit_amount' => $baseAmount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Credit: Specific Bank Account (from GL Account)
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Payment made',
            'debit_amount' => 0,
            'credit_amount' => $baseAmount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // A failure here is passed on, so the caller saves nothing.
        UpdateBudgetSpending::dispatch($journalEntry);

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }

    /**
     * Creates journal entry for stock transfer: Dr: To Warehouse, Cr: From Warehouse
     * Usage: StockTransferController->store() after transferring inventory
     */
    public function createStockTransferJournal($stockTransfer)
    {
        // Calculate transfer value (quantity * product cost or use default value)
        $transferValue = $stockTransfer->quantity * ($stockTransfer->product->purchase_price ?? 1);

        // Validate required accounts exist
        $this->validateAccounts(['1200']); // Inventory account

        // Validate amounts balance
        $this->validateBalance($transferValue, $transferValue);

        $inventoryAccount = ChartOfAccount::where('account_code', '1200')->where('created_by', creatorId())->first();

        $journalEntry = JournalEntry::create([
            'journal_date' => $stockTransfer->date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'stock_transfer',
            'reference_id' => $stockTransfer->id,
            'description' => 'Stock Transfer #' . $stockTransfer->id . ' - ' . $stockTransfer->fromWarehouse->name . ' to ' . $stockTransfer->toWarehouse->name,
            'total_debit' => $transferValue,
            'total_credit' => $transferValue,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Debit: To Warehouse Inventory
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $inventoryAccount->id,
            'description' => 'Stock received at ' . $stockTransfer->toWarehouse->name,
            'debit_amount' => $transferValue,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Credit: From Warehouse Inventory
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $inventoryAccount->id,
            'description' => 'Stock transferred from ' . $stockTransfer->fromWarehouse->name,
            'debit_amount' => 0,
            'credit_amount' => $transferValue,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }


    /**
     * Deletes journal entry and items for stock transfer
     * Usage: DeleteTransferListener after transfer deletion
     */
    public function deleteStockTransferJournal($transferId)
    {
        $journalEntry = JournalEntry::where('reference_type', 'stock_transfer')
                                  ->where('reference_id', $transferId)
                                  ->first();

        if ($journalEntry) {
            app(AuditTrail::class)->record($journalEntry, 'deleted', function () use ($journalEntry) {
                try {
                    app(PeriodLock::class)->checkLinesOf([$journalEntry->id]);
                } catch (\Workdo\Account\Exceptions\PeriodClosedException) {
                    throw new \Workdo\Account\Exceptions\PeriodClosedException(__('The month of this transfer is closed, so it cannot be deleted. Make a transfer back in an open month instead; it corrects the stock in the same way.'));
                }
                // Reverse account balances before deleting
                $this->reverseAccountBalances($journalEntry);

                // Delete journal entry items first
                JournalEntryItem::where('journal_entry_id', $journalEntry->id)->delete();

                // Delete journal entry
                $journalEntry->delete();
            });
        }
    }

    public function updateAccountBalances($journalEntry)
    {
        $journalEntry->load('items.account');

        foreach($journalEntry->items as $item) {
            $account = $item->account;
            $debitAmount = $item->debit_amount;
            $creditAmount = $item->credit_amount;

            // Added in the database, so two postings at the same moment do not overwrite each other's balance.
            $account->increment('current_balance', $account->normal_balance === 'debit'
                ? $debitAmount - $creditAmount
                : $creditAmount - $debitAmount);
        }

        // Every automatic journal comes through here with all its lines. A manual journal being posted records itself.
        if ($journalEntry->wasRecentlyCreated) {
            app(AuditTrail::class)->created(fn () => $journalEntry);
        }
    }

    private function reverseAccountBalances($journalEntry)
    {
        $journalEntry->load('items.account');

        foreach($journalEntry->items as $item) {
            $account = $item->account;
            $debitAmount = $item->debit_amount;
            $creditAmount = $item->credit_amount;

            // Reverse the balance update
            if ($account->normal_balance === 'debit') {
                $account->current_balance -= ($debitAmount - $creditAmount);
            } else {
                $account->current_balance -= ($creditAmount - $debitAmount);
            }

            $account->save();
        }
    }

    /** The posted journals of a document, locked in the order of their ids. */
    public function postedInvoiceJournals(string $documentType, int $documentId): \Illuminate\Database\Eloquent\Collection
    {
        $referenceTypes = match ($documentType) {
            'sales_invoice' => ['sales_invoice', 'service_invoice', 'sales_invoice_cogs'],
            'purchase_invoice' => ['purchase_invoice', 'purchase_invoice_true_up'],
            'pos_sale' => ['pos_sale', 'pos_sale_cogs'],
            default => throw new \InvalidArgumentException('Unsupported invoice type.'),
        };

        return JournalEntry::query()
            ->where('created_by', creatorId())
            ->where('reference_id', $documentId)
            ->whereIn('reference_type', $referenceTypes)
            ->where('status', 'posted')
            ->with('items')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * Reverse every active accounting entry created by an invoice while retaining
     * both sides of the audit trail. Reposting can then create a fresh journal set.
     */
    /**
     * $keepClosed: a journal of a closed month stays posted and the reversal is posted today (POS void). Without it a
     * closed month is refused, as for invoices back to draft.
     */
    public function reverseInvoiceJournals(string $documentType, int $documentId, string $documentNumber, string $reason, bool $keepClosed = false): array
    {
        $journals = $this->postedInvoiceJournals($documentType, $documentId);

        if ($journals->isEmpty()) {
            throw new \RuntimeException(__('The posted accounting entry could not be found. Repair the invoice journal before reverting it.'));
        }

        $reversalIds = [];
        foreach ($journals as $journal) {
            $reversal = app(JournalReversal::class)->reverse($journal, [
                'reference_type' => $journal->reference_type.'_reversal',
                'reference_id' => $documentId,
                'description' => "Reversal of {$journal->journal_number} for {$documentNumber}: {$reason}",
            ], $keepClosed);
            $this->updateAccountBalances($reversal);
            // A reversal posted in an open month means the original is in a closed month; it keeps its figures.
            if ($reversal->status === 'reversed') {
                app(AuditTrail::class)->record($journal, 'reversed', fn () => $journal->update(['status' => 'reversed']));
            }
            $reversalIds[] = $reversal->id;
        }

        return ['original' => $journals->pluck('id')->all(), 'reversals' => $reversalIds];
    }

    /**
     * Creates journal entry for debit note: Dr: A/P, Cr: original purchase accounts + Tax Receivable
     * Usage: DebitNoteController->approve() after approving debit note
     */
    public function createDebitNoteJournal($debitNote)
    {
        $requiredAccounts = ['2000'];
        if ($debitNote->tax_amount > 0) {
            $requiredAccounts[] = '1500';
        }
        $this->validateAccounts($requiredAccounts);

        $totalDebit = $debitNote->total_amount;
        $totalCredit = $debitNote->subtotal  - $debitNote->discount_amount + ($debitNote->tax_amount ?? 0);
        $this->validateBalance($totalDebit, $totalCredit);
        // Amounts are posted in the company currency, as for bills: document amount x the note's exchange rate.
        // A note in the company currency (rate 1) posts the same amounts as before.
        $baseTotal = $this->baseAmount($debitNote, $debitNote->total_amount);
        $baseTax = $debitNote->tax_amount > 0 ? $this->baseAmount($debitNote, $debitNote->tax_amount) : 0.0;

        $apAccount = ChartOfAccount::where('account_code', '2000')->where('created_by', creatorId())->first();
        $debitNote->loadMissing('items.product');
        $allowed = ChartOfAccount::billAccountOptions(creatorId())->keyBy('id');
        $inventoryAccount = $allowed->firstWhere('account_code', '1200');
        $groups = [];
        foreach ($debitNote->items as $item) {
            $account = $item->account_id ? $allowed->get($item->account_id) : null;
            if (!$account) {
                // Same rule as bills: a stock product line without a usable purchase account (none saved, or the saved
                // one is inactive or not a purchase account) credits Inventory 1200. A service line, or a line whose
                // product no longer exists, is never guessed: its account must be set on the draft first.
                if ($item->product?->type !== 'product') {
                    throw new \Exception(__('Set a purchase account for line ":line" of debit note :number before approving it.', [
                        'line' => $item->item_name ?: ($item->product?->name ?? '#'.$item->id), 'number' => $debitNote->debit_note_number,
                    ]));
                }
                if (!$inventoryAccount) {
                    $this->validateAccounts(['1200']);
                    throw new \Exception(__('The Inventory account 1200 is not active, so debit note :number cannot be approved.', ['number' => $debitNote->debit_note_number]));
                }
                $account = $inventoryAccount;
            }
            $centreId = CostCentres::forLine($account, $debitNote->cost_centre_id);
            $projectId = Projects::forLine($account, $item->project_id);
            $key = $account->id.':'.($centreId ?? 'none').($projectId ? ':p'.$projectId : '');
            $groups[$key] ??= ['account' => $account, 'cost_centre_id' => $centreId, 'project_id' => $projectId, 'amount' => 0.0];
            $groups[$key]['amount'] += (float) $item->quantity * (float) $item->unit_price - (float) $item->discount_amount;
        }
        if (!$groups) {
            throw new \Exception(__('Debit note has no posting lines.'));
        }
        // The credit lines take what is left after tax, so the entry always balances; the largest absorbs rounding.
        $target = round($baseTotal - $baseTax, 2);
        foreach ($groups as &$group) {
            $group['amount'] = $this->baseAmount($debitNote, $group['amount']);
        }
        unset($group);
        $largest = array_key_first(array_filter($groups, fn ($group) => $group['amount'] === max(array_column($groups, 'amount'))));
        $groups[$largest]['amount'] = round($groups[$largest]['amount'] + $target - array_sum(array_column($groups, 'amount')), 2);
        $taxAccount = ChartOfAccount::where('account_code', '1500')->where('created_by', creatorId())->first();

        $journalEntry = JournalEntry::create(array_merge([
            'journal_date' => $debitNote->debit_note_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'debit_note',
            'reference_id' => $debitNote->id,
            'description' => 'Debit Note #' . $debitNote->debit_note_number,
            'total_debit' => $baseTotal,
            'total_credit' => $baseTotal,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ], $this->currencySnapshot($debitNote, $debitNote->total_amount)));

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $apAccount->id,
            'description' => 'Debit Note - ' . $debitNote->vendor->name,
            'debit_amount' => $baseTotal,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        foreach ($groups as $group) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $group['account']->id,
                'cost_centre_id' => $group['cost_centre_id'],
                'project_id' => $group['project_id'],
                'description' => 'Purchase credit from vendor',
                'debit_amount' => 0,
                'credit_amount' => $group['amount'],
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }

        if ($debitNote->tax_amount > 0) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $taxAccount->id,
                'description' => 'Tax credit from debit note',
                'debit_amount' => 0,
                'credit_amount' => $baseTax,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }

    /**
     * Creates journal entry for credit note: Dr: Sales Revenue + Tax, Cr: A/R
     * Usage: CreditNoteController->approve() after approving credit note
     */
    public function createCreditNoteJournal($creditNote)
    {
        // Validate required accounts exist
        $requiredAccounts = ['1100', '4100'];
        if ($creditNote->tax_amount > 0) {
            $requiredAccounts[] = '2210';
        }
        $this->validateAccounts($requiredAccounts);

        // Validate amounts balance
        $totalDebit = $creditNote->subtotal - $creditNote->discount_amount + ($creditNote->tax_amount ?? 0);
        $totalCredit = $creditNote->total_amount;
        $this->validateBalance($totalDebit, $totalCredit);

        $arAccount = ChartOfAccount::where('account_code', '1100')->where('created_by', creatorId())->first();
        $salesAccount = ChartOfAccount::where('account_code', '4100')->where('created_by', creatorId())->first();
        $taxAccount = ChartOfAccount::where('account_code', '2210')->where('created_by', creatorId())->first();
        // Posted in the company currency, as for invoices and debit notes: document amount x the note's rate. The revenue
        // line takes what is left after tax, so the entry balances. A note in the company currency posts as before.
        $baseTotal = $this->baseAmount($creditNote, $creditNote->total_amount);
        $baseTax = $creditNote->tax_amount > 0 ? $this->baseAmount($creditNote, $creditNote->tax_amount) : 0.0;
        $baseRevenue = round($baseTotal - $baseTax, 2);
        $revenueGroups = $this->creditNoteRevenueGroups($creditNote, $baseRevenue);

        $journalEntry = JournalEntry::create(array_merge([
            'journal_date' => $creditNote->credit_note_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'credit_note',
            'reference_id' => $creditNote->id,
            'description' => 'Credit Note #' . $creditNote->credit_note_number,
            'total_debit' => $baseTotal,
            'total_credit' => $baseTotal,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ], $this->currencySnapshot($creditNote, $creditNote->total_amount)));

        // Debit: Sales Revenue (reduces revenue). Untagged notes keep one line; tagged notes get one line per project.
        foreach ($revenueGroups ?? [['project_id' => null, 'amount' => $baseRevenue]] as $group) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $salesAccount->id,
                'cost_centre_id' => CostCentres::forLine($salesAccount, $creditNote->cost_centre_id),
                'project_id' => Projects::forLine($salesAccount, $group['project_id']),
                'description' => 'Credit Note adjustment',
                'debit_amount' => $group['amount'],
                'credit_amount' => 0,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }

        // Debit: Tax Payable (if tax exists)
        if ($creditNote->tax_amount > 0) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $taxAccount->id,
                'description' => 'Tax reduction from credit note',
                'debit_amount' => $baseTax,
                'credit_amount' => 0,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }

        // Credit: Accounts Receivable (reduces customer debt)
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $arAccount->id,
            'description' => 'Credit Note - ' . $creditNote->customer->name,
            'debit_amount' => 0,
            'credit_amount' => $baseTotal,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }

    /**
     * Creates journal entry for bank transfer: Dr: To Bank + Charges, Cr: From Bank
     * Usage: BankTransferController->process() after processing transfer
     */
    public function createBankTransferJournal($bankTransfer)
    {
        // Get the specific bank accounts' GL accounts
        $fromBankGLAccount = $bankTransfer->fromAccount->glAccount;
        if (!$fromBankGLAccount) {
            throw new \Exception( __("Source bank account must have a GL account assigned"));
        }

        $toBankGLAccount = $bankTransfer->toAccount->glAccount;
        if (!$toBankGLAccount) {
            throw new \Exception( __("Destination bank account must have a GL account assigned"));
        }

        $bankChargesAccount = ChartOfAccount::where('account_code', '5510')->where('created_by', creatorId())->first();

        $totalDebit = $bankTransfer->transfer_amount + $bankTransfer->transfer_charges;
        $totalCredit = $bankTransfer->transfer_amount + $bankTransfer->transfer_charges;

        $this->validateBalance($totalDebit, $totalCredit);

        $journalEntry = JournalEntry::create([
            'journal_date' => $bankTransfer->transfer_date,
            'entry_type' => 'automatic',
            'reference_type' => 'bank_transfer',
            'reference_id' => $bankTransfer->id,
            'description' => 'Bank Transfer #' . $bankTransfer->transfer_number,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Debit: Destination Bank Account
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $toBankGLAccount->id,
            'description' => 'Transfer received from ' . $bankTransfer->fromAccount->account_name,
            'debit_amount' => $bankTransfer->transfer_amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Debit: Bank Charges (if any)
        if ($bankTransfer->transfer_charges > 0 && $bankChargesAccount) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $bankChargesAccount->id,
                'description' => 'Bank transfer charges',
                'debit_amount' => $bankTransfer->transfer_charges,
                'credit_amount' => 0,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }

        // Credit: Source Bank Account
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $fromBankGLAccount->id,
            'description' => 'Transfer sent to ' . $bankTransfer->toAccount->account_name,
            'debit_amount' => 0,
            'credit_amount' => $totalDebit,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }
    public function createRetainerPaymentJournal($retainerPayment)
    {
        // Get the specific bank account's GL account
        $bankGLAccount = BankAccount::where('id', $retainerPayment->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        // Validate Customer Deposits exists (2350)
        $this->validateAccounts(['2350']);
        $unearnedRevenueAccount = ChartOfAccount::where('account_code', '2350')->where('created_by', creatorId())->first();

        // Validate amounts balance
        $this->validateBalance($retainerPayment->payment_amount, $retainerPayment->payment_amount);

        $journalEntry = JournalEntry::create([
            'journal_date' => $retainerPayment->payment_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'retainer_payment',
            'reference_id' => $retainerPayment->id,
            'description' => 'Retainer Payment from ' . $retainerPayment->customer->name,
            'total_debit' => $retainerPayment->payment_amount,
            'total_credit' => $retainerPayment->payment_amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);
        // Debit: Specific Bank Account
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Retainer advance payment received',
            'debit_amount' => $retainerPayment->payment_amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Credit: Unearned Revenue (Liability)
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $unearnedRevenueAccount->id,
            'description' => 'Retainer advance payment received',
            'debit_amount' => 0,
            'credit_amount' => $retainerPayment->payment_amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);


        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }
    public function createCommissionPaymentJournal($commissionPayment)
    {
        // Get the specific bank account's GL account
        $bankGLAccount = BankAccount::where('id', $commissionPayment->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        // Validate Commission Expense account exists (5220)
        $this->validateAccounts(['5220']);
        $commissionExpenseAccount = ChartOfAccount::where('account_code', '5220')->where('created_by', creatorId())->first();

        // Validate amounts balance
        $this->validateBalance($commissionPayment->payment_amount, $commissionPayment->payment_amount);

        $journalEntry = JournalEntry::create([
            'journal_date' => $commissionPayment->payment_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'commission_payment',
            'reference_id' => $commissionPayment->id,
            'description' => 'Commission Payment to ' . $commissionPayment->agent->name,
            'total_debit' => $commissionPayment->payment_amount,
            'total_credit' => $commissionPayment->payment_amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Debit: Commission Expense
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $commissionExpenseAccount->id,
            'description' => 'Commission paid to agent',
            'debit_amount' => $commissionPayment->payment_amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Credit: Specific Bank Account
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Commission payment from ' . $bankGLAccount->account_name,
            'debit_amount' => 0,
            'credit_amount' => $commissionPayment->payment_amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    /**
     * Creates journal entry for payroll: Dr: Salary Expense, Cr: Bank
     * Usage: PaySalaryListener after paying salary
     */
    public function createPayrollJournal($payrollEntry)
    {
        // Checked before anything is written, so a missing bank account leaves the payslip unpaid with a clear message.
        $bankAccount = BankAccount::where('id', $payrollEntry->payroll->bank_account_id)
            ->where('created_by', creatorId())
            ->first();
        if (!$bankAccount) {
            throw new \Exception(__('Choose a bank account for this payroll before paying salaries. Edit the payroll and select the bank account the salaries are paid from.'));
        }
        $bankGLAccount = $bankAccount->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception(__('The bank account :name has no chart of account linked. Link it in Banking before paying salaries.', ['name' => $bankAccount->account_name]));
        }

        // G3a (PROVISIONAL, switch payroll_gross_posting, off by default): accrual and payment journals instead of the
        // single net-pay journal below, for payslips paid from the approved start month. Off: unchanged.
        if (class_exists(\Workdo\DoubleEntry\Services\PayrollPosting::class)) {
            $gross = app(\Workdo\DoubleEntry\Services\PayrollPosting::class);
            if ($gross->applies($payrollEntry)) {
                $payment = $gross->post($payrollEntry, $bankGLAccount);
                UpdateBudgetSpending::dispatch($payment->accrual);
                $this->updateAccountBalances($payment->accrual);
                $this->updateAccountBalances($payment);

                return $payment;
            }
        }

        $this->validateAccounts(['5200']);
        $salaryExpenseAccount = ChartOfAccount::where('account_code', '5200')->where('created_by', creatorId())->first();
        $this->validateBalance($payrollEntry->net_pay, $payrollEntry->net_pay);

        $journalEntry = JournalEntry::create([
            'journal_date' => now(),
            'entry_type' => 'automatic',
            'reference_type' => 'payroll',
            'reference_id' => $payrollEntry->id,
            'description' => 'Salary Payment - ' . $payrollEntry->employee->user->name,
            'total_debit' => $payrollEntry->net_pay,
            'total_credit' => $payrollEntry->net_pay,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $salaryExpenseAccount->id,
            'description' => 'Salary paid to ' . $payrollEntry->employee->user->name,
            'debit_amount' => $payrollEntry->net_pay,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Salary payment',
            'debit_amount' => 0,
            'credit_amount' => $payrollEntry->net_pay,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // A failure here is passed on, so the caller saves nothing.
        UpdateBudgetSpending::dispatch($journalEntry);

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }

    /**
     * Creates journal entry for POS sale: Dr: Cash/Bank, Cr: Sales Revenue + Tax
     * Usage: CreatePosListener after POS sale
     */
    public function createPosJournal($posSale)
    {
        $bankGLAccount = BankAccount::where('id', $posSale->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $posSale->load(['payment', 'items']);

        $taxAmount = $posSale->items->sum('tax_amount');
        $requiredAccounts = ['1010', '4100'];
        if ($taxAmount > 0) {
            $requiredAccounts[] = '2210';
        }
        $this->validateAccounts($requiredAccounts);

        $salesAccount = ChartOfAccount::where('account_code', '4100')->where('created_by', creatorId())->first();
        $taxAccount = ChartOfAccount::where('account_code', '2210')->where('created_by', creatorId())->first();

        $subtotal = $posSale->items->sum('subtotal');
        $discount = $posSale->payment->discount ?? 0;
        $taxAmount = $taxAmount;
        $totalAmount = $subtotal - $discount + $taxAmount;

        $this->validateBalance($totalAmount, $totalAmount);

        $journalEntry = JournalEntry::create([
            'journal_date' => $posSale->pos_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'pos_sale',
            'reference_id' => $posSale->id,
            'description' => 'POS Sale ' . $posSale->sale_number,
            'total_debit' => $totalAmount,
            'total_credit' => $totalAmount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'POS cash sale',
            'debit_amount' => $totalAmount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $salesAccount->id,
            'description' => 'POS product sales',
            'debit_amount' => 0,
            'credit_amount' => $subtotal - $discount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        if ($taxAmount > 0 && $taxAccount) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $taxAccount->id,
                'description' => 'Sales tax collected',
                'debit_amount' => 0,
                'credit_amount' => $taxAmount,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    /**
     * Creates journal entry for POS return: Dr: Sales Revenue + Tax, Cr: Cash/Bank
     * Usage: ApprovePosReturnListener after POS return
     */
    public function approvePosReturnJournal($posReturn)
    {
        $bankGLAccount = BankAccount::where('id', $posReturn->originalPos->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $posReturn->load(['items']);

        $requiredAccounts = ['1010', '4100'];
        if ($posReturn->tax_amount > 0) {
            $requiredAccounts[] = '2210';
        }
        $this->validateAccounts($requiredAccounts);

        $salesAccount = ChartOfAccount::where('account_code', '4100')->where('created_by', creatorId())->first();
        $taxAccount = ChartOfAccount::where('account_code', '2210')->where('created_by', creatorId())->first();

        $subtotal = $posReturn->subtotal ?? 0;
        $discount = $posReturn->discount_amount ?? 0;
        $taxAmount = $posReturn->tax_amount ?? 0;
        $totalAmount = $subtotal - $discount + $taxAmount;

        $this->validateBalance($totalAmount, $totalAmount);

        $journalEntry = JournalEntry::create([
            'journal_date' => $posReturn->return_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'pos_return',
            'reference_id' => $posReturn->id,
            'description' => 'POS Return ' . $posReturn->return_number,
            'total_debit' => $totalAmount,
            'total_credit' => $totalAmount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Debit: Sales Revenue (reduces revenue)
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $salesAccount->id,
            'description' => 'POS product return',
            'debit_amount' => $subtotal - $discount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Debit: Tax Payable (if tax exists)
        if ($taxAmount > 0 && $taxAccount) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $taxAccount->id,
                'description' => 'Sales tax refunded',
                'debit_amount' => $taxAmount,
                'credit_amount' => 0,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }

        // Credit: Bank (refund to customer)
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'POS cash refund',
            'debit_amount' => 0,
            'credit_amount' => $totalAmount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    /**
     * Creates COGS journal entry for sales invoice: Dr: COGS, Cr: Inventory
     * Usage: PostSalesInvoiceListener after creating sales invoice
     */
    public function createSalesCOGSJournal($salesInvoice)
    {
        if ($existing = $this->existingPostedJournal('sales_invoice_cogs', $salesInvoice->id)) {
            return $existing;
        }

        $salesInvoice->load('items.product');
        $totalCost = 0;
        $costLines = [];
        // Finance phase 2 E1d (PROVISIONAL, off unless switched on): the cost each line left stock with, from the cost history.
        $history = $this->costHistory();

        foreach ($salesInvoice->items as $item) {
            if (!$item->product) {
                continue;
            }
            if ($history) {
                $cost = $this->historyCost($history, 'sales_invoice', (int) $salesInvoice->id, $item, ['item:'.$item->id.':']);
                $totalCost += $cost;
                $costLines[] = [$item->project_id, $cost];
                continue;
            }
            $costPrice = $item->product->purchase_price ?? 0;
            $totalCost += $item->quantity * $costPrice;
            $costLines[] = [$item->project_id, $item->quantity * $costPrice];
        }

        if ($totalCost <= 0.01) {
            return null;
        }

        $this->validateAccounts(['5100', '1200']);

        $cogsAccount = ChartOfAccount::where('account_code', '5100')->where('created_by', creatorId())->first();
        $inventoryAccount = ChartOfAccount::where('account_code', '1200')->where('created_by', creatorId())->first();

        $this->validateBalance($totalCost, $totalCost);
        // Shakir #51 (C1a 8b): with projects on the lines, the rounded total is split per project; otherwise unchanged.
        $costGroups = $this->projectGroups($costLines, round($totalCost, 2), (string) $salesInvoice->invoice_number);

        $journalEntry = JournalEntry::create([
            'journal_date' => $salesInvoice->invoice_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'sales_invoice_cogs',
            'reference_id' => $salesInvoice->id,
            'description' => 'COGS for Sales Invoice #' . $salesInvoice->invoice_number,
            'total_debit' => $totalCost,
            'total_credit' => $totalCost,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        if ($costGroups === null) {
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $cogsAccount->id,
            'description' => 'Cost of goods sold',
            'cost_centre_id' => CostCentres::forLine($cogsAccount, $salesInvoice->cost_centre_id),
            'debit_amount' => $totalCost,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);
        } else {
            foreach ($costGroups as $group) {
                JournalEntryItem::create([
                    'journal_entry_id' => $journalEntry->id,
                    'account_id' => $cogsAccount->id,
                    'description' => 'Cost of goods sold',
                    'cost_centre_id' => CostCentres::forLine($cogsAccount, $salesInvoice->cost_centre_id),
                    'project_id' => Projects::forLine($cogsAccount, $group['project_id']),
                    'debit_amount' => $group['amount'],
                    'credit_amount' => 0,
                    'creator_id' => Auth::id(),
                    'created_by' => creatorId()
                ]);
            }
        }

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $inventoryAccount->id,
            'description' => 'Inventory reduction',
            'debit_amount' => 0,
            'credit_amount' => $totalCost,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }

    /**
     * Creates COGS journal entry for POS sale: Dr: COGS, Cr: Inventory
     * Usage: CreatePosListener after creating POS sale
     */
    public function createPosCOGSJournal($posSale)
    {
        // A failure here is passed on, so the sale or return is not saved without its cost.
        $posSale->load('items.product');
        // Menu items with a recipe cost what their raw materials cost; other items cost their purchase price.
        $totalCost = app(\Workdo\ProductService\Services\RecipeStockService::class)->saleCost($posSale);
        // Finance phase 2 E1d (PROVISIONAL): with the cost history on, each item costs what its stock (or its recipe's
        // ingredients) left with; an item without a known cost stops the sale before it is saved.
        if ($history = $this->costHistory()) {
            $totalCost = 0;
            foreach ($posSale->items as $item) {
                if ($item->product) {
                    $totalCost += $this->historyCost($history, 'pos', (int) $posSale->id, $item, ['item:'.$item->id.':', 'ing:'.$item->id.':']);
                }
            }
            $totalCost = round($totalCost, 2);
        }

        if ($totalCost <= 0.01) {
            return null;
        }

        $this->validateAccounts(['5100', '1200']);

        $cogsAccount = ChartOfAccount::where('account_code', '5100')->where('created_by', creatorId())->first();
        $inventoryAccount = ChartOfAccount::where('account_code', '1200')->where('created_by', creatorId())->first();

        $this->validateBalance($totalCost, $totalCost);

        $journalEntry = JournalEntry::create([
            'journal_date' => $posSale->pos_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'pos_sale_cogs',
            'reference_id' => $posSale->id,
            'description' => 'COGS for POS Sale ' . $posSale->sale_number,
            'total_debit' => $totalCost,
            'total_credit' => $totalCost,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $cogsAccount->id,
            'description' => 'Cost of goods sold',
            'debit_amount' => $totalCost,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $inventoryAccount->id,
            'description' => 'Inventory reduction',
            'debit_amount' => 0,
            'credit_amount' => $totalCost,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }

    /**
     * Creates COGS reversal journal entry for POS return: Dr: Inventory, Cr: COGS
     * Usage: ApprovePosReturnListener after creating POS return
     */
    public function approvePosReturnCOGSJournal($posReturn)
    {
        // A failure here is passed on, so the sale or return is not saved without its cost.
        $posReturn->load('items.product');
        $totalCost = 0;
        $history = $this->costHistory();

        foreach ($posReturn->items as $item) {
            if (!$item->product) {
                continue;
            }
            // E1d (PROVISIONAL): a returned item comes back at the cost its sale left with; a recipe item puts no stock back.
            if ($history) {
                $company = (int) creatorId();
                if (!$history->stocked($company, (int) $item->product_id)) {
                    continue;
                }
                $sold = $item->original_pos_item_id
                    ? $history->sourceCost($company, 'pos', (int) $posReturn->original_pos_id, ['item:'.$item->original_pos_item_id.':'], 'out')
                    : ['layers' => 0, 'unknown' => 0, 'quantity' => 0, 'value' => 0];
                if ($sold['layers'] === 0 || $sold['unknown'] > 0 || $sold['quantity'] <= 0) {
                    throw new \RuntimeException(__('Cost of sales cannot be reversed: :item has no known cost in the cost history.', ['item' => $item->product->name]));
                }
                $totalCost += round($sold['value'] / $sold['quantity'] * (float) $item->return_quantity, 2);
                continue;
            }
            $costPrice = $item->product->purchase_price ?? 0;
            $totalCost += $item->return_quantity * $costPrice;
        }

        if ($totalCost <= 0.01) {
            return null;
        }

        $this->validateAccounts(['5100', '1200']);

        $cogsAccount = ChartOfAccount::where('account_code', '5100')->where('created_by', creatorId())->first();
        $inventoryAccount = ChartOfAccount::where('account_code', '1200')->where('created_by', creatorId())->first();

        $this->validateBalance($totalCost, $totalCost);

        $journalEntry = JournalEntry::create([
            'journal_date' => $posReturn->return_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'pos_return_cogs',
            'reference_id' => $posReturn->id,
            'description' => 'COGS Reversal for POS Return ' . $posReturn->return_number,
            'total_debit' => $totalCost,
            'total_credit' => $totalCost,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Debit: Inventory (goods returned)
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $inventoryAccount->id,
            'description' => 'Inventory returned',
            'debit_amount' => $totalCost,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Credit: COGS (reversal)
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $cogsAccount->id,
            'description' => 'COGS reversal',
            'debit_amount' => 0,
            'credit_amount' => $totalCost,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }

    /**
     * Creates COGS reversal journal entry for credit note: Dr: Inventory, Cr: COGS
     * Usage: CreditNoteController->approve() after approving credit note
     */
    public function createCreditNoteCOGSJournal($creditNote)
    {
        $creditNote->load('items.product');
        $totalCost = 0;
        $costLines = [];

        // E1d (PROVISIONAL): with the cost history on, only stock that came back on the linked sales return is reversed,
        // at the cost it came back with; a note without a return puts no value into Inventory.
        if ($history = $this->costHistory()) {
            if (!$creditNote->return_id) {
                return null;
            }
            $back = $history->sourceCost((int) creatorId(), 'sales_return', (int) $creditNote->return_id, ['item:'], 'in');
            if ($back['layers'] === 0) {
                throw new \RuntimeException(__('The linked return has no stock history yet. Complete the return before approving this credit note.'));
            }
            if ($back['unknown'] > 0) {
                throw new \RuntimeException(__('Cost of sales cannot be reversed: some returned units have no known cost in the cost history.'));
            }
            $totalCost = $back['value'];
            foreach ($creditNote->items as $item) {
                if ($item->product) {
                    $costLines[] = [$item->project_id, (float) $item->quantity];
                }
            }
        } else {
        foreach ($creditNote->items as $item) {
            if (!$item->product) {
                continue;
            }
            $costPrice = $item->product->purchase_price ?? 0;
            $totalCost += $item->quantity * $costPrice;
            $costLines[] = [$item->project_id, (float) $item->quantity * (float) $costPrice];
        }
        }

        if ($totalCost <= 0.01) {
            return null;
        }

        $this->validateAccounts(['5100', '1200']);

        $cogsAccount = ChartOfAccount::where('account_code', '5100')->where('created_by', creatorId())->first();
        $inventoryAccount = ChartOfAccount::where('account_code', '1200')->where('created_by', creatorId())->first();

        $this->validateBalance($totalCost, $totalCost);
        // Shakir #51 (C1a 8d): a tagged note splits the COGS credit per project on the rounded total; untagged keeps one line.
        $costGroups = $this->projectGroups($costLines, round($totalCost, 2), (string) $creditNote->credit_note_number);

        $journalEntry = JournalEntry::create([
            'journal_date' => $creditNote->credit_note_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'credit_note_cogs',
            'reference_id' => $creditNote->id,
            'description' => 'COGS Reversal for Credit Note #' . $creditNote->credit_note_number,
            'total_debit' => $totalCost,
            'total_credit' => $totalCost,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $inventoryAccount->id,
            'description' => 'Inventory returned',
            'debit_amount' => $totalCost,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        if ($costGroups === null) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $cogsAccount->id,
                'description' => 'COGS reversal',
                'debit_amount' => 0,
                'credit_amount' => $totalCost,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        } else {
            foreach ($costGroups as $group) {
                JournalEntryItem::create([
                    'journal_entry_id' => $journalEntry->id,
                    'account_id' => $cogsAccount->id,
                    'project_id' => Projects::forLine($cogsAccount, $group['project_id']),
                    'description' => 'COGS reversal',
                    'debit_amount' => 0,
                    'credit_amount' => $group['amount'],
                    'creator_id' => Auth::id(),
                    'created_by' => creatorId()
                ]);
            }
        }

        $this->updateAccountBalances($journalEntry);
        return $journalEntry;
    }

    /**
     * Creates journal entry for mobile service payment: Dr: Bank, Cr: Mobile Service Revenue
     * Usage: MobileServiceController->store() after recording mobile service payment
     */
    public function createMobileServicePaymentJournal($payment)
    {
        // Get the specific bank account's GL account
        $bankGLAccount = BankAccount::where('id', $payment->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        // Validate required accounts exist (4200 for Mobile Service Revenue)
        $this->validateAccounts(['4200']);

        // Validate amounts balance
        $this->validateBalance($payment->payment_amount, $payment->payment_amount);

        $mobileServiceRevenueAccount = ChartOfAccount::where('account_code', '4200')->where('created_by', creatorId())->first();
        $journalEntry = JournalEntry::create([
            'journal_date' => $payment->payment_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'mobile_service_payment',
            'reference_id' => $payment->id,
            'description' => 'Mobile Service Payment - ' . $payment->notes,
            'total_debit' => $payment->payment_amount,
            'total_credit' => $payment->payment_amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);
        // Debit: Specific Bank Account (from GL Account)
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Mobile service payment received',
            'debit_amount' => $payment->payment_amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Credit: Mobile Service Revenue Account
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $mobileServiceRevenueAccount->id,
            'description' => 'Mobile service revenue earned',
            'debit_amount' => 0,
            'credit_amount' => $payment->payment_amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    /**
     * Creates journal entry for fleet booking payment: Dr: Bank, Cr: Fleet Service Revenue
     * Usage: FleetBookingController->markPayment() after recording fleet booking payment
     */
    public function createMarkFleetBookingPaymentJournal($payment)
    {
        // Get the specific bank account's GL account
        $bankGLAccount = BankAccount::where('id', $payment->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        // Validate required accounts exist (4300 for Fleet Service Revenue)
        $this->validateAccounts(['4300']);

        // Validate amounts balance
        $this->validateBalance($payment->payment_amount, $payment->payment_amount);

        $fleetServiceRevenueAccount = ChartOfAccount::where('account_code', '4300')->where('created_by', creatorId())->first();
        $journalEntry = JournalEntry::create([
            'journal_date' => $payment->payment_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'fleet_booking_payment',
            'reference_id' => $payment->id,
            'description' => 'Fleet Booking Payment - ' . ($payment->notes ?? 'Fleet service payment'),
            'total_debit' => $payment->payment_amount,
            'total_credit' => $payment->payment_amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);
        // Debit: Specific Bank Account (from GL Account)
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Fleet booking payment received',
            'debit_amount' => $payment->payment_amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Credit: Fleet Service Revenue Account
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $fleetServiceRevenueAccount->id,
            'description' => 'Fleet service revenue earned',
            'debit_amount' => 0,
            'credit_amount' => $payment->payment_amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    /**
     * Creates journal entry for beauty booking payment: Dr: Bank, Cr: Beauty Service Revenue
     * Usage: BeautyBookingController->markPayment() after recording beauty booking payment
     */
    public function createBeautyBookingPaymentJournal($booking, $bankAccountId)
    {

        // Get bank account by payment gateway
        $bankAccount = BankAccount::where('id', $bankAccountId)->where('created_by', $booking->created_by)->first();

        if (!$bankAccount || !$bankAccount->glAccount) {
            throw new \Exception("Bank account with GL account not found for payment gateway: " . $booking->payment_option);
        }

        // Validate required accounts exist (4200 for Service Revenue)
        $this->validateAccounts(['4200'], $booking->created_by);
        // Validate amounts balance
        $this->validateBalance($booking->price, $booking->price);

        $beautyServiceRevenueAccount = ChartOfAccount::where('account_code', '4200')->where('created_by', $booking->created_by)->first();

        $journalEntry = JournalEntry::create([
            'journal_date' => $booking->date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'beauty_booking_payment',
            'reference_id' => $booking->id,
            'description' => 'Beauty Booking Payment via ' . $booking->payment_option,
            'total_debit' => $booking->price,
            'total_credit' => $booking->price,
            'status' => 'posted',
            'creator_id' => $booking->created_by,
            'created_by' => $booking->created_by
        ]);
        // Debit: Specific Bank Account (from GL Account)
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankAccount->glAccount->id,
            'description' => 'Beauty booking payment received',
            'debit_amount' => $booking->price,
            'credit_amount' => 0,
            'creator_id' => $booking->created_by,
            'created_by' => $booking->created_by
        ]);

        // Credit: Beauty Service Revenue Account
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $beautyServiceRevenueAccount->id,
            'description' => 'Beauty service revenue earned',
            'debit_amount' => 0,
            'credit_amount' => $booking->price,
            'creator_id' => $booking->created_by,
            'created_by' => $booking->created_by
        ]);

        $this->updateAccountBalances($journalEntry);
        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function createDairyCattlePaymentJournal($dairyCattlePayment)
    {
        $bankGLAccount = BankAccount::where('id', $dairyCattlePayment->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $this->validateAccounts(['4200']);
        $this->validateBalance($dairyCattlePayment->payment_amount, $dairyCattlePayment->payment_amount);

        $dairyCattleRevenueAccount = ChartOfAccount::where('account_code', '4200')->where('created_by', creatorId())->first();
        $journalEntry = JournalEntry::create([
            'journal_date' => $dairyCattlePayment->payment_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'dairy_cattle_payment',
            'reference_id' => $dairyCattlePayment->id,
            'description' => 'Dairy Cattle Payment - ' . ($dairyCattlePayment->notes ?? 'Dairy cattle service payment'),
            'total_debit' => $dairyCattlePayment->payment_amount,
            'total_credit' => $dairyCattlePayment->payment_amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Dairy cattle payment received',
            'debit_amount' => $dairyCattlePayment->payment_amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $dairyCattleRevenueAccount->id,
            'description' => 'Dairy cattle service revenue earned',
            'debit_amount' => 0,
            'credit_amount' => $dairyCattlePayment->payment_amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function dairyCattleExpenseTrackingJournal($expenseTracking)
    {
        $bankGLAccount = BankAccount::where('id', $expenseTracking->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $this->validateAccounts(['5305']);
        $this->validateBalance($expenseTracking->amount, $expenseTracking->amount);

        $dairyCattleExpenseAccount = ChartOfAccount::where('account_code', '5305')->where('created_by', creatorId())->first();
        $journalEntry = JournalEntry::create([
            'journal_date' => $expenseTracking->expense_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'dairy_cattle_expense_tracking',
            'reference_id' => $expenseTracking->id,
            'description' => 'Dairy Cattle Expense - ' . ($expenseTracking->description ?? 'Dairy cattle expense'),
            'total_debit' => $expenseTracking->amount,
            'total_credit' => $expenseTracking->amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $dairyCattleExpenseAccount->id,
            'description' => 'Dairy cattle expense incurred',
            'debit_amount' => $expenseTracking->amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Payment made',
            'debit_amount' => 0,
            'credit_amount' => $expenseTracking->amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function createCateringOrderPaymentJournal($payment) {

        $bankGLAccount = BankAccount::where('id', $payment->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }
        $this->validateAccounts(['4200']);
        $this->validateBalance($payment->amount, $payment->amount);

        $cateringServiceRevenueAccount = ChartOfAccount::where('account_code', '4200')->where('created_by', creatorId())->first();
        $journalEntry = JournalEntry::create([
            'journal_date' => $payment->payment_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'catering_order_payment',
            'reference_id' => $payment->id,
            'description' => 'Catering Order Payment - ' . ($payment->notes ?? 'Catering service payment'),
            'total_debit' => $payment->amount,
            'total_credit' => $payment->amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Catering order payment received',
            'debit_amount' => $payment->amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $cateringServiceRevenueAccount->id,
            'description' => 'Catering service revenue earned',
            'debit_amount' => 0,
            'credit_amount' => $payment->amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function cateringExpenseTrackingJournal($expenseTracking)
    {
        $bankGLAccount = BankAccount::where('id', $expenseTracking->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $this->validateAccounts(['5306']);
        $this->validateBalance($expenseTracking->amount, $expenseTracking->amount);

        $cateringExpenseAccount = ChartOfAccount::where('account_code', '5306')->where('created_by', creatorId())->first();
        $journalEntry = JournalEntry::create([
            'journal_date' => $expenseTracking->date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'catering_expense_tracking',
            'reference_id' => $expenseTracking->id,
            'description' => 'Catering Expense - ' . ($expenseTracking->description ?? 'Catering expense'),
            'total_debit' => $expenseTracking->amount,
            'total_credit' => $expenseTracking->amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $cateringExpenseAccount->id,
            'description' => 'Catering expense incurred',
            'debit_amount' => $expenseTracking->amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Payment made',
            'debit_amount' => 0,
            'credit_amount' => $expenseTracking->amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function createUpdateSalesAgentCommissionPaymentJournal($payment)
    {
        $bankAccount = BankAccount::where('id', $payment->bank_account_id)->first();
        if (!$bankAccount || !$bankAccount->glAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }
        $bankGLAccount = $bankAccount->glAccount;

        $this->validateAccounts(['5220']);
        $this->validateBalance($payment->payment_amount, $payment->payment_amount);

        $commissionExpenseAccount = ChartOfAccount::where('account_code', '5220')->where('created_by', creatorId())->first();
        $journalEntry = JournalEntry::create([
            'journal_date' => $payment->payment_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'sales_agent_commission_payment',
            'reference_id' => $payment->id,
            'description' => 'Commission Payment #' . $payment->payment_number . ' - ' . $payment->agent->user->name,
            'total_debit' => $payment->payment_amount,
            'total_credit' => $payment->payment_amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $commissionExpenseAccount->id,
            'description' => 'Commission expense - ' . $payment->agent->user->name,
            'debit_amount' => $payment->payment_amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Payment from ' . $bankAccount->account_name,
            'debit_amount' => 0,
            'credit_amount' => $payment->payment_amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    /**
     * Creates journal entry for commission adjustment
     * Bonus = Company Expense, Penalty = Company Income
     * Usage: ApproveSalesAgentCommissionAdjustment listener
     */
    public function createCommissionAdjustmentJournal($adjustment)
    {
        $this->validateAccounts(['5220', '2400', '4300']);
        $this->validateBalance($adjustment->adjustment_amount, $adjustment->adjustment_amount);

        $commissionExpenseAccount = ChartOfAccount::where('account_code', '5220')->where('created_by', creatorId())->first();
        $commissionPayableAccount = ChartOfAccount::where('account_code', '2400')->where('created_by', creatorId())->first();
        $otherIncomeAccount = ChartOfAccount::where('account_code', '4300')->where('created_by', creatorId())->first();

        $journalEntry = JournalEntry::create([
            'journal_date' => $adjustment->adjustment_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'commission_adjustment',
            'reference_id' => $adjustment->id,
            'description' => 'Commission Adjustment (' . ucfirst($adjustment->adjustment_type) . ') - ' . $adjustment->agent->user->name,
            'total_debit' => $adjustment->adjustment_amount,
            'total_credit' => $adjustment->adjustment_amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        if ($adjustment->adjustment_type === 'bonus') {
            // Bonus = Company Expense
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $commissionExpenseAccount->id,
                'description' => 'Commission bonus - ' . $adjustment->adjustment_reason,
                'debit_amount' => $adjustment->adjustment_amount,
                'credit_amount' => 0,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);

            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $commissionPayableAccount->id,
                'description' => 'Commission payable to agent',
                'debit_amount' => 0,
                'credit_amount' => $adjustment->adjustment_amount,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        } elseif ($adjustment->adjustment_type === 'penalty') {
            // Penalty = Company Income
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $commissionPayableAccount->id,
                'description' => 'Commission deduction from agent',
                'debit_amount' => $adjustment->adjustment_amount,
                'credit_amount' => 0,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);

            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $otherIncomeAccount->id,
                'description' => 'Commission penalty - ' . $adjustment->adjustment_reason,
                'debit_amount' => 0,
                'credit_amount' => $adjustment->adjustment_amount,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        } else {
            // Correction = Can be positive or negative
            $amount = abs($adjustment->adjustment_amount);

            if ($adjustment->adjustment_amount > 0) {
                // Positive correction = Increase expense
                JournalEntryItem::create([
                    'journal_entry_id' => $journalEntry->id,
                    'account_id' => $commissionExpenseAccount->id,
                    'description' => 'Commission correction - ' . $adjustment->adjustment_reason,
                    'debit_amount' => $amount,
                    'credit_amount' => 0,
                    'creator_id' => Auth::id(),
                    'created_by' => creatorId()
                ]);

                JournalEntryItem::create([
                    'journal_entry_id' => $journalEntry->id,
                    'account_id' => $commissionPayableAccount->id,
                    'description' => 'Commission payable adjustment',
                    'debit_amount' => 0,
                    'credit_amount' => $amount,
                    'creator_id' => Auth::id(),
                    'created_by' => creatorId()
                ]);
            } else {
                // Negative correction = Decrease expense
                JournalEntryItem::create([
                    'journal_entry_id' => $journalEntry->id,
                    'account_id' => $commissionPayableAccount->id,
                    'description' => 'Commission payable adjustment',
                    'debit_amount' => $amount,
                    'credit_amount' => 0,
                    'creator_id' => Auth::id(),
                    'created_by' => creatorId()
                ]);

                JournalEntryItem::create([
                    'journal_entry_id' => $journalEntry->id,
                    'account_id' => $commissionExpenseAccount->id,
                    'description' => 'Commission correction - ' . $adjustment->adjustment_reason,
                    'debit_amount' => 0,
                    'credit_amount' => $amount,
                    'creator_id' => Auth::id(),
                    'created_by' => creatorId()
                ]);
            }
        }

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function createHolidayzBookingPaymentJournal($booking, $bankAccountId)
    {
        $bankAccount = BankAccount::where('id', $bankAccountId)->where('created_by', $booking->created_by)->first();
        if (!$bankAccount || !$bankAccount->glAccount) {
            throw new \Exception("Bank account with GL account not found");
        }

        $requiredAccounts = ['4200'];
        if ($booking->tax_amount > 0) {
            $requiredAccounts[] = '2210';
        }
        $this->validateAccounts($requiredAccounts, $booking->created_by);
        $this->validateBalance($booking->paid_amount, $booking->total_amount);

        $hotelRevenueAccount = ChartOfAccount::where('account_code', '4200')->where('created_by', $booking->created_by)->first();
        $taxAccount = ChartOfAccount::where('account_code', '2210')->where('created_by', $booking->created_by)->first();

        $journalEntry = JournalEntry::create([
            'journal_date' => $booking->booking_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'hotel_booking_payment',
            'reference_id' => $booking->id,
            'description' => 'Hotel Booking Payment: ' . $booking->booking_number,
            'total_debit' => $booking->paid_amount,
            'total_credit' => $booking->paid_amount,
            'status' => 'posted',
            'creator_id' => $booking->created_by,
            'created_by' => $booking->created_by
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankAccount->glAccount->id,
            'description' => 'Hotel booking payment received',
            'debit_amount' => $booking->paid_amount,
            'credit_amount' => 0,
            'creator_id' => $booking->created_by,
            'created_by' => $booking->created_by
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $hotelRevenueAccount->id,
            'description' => 'Hotel booking revenue earned',
            'debit_amount' => 0,
            'credit_amount' => $booking->total_amount - $booking->tax_amount,
            'creator_id' => $booking->created_by,
            'created_by' => $booking->created_by
        ]);

        if ($booking->tax_amount > 0) {
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $taxAccount->id,
                'description' => 'Sales tax collected',
                'debit_amount' => 0,
                'credit_amount' => $booking->tax_amount,
                'creator_id' => $booking->created_by,
                'created_by' => $booking->created_by
            ]);
        }

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function createPostFleetExpenseJournal($fleetExpense)
    {
        $bankGLAccount = BankAccount::where('id', $fleetExpense->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $this->validateAccounts(['5800']);
        $this->validateBalance($fleetExpense->amount, $fleetExpense->amount);

        $fleetExpenseAccount = ChartOfAccount::where('account_code', '5800')->where('created_by', creatorId())->first();
        $journalEntry = JournalEntry::create([
            'journal_date' => $fleetExpense->expense_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'fleet_expense',
            'reference_id' => $fleetExpense->id,
            'description' => 'Fleet Expense - ' . ($fleetExpense->description ?? 'Fleet expense'),
            'total_debit' => $fleetExpense->amount,
            'total_credit' => $fleetExpense->amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $fleetExpenseAccount->id,
            'description' => 'Fleet expense incurred',
            'debit_amount' => $fleetExpense->amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Payment made',
            'debit_amount' => 0,
            'credit_amount' => $fleetExpense->amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function eventBookingPaymentStatusJournal($booking, $bankAccountId)
    {
        $bankAccount = BankAccount::where('id', $bankAccountId)->where('created_by', $booking->created_by)->first();
        if (!$bankAccount || !$bankAccount->glAccount) {
            throw new \Exception("Bank account with GL account not found");
        }

        $this->validateAccounts(['4200'], $booking->created_by);
        $this->validateBalance($booking->amount, $booking->amount);

        $eventRevenueAccount = ChartOfAccount::where('account_code', '4200')->where('created_by', $booking->created_by)->first();

        $journalEntry = JournalEntry::create([
            'journal_date' => $booking->start_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'event_booking_payment',
            'reference_id' => $booking->id,
            'description' => 'Event Booking Payment - ' . $booking->name,
            'total_debit' => $booking->amount,
            'total_credit' => $booking->amount,
            'status' => 'posted',
            'creator_id' => $booking->created_by,
            'created_by' => $booking->created_by
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankAccount->glAccount->id,
            'description' => 'Event booking payment received',
            'debit_amount' => $booking->amount,
            'credit_amount' => 0,
            'creator_id' => $booking->created_by,
            'created_by' => $booking->created_by
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $eventRevenueAccount->id,
            'description' => 'Event service revenue earned',
            'debit_amount' => 0,
            'credit_amount' => $booking->amount,
            'creator_id' => $booking->created_by,
            'created_by' => $booking->created_by
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function markCaseExpenseAsPaidJournal($caseExpense)
    {
        $bankGLAccount = BankAccount::where('id', $caseExpense->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $accountCodeMap = [
            'court_fee' => '5420',
            'filing_fee' => '5420',
            'advocate_fee' => '5420',
            'documentation' => '5310',
            'travel' => '5330',
            'expert_witness' => '5420',
            'investigation' => '5420',
            'miscellaneous' => '5800',
        ];

        $accountCode = $accountCodeMap[$caseExpense->expense_type] ?? '5800';
        $this->validateAccounts([$accountCode]);
        $this->validateBalance($caseExpense->amount, $caseExpense->amount);

        $expenseAccount = ChartOfAccount::where('account_code', $accountCode)->where('created_by', creatorId())->first();
        $journalEntry = JournalEntry::create([
            'journal_date' => $caseExpense->expense_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'case_expense',
            'reference_id' => $caseExpense->id,
            'description' => 'Case Expense - ' . ($caseExpense->legalCase->title ?? 'Legal case expense'),
            'total_debit' => $caseExpense->amount,
            'total_credit' => $caseExpense->amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $expenseAccount->id,
            'description' => 'Case expense incurred',
            'debit_amount' => $caseExpense->amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Payment made',
            'debit_amount' => 0,
            'credit_amount' => $caseExpense->amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function feeReceiveAsClearedJournal($feeReceive)
    {
        $bankGLAccount = BankAccount::where('id', $feeReceive->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $this->validateAccounts(['4200']);
        $this->validateBalance($feeReceive->amount, $feeReceive->amount);

        $revenueAccount = ChartOfAccount::where('account_code', '4200')->where('created_by', creatorId())->first();
        $journalEntry = JournalEntry::create([
            'journal_date' => $feeReceive->receive_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'fee_receive',
            'reference_id' => $feeReceive->id,
            'description' => 'Fee Received - ' . ($feeReceive->legalCase->title ?? 'Legal fee received'),
            'total_debit' => $feeReceive->amount,
            'total_credit' => $feeReceive->amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Case fee payment received',
            'debit_amount' => $feeReceive->amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $revenueAccount->id,
            'description' => 'Legal service revenue earned',
            'debit_amount' => 0,
            'credit_amount' => $feeReceive->amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function membershipPlanAssignedJournal($payment)
    {
        $bankGLAccount = BankAccount::where('id', $payment->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $this->validateAccounts(['4200']);
        $this->validateBalance($payment->fee, $payment->fee);

        $membershipRevenueAccount = ChartOfAccount::where('account_code', '4200')->where('created_by', creatorId())->first();
        $journalEntry = JournalEntry::create([
            'journal_date' => $payment->date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'membership_plan_payment',
            'reference_id' => $payment->id,
            'description' => 'Membership Plan Payment - ' . $payment->member->user->name ?? null,
            'total_debit' => $payment->fee,
            'total_credit' => $payment->fee,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Membership plan payment received',
            'debit_amount' => $payment->fee,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $membershipRevenueAccount->id,
            'description' => 'Membership service revenue earned',
            'debit_amount' => 0,
            'credit_amount' => $payment->fee,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function parkingBookingPaymentsJournal($booking, $bankAccountId)
    {
        $bankAccount = BankAccount::where('id', $bankAccountId)->where('created_by', $booking->created_by)->first();
        if (!$bankAccount || !$bankAccount->glAccount) {
            throw new \Exception("Bank account with GL account not found");
        }

        $this->validateAccounts(['4200'], $booking->created_by);
        $this->validateBalance($booking->total_amount, $booking->total_amount);

        $parkingRevenueAccount = ChartOfAccount::where('account_code', '4200')->where('created_by', $booking->created_by)->first();

        $journalEntry = JournalEntry::create([
            'journal_date' => $booking->booking_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'parking_booking_payment',
            'reference_id' => $booking->id,
            'description' => 'Parking Booking Payment - ' . $booking->customer_name,
            'total_debit' => $booking->total_amount,
            'total_credit' => $booking->total_amount,
            'status' => 'posted',
            'creator_id' => $booking->created_by,
            'created_by' => $booking->created_by
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankAccount->glAccount->id,
            'description' => 'Parking booking payment received',
            'debit_amount' => $booking->total_amount,
            'credit_amount' => 0,
            'creator_id' => $booking->created_by,
            'created_by' => $booking->created_by
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $parkingRevenueAccount->id,
            'description' => 'Parking service revenue earned',
            'debit_amount' => 0,
            'credit_amount' => $booking->total_amount,
            'creator_id' => $booking->created_by,
            'created_by' => $booking->created_by
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function vehicleBookingPaymentsJournal($booking, $bankAccountId)
    {
        $bankAccount = BankAccount::where('id', $bankAccountId)->where('created_by', $booking->created_by)->first();
        if (!$bankAccount || !$bankAccount->glAccount) {
            throw new \Exception("Bank account with GL account not found");
        }

        $this->validateAccounts(['4200'], $booking->created_by);
        $this->validateBalance($booking->total_amount, $booking->total_amount);

        $vehicleRevenueAccount = ChartOfAccount::where('account_code', '4200')->where('created_by', $booking->created_by)->first();

        $journalEntry = JournalEntry::create([
            'journal_date' => $booking->booking_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'vehicle_booking_payment',
            'reference_id' => $booking->id,
            'description' => 'Vehicle Booking Payment - ' . $booking->booking_number,
            'total_debit' => $booking->total_amount,
            'total_credit' => $booking->total_amount,
            'status' => 'posted',
            'creator_id' => $booking->created_by,
            'created_by' => $booking->created_by
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankAccount->glAccount->id,
            'description' => 'Vehicle booking payment received',
            'debit_amount' => $booking->total_amount,
            'credit_amount' => 0,
            'creator_id' => $booking->created_by,
            'created_by' => $booking->created_by
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $vehicleRevenueAccount->id,
            'description' => 'Vehicle service revenue earned',
            'debit_amount' => 0,
            'credit_amount' => $booking->total_amount,
            'creator_id' => $booking->created_by,
            'created_by' => $booking->created_by
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function laundryExpenseStatusJournal($expense)
    {
        $bankGLAccount = BankAccount::where('id', $expense->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }
        $this->validateAccounts(['5800']);
        $this->validateBalance($expense->amount, $expense->amount);

        $laundryExpenseAccount = ChartOfAccount::where('account_code', '5800')->where('created_by', creatorId())->first();
        $journalEntry = JournalEntry::create([
            'journal_date' => $expense->expense_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'laundry_expense',
            'reference_id' => $expense->id,
            'description' => 'Laundry Expense - ' . ($expense->description ?? 'Laundry expense'),
            'total_debit' => $expense->amount,
            'total_credit' => $expense->amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $laundryExpenseAccount->id,
            'description' => 'Laundry expense incurred',
            'debit_amount' => $expense->amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Payment made',
            'debit_amount' => 0,
            'credit_amount' => $expense->amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function laundryPaymentStatusJournal($laundryRequest, $bankAccountId)
    {
        $bankGLAccount = BankAccount::where('id', $bankAccountId)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $this->validateAccounts(['4200']);
        $this->validateBalance($laundryRequest->total, $laundryRequest->total);

        $laundryRevenueAccount = ChartOfAccount::where('account_code', '4200')->where('created_by', $laundryRequest->created_by)->first();
        $journalEntry = JournalEntry::create([
            'journal_date' => $laundryRequest->delivery_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'laundry_payment',
            'reference_id' => $laundryRequest->id,
            'description' => 'Laundry Payment - ' . $laundryRequest->request_number,
            'total_debit' => $laundryRequest->total,
            'total_credit' => $laundryRequest->total,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => $laundryRequest->created_by
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Laundry payment received from ' . $laundryRequest->name,
            'debit_amount' => $laundryRequest->total,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => $laundryRequest->created_by
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $laundryRevenueAccount->id,
            'description' => 'Laundry service revenue earned',
            'debit_amount' => 0,
            'credit_amount' => $laundryRequest->total,
            'creator_id' => Auth::id(),
            'created_by' => $laundryRequest->created_by
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function medicalOrderPaymentJournal($medicalOrderPayment)
    {
        $bankGLAccount = BankAccount::where('id', $medicalOrderPayment->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $this->validateAccounts(['4200']);
        $this->validateBalance($medicalOrderPayment->payment_amount, $medicalOrderPayment->payment_amount);

        $medicalRevenueAccount = ChartOfAccount::where('account_code', '4200')->where('created_by', creatorId())->first();
        $journalEntry = JournalEntry::create([
            'journal_date' => $medicalOrderPayment->payment_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'medical_order_payment',
            'reference_id' => $medicalOrderPayment->id,
            'description' => 'Medical Lab Payment #' . $medicalOrderPayment->payment_number,
            'total_debit' => $medicalOrderPayment->payment_amount,
            'total_credit' => $medicalOrderPayment->payment_amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Medical lab payment received',
            'debit_amount' => $medicalOrderPayment->payment_amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $medicalRevenueAccount->id,
            'description' => 'Medical lab service revenue earned',
            'debit_amount' => 0,
            'credit_amount' => $medicalOrderPayment->payment_amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function completeWarrantyClaimJournal($warrantyClaim)
    {
        $bankGLAccount = BankAccount::where('id', $warrantyClaim->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $this->validateAccounts(['5430', '4300']);

        $warrantyExpenseAccount = ChartOfAccount::where('account_code', '5430')->where('created_by', creatorId())->first();
        $warrantyRevenueAccount = ChartOfAccount::where('account_code', '4300')->where('created_by', creatorId())->first();

        $totalDebit = $warrantyClaim->repair_cost + $warrantyClaim->customer_charge_amount;
        $totalCredit = $warrantyClaim->repair_cost + $warrantyClaim->customer_charge_amount;
        $this->validateBalance($totalDebit, $totalCredit);

        $journalEntry = JournalEntry::create([
            'journal_date' => $warrantyClaim->solution_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'warranty_claim',
            'reference_id' => $warrantyClaim->id,
            'description' => 'Warranty Claim Completed - ' . $warrantyClaim->claim_number,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Debit: Warranty Expense
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $warrantyExpenseAccount->id,
            'description' => 'Warranty repair cost',
            'debit_amount' => $warrantyClaim->repair_cost,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Credit: Bank (repair cost paid)
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Warranty repair payment',
            'debit_amount' => 0,
            'credit_amount' => $warrantyClaim->repair_cost,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // If customer charged
        if ($warrantyClaim->customer_charge_amount > 0) {
            // Debit: Bank (customer payment received)
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $bankGLAccount->id,
                'description' => 'Warranty customer charge received',
                'debit_amount' => $warrantyClaim->customer_charge_amount,
                'credit_amount' => 0,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);

            // Credit: Warranty Revenue
            JournalEntryItem::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $warrantyRevenueAccount->id,
                'description' => 'Warranty service revenue',
                'debit_amount' => 0,
                'credit_amount' => $warrantyClaim->customer_charge_amount,
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);
        }

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    public function approvePettyCashJournal($pettyCash){
        $bankGLAccount = BankAccount::where('id', $pettyCash->bank_account_id)->first()->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $this->validateBalance($pettyCash->added_amount, $pettyCash->added_amount);

        $pettyCashAccount = $this->pettyCashLedgerAccount();

        $journalEntry = JournalEntry::create([
            'journal_date' => $pettyCash->date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'petty_cash',
            'reference_id' => $pettyCash->id,
            'description' => 'Petty Cash Top-up - ' . ($pettyCash->pettycash_number ?? ('PC-' . $pettyCash->id)),
            'total_debit' => $pettyCash->added_amount,
            'total_credit' => $pettyCash->added_amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $pettyCashAccount->id,
            'description' => 'Petty cash top-up',
            'debit_amount' => $pettyCash->added_amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Transferred to petty cash',
            'debit_amount' => 0,
            'credit_amount' => $pettyCash->added_amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }

    /**
     * Approved petty cash spending (a request or a reimbursement): the category's expense account is debited
     * and the petty cash account credited, on the approval date.
     */
    public function pettyCashExpenseJournal($expense, int $expenseAccountId, $date, string $description)
    {
        $amount = round((float) $expense->amount, 2);
        $this->validateBalance($amount, $amount);

        $pettyCashAccount = $this->pettyCashLedgerAccount();
        $expenseAccount = ChartOfAccount::whereKey($expenseAccountId)->where('created_by', creatorId())->firstOrFail();

        $journalEntry = JournalEntry::create([
            'journal_date' => $date ?: now(),
            'entry_type' => 'automatic',
            'reference_type' => 'petty_cash_expense',
            'reference_id' => $expense->id,
            'description' => $description,
            'total_debit' => $amount,
            'total_credit' => $amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId(),
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $expenseAccount->id,
            'description' => $description,
            'debit_amount' => $amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId(),
        ]);

        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $pettyCashAccount->id,
            'description' => 'Paid from petty cash',
            'debit_amount' => 0,
            'credit_amount' => $amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId(),
        ]);

        $this->updateAccountBalances($journalEntry);

        return $journalEntry;
    }

    /**
     * The company's petty cash ledger account: the one chosen in the Zoho migration's Petty cash step
     * (setting pettyCashAccountId), else account 1005 as before.
     */
    public function pettyCashLedgerAccount(): ChartOfAccount
    {
        $chosenId = (int) company_setting(self::PETTY_CASH_ACCOUNT_SETTING, creatorId());
        $account = $chosenId ? ChartOfAccount::whereKey($chosenId)->where('created_by', creatorId())->first() : null;
        $account ??= ChartOfAccount::where('account_code', '1005')->where('created_by', creatorId())->first();

        if (!$account) {
            throw new \Exception('Petty cash account not found. Add account 1005 to the Chart of Accounts or choose the petty cash account in the migration.');
        }

        return $account;
    }

    /** Removes the journal of a petty cash expense whose request or reimbursement is deleted. */
    public function deletePettyCashExpenseJournal(int $expenseId): void
    {
        $journalEntries = JournalEntry::where('reference_type', 'petty_cash_expense')
            ->where('reference_id', $expenseId)
            ->where('created_by', creatorId())
            ->get();

        foreach ($journalEntries as $journalEntry) {
            app(AuditTrail::class)->record($journalEntry, 'deleted', function () use ($journalEntry) {
                try {
                    app(PeriodLock::class)->checkLinesOf([$journalEntry->id]);
                } catch (\Workdo\Account\Exceptions\PeriodClosedException) {
                    throw new \Workdo\Account\Exceptions\PeriodClosedException(__('The month of this spending is closed, so it cannot be deleted. Use Correct on the spending in Petty Cash Expenses instead.'));
                }
                $this->reverseAccountBalances($journalEntry);
                JournalEntryItem::where('journal_entry_id', $journalEntry->id)->delete();
                $journalEntry->delete();
            });
        }
    }

    /**
     * Creates journal entry for project payment: Dr: Bank, Cr: A/R
     * Usage: ProjectPaymentController->post() after posting payment
     */
    public function createProjectPaymentJournal($projectPayment)
    {
        $bankGLAccount = $projectPayment->bankAccount->glAccount;
        if (!$bankGLAccount) {
            throw new \Exception("Bank account must have a GL account assigned");
        }

        $this->validateAccounts(['4200']);
        $arAccount = ChartOfAccount::where('account_code', '4200')->where('created_by', creatorId())->first();

        // Validate amounts balance
        $this->validateBalance($projectPayment->total_amount, $projectPayment->total_amount);

        $journalEntry = JournalEntry::create([
            'journal_date' => $projectPayment->payment_date ?? now(),
            'entry_type' => 'automatic',
            'reference_type' => 'project_payment',
            'reference_id' => $projectPayment->id,
            'description' => 'Project Payment #' . $projectPayment->payment_number . ' - ' . $projectPayment->project->name,
            'total_debit' => $projectPayment->total_amount,
            'total_credit' => $projectPayment->total_amount,
            'status' => 'posted',
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Debit: Specific Bank Account (from GL Account)
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $bankGLAccount->id,
            'description' => 'Project payment received from ' . $projectPayment->customer->name,
            'debit_amount' => $projectPayment->total_amount,
            'credit_amount' => 0,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        // Credit: Accounts Receivable
        JournalEntryItem::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $arAccount->id,
            'description' => 'Project payment - ' . $projectPayment->project->name,
            'debit_amount' => 0,
            'credit_amount' => $projectPayment->total_amount,
            'creator_id' => Auth::id(),
            'created_by' => creatorId()
        ]);

        $this->updateAccountBalances($journalEntry);

        try {
            UpdateBudgetSpending::dispatch($journalEntry);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return $journalEntry;
    }
}
