<?php

namespace Workdo\Account\Services;

use App\Services\Audit\AuditTrail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\BankReconciliation;
use Workdo\Account\Models\BankReconciliationLine;
use Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper;

/**
 * Bank reconciliation per cash account in the books.
 *
 * Expected statement balance = book balance - deposits not on the statement yet
 *                                          + withdrawals not on the statement yet.
 * Difference = statement balance - expected statement balance.
 *
 * Nothing is posted to the ledger: a bank charge or interest found on the statement is recorded the
 * usual way first, then ticked here. Ledger lines dated before the start date count as already cleared.
 * Amounts are debit minus credit, so money in is plus and money out is minus.
 */
class BankReconciliationService
{
    public function __construct(private LedgerHelper $ledger)
    {
    }

    /** Cash accounts that have a bank record, each once, with the names of those bank records. */
    public function accounts(): array
    {
        $banks = DB::table('bank_accounts')->where('created_by', creatorId())->whereNotNull('gl_account_id')
            ->orderBy('account_name')->get(['gl_account_id', 'account_name', 'bank_name'])->groupBy('gl_account_id');

        $accounts = [];
        foreach ($this->ledger->accounts() as $id => $account) {
            if ($account['is_cash'] && isset($banks[$id])) {
                $accounts[$id] = [
                    'id' => $id,
                    'label' => $account['label'],
                    'banks' => $banks[$id]->map(fn ($bank) => trim(($bank->bank_name ? $bank->bank_name.' - ' : '').$bank->account_name))->unique()->values()->all(),
                ];
            }
        }

        return $accounts;
    }

    /** The newest reconciliation that counts, optionally up to a date. */
    public function latest(int $accountId, ?string $upTo = null): ?BankReconciliation
    {
        return BankReconciliation::where('created_by', creatorId())
            ->where('gl_account_id', $accountId)
            ->where('status', 'completed')
            ->when($upTo, fn ($q) => $q->where('statement_date', '<=', $upTo))
            ->orderByDesc('statement_date')->orderByDesc('id')
            ->first();
    }

    public function bookBalance(int $accountId, string $date): float
    {
        return round($this->ledger->balancesAsOf($date)[$accountId] ?? 0, 2);
    }

    /**
     * Posted ledger lines between two dates that no reconciliation has cleared.
     * With $clearedUpTo, only reconciliations with a statement date up to it count, to look back at an older one.
     */
    public function openItems(int $accountId, string $from, string $to, ?string $clearedUpTo = null): Collection
    {
        return DB::table('journal_entry_items as i')
            ->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', creatorId())
            ->where('j.status', 'posted')
            ->where('i.account_id', $accountId)
            ->whereBetween('j.journal_date', [$from, $to])
            ->whereRaw('i.debit_amount <> i.credit_amount')
            ->whereNotExists(function ($q) use ($clearedUpTo) {
                $q->selectRaw('1')->from('bank_reconciliation_lines as l')
                    ->whereColumn('l.active_item_id', 'i.id')
                    ->when($clearedUpTo, fn ($inner) => $inner
                        ->join('bank_reconciliations as r', 'r.id', '=', 'l.bank_reconciliation_id')
                        ->where('r.statement_date', '<=', $clearedUpTo));
            })
            ->orderBy('j.journal_date')->orderBy('i.id')
            ->selectRaw("i.id, i.journal_entry_id, j.journal_number, j.journal_date, j.entry_type, j.reference_type, j.reference_id,
                COALESCE(NULLIF(i.description, ''), j.description) as description, i.debit_amount - i.credit_amount as amount")
            ->get()
            ->each(function ($item) {
                $item->id = (int) $item->id;
                $item->amount = round((float) $item->amount, 2);
                $item->journal_date = substr((string) $item->journal_date, 0, 10);
            });
    }

    /** What the person needs to tick off a statement: the lines not cleared yet and the book balance. */
    public function prepare(int $accountId, ?string $startDate, string $statementDate): array
    {
        $this->assertAccount($accountId);
        $start = $this->startDate($this->latest($accountId), $startDate, $statementDate);

        return [
            'start_date' => $start,
            'book_balance' => $this->bookBalance($accountId, $statementDate),
            'items' => $this->openItems($accountId, $start, $statementDate)
                ->map(fn ($item) => [
                    'id' => $item->id,
                    'date' => $item->journal_date,
                    'number' => $item->journal_number,
                    'description' => $item->description,
                    'amount' => $item->amount,
                ])->all(),
        ];
    }

    public function complete(array $data): BankReconciliation
    {
        $accountId = (int) $data['gl_account_id'];
        $this->assertAccount($accountId);

        return app(AuditTrail::class)->created(function () use ($data, $accountId) {
            // One at a time per account: a second click or a second person waits, then fails the date check below.
            DB::table('chart_of_accounts')->where('id', $accountId)->lockForUpdate()->first();

            $statementDate = $data['statement_date'];
            $start = $this->startDate($this->latest($accountId), $data['start_date'] ?? null, $statementDate);
            $items = $this->openItems($accountId, $start, $statementDate)->keyBy('id');

            $ticked = collect($data['item_ids'] ?? [])->map(fn ($id) => (int) $id)->unique();
            if ($ticked->diff($items->keys())->isNotEmpty()) {
                throw ValidationException::withMessages(['item_ids' => __('Some ticked lines have changed or are already reconciled. Load the lines again.')]);
            }

            $outstanding = $items->except($ticked->all());
            $book = $this->bookBalance($accountId, $statementDate);
            $deposits = round($outstanding->where('amount', '>', 0)->sum('amount'), 2);
            $withdrawals = round(0 - $outstanding->where('amount', '<', 0)->sum('amount'), 2);
            $statement = round((float) $data['statement_balance'], 2);
            $difference = round($statement - ($book - $deposits + $withdrawals), 2);
            $reason = trim((string) ($data['difference_reason'] ?? ''));
            if (abs($difference) >= 0.01 && $reason === '') {
                throw ValidationException::withMessages(['difference_reason' => __('There is a difference of :amount. Find it, or write the reason before you complete.', ['amount' => number_format($difference, 2)])]);
            }

            $reconciliation = BankReconciliation::create([
                'gl_account_id' => $accountId,
                'start_date' => $start,
                'statement_date' => $statementDate,
                'statement_balance' => $statement,
                'book_balance' => $book,
                'outstanding_deposits' => $deposits,
                'outstanding_withdrawals' => $withdrawals,
                'difference' => $difference,
                'difference_reason' => abs($difference) >= 0.01 ? $reason : null,
                'notes' => $data['notes'] ?? null,
                'status' => 'completed',
                'creator_id' => Auth::id(),
                'created_by' => creatorId(),
            ]);
            foreach ($ticked->chunk(500) as $chunk) {
                BankReconciliationLine::insert($chunk->map(fn ($id) => [
                    'bank_reconciliation_id' => $reconciliation->id,
                    'journal_entry_item_id' => $id,
                    'active_item_id' => $id,
                    'journal_number' => $items[$id]->journal_number,
                    'journal_date' => $items[$id]->journal_date,
                    'amount' => $items[$id]->amount,
                ])->values()->all());
            }

            return $reconciliation;
        });
    }

    /** Newest first: an older one cannot be undone while a later one builds on it. */
    public function undo(BankReconciliation $reconciliation): void
    {
        DB::transaction(function () use ($reconciliation) {
            DB::table('chart_of_accounts')->where('id', $reconciliation->gl_account_id)->lockForUpdate()->first();
            $latest = $this->latest($reconciliation->gl_account_id);
            if (!$latest || $latest->id !== $reconciliation->id) {
                throw ValidationException::withMessages(['reconciliation' => __('Only the newest completed reconciliation of an account can be undone.')]);
            }
            app(AuditTrail::class)->record($latest, 'undone', function () use ($latest) {
                $latest->lines()->update(['active_item_id' => null]);
                $latest->update(['status' => 'undone', 'undone_at' => now(), 'undone_by' => Auth::id()]);
            });
        });
    }

    /** The first reconciliation chooses where to start; the later ones continue from it. */
    private function startDate(?BankReconciliation $latest, ?string $startDate, string $statementDate): string
    {
        if ($latest) {
            $lastDate = $latest->statement_date->toDateString();
            if ($statementDate <= $lastDate) {
                throw ValidationException::withMessages(['statement_date' => __('The statement date must be after the last reconciled statement (:date).', ['date' => $lastDate])]);
            }

            return $latest->start_date->toDateString();
        }
        if (!$startDate) {
            throw ValidationException::withMessages(['start_date' => __('Choose the first date to reconcile. Earlier lines count as already cleared.')]);
        }
        if ($startDate > $statementDate) {
            throw ValidationException::withMessages(['start_date' => __('The start date must be on or before the statement date.')]);
        }

        return $startDate;
    }

    private function assertAccount(int $accountId): void
    {
        if (!isset($this->accounts()[$accountId])) {
            throw ValidationException::withMessages(['gl_account_id' => __('Choose a bank account that is linked to a cash account in the books.')]);
        }
    }
}
