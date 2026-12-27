<?php

namespace Workdo\DoubleEntry\Services;

use App\Services\Audit\AuditTrail;
use App\Support\ProvisionalFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\PeriodLock;

/**
 * Finance phase 2 D2b (PROVISIONAL): expected credit loss provision as a draft journal.
 *
 * The adjustment is the provision of the S4 preview as of a date minus the POSTED balance of the allowance account up
 * to that date (prior provisions, releases and any manual entry all count; drafts do not). A positive difference is
 * Dr ECL expense / Cr Allowance, a negative one releases it. The draft is a manual journal, so it goes through the
 * normal posting and, when switched on, the C3 approval by another user. Only one provision draft can wait at a
 * time, and posting refuses a draft whose amount no longer matches the figures (create a new one instead).
 * Nothing is created while a bucket with a balance has no loss rate.
 */
class EclProvisionDrafts
{
    public const ENABLED = 'ecl_draft_enabled';
    public const EXPENSE = 'ecl_expense_account_id';
    public const ALLOWANCE = 'ecl_allowance_account_id';
    public const PERMISSION = 'create-ecl-draft';
    public const REFERENCE = 'ecl_provision';

    public function __construct(private ExpectedCreditLoss $ecl) {}

    public static function enabled(int $company): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company) && ExpectedCreditLoss::enabled($company);
    }

    public static function account(int $company, string $key, string $category): ?ChartOfAccount
    {
        $id = (int) company_setting($key, $company);
        if ($id <= 0) {
            return null;
        }
        $account = ChartOfAccount::where('created_by', $company)->find($id);

        return $account && self::category($account) === $category ? $account : null;
    }

    public static function category(ChartOfAccount $account): ?string
    {
        $type = DB::table('account_types')->where('id', $account->account_type_id)->first(['category_id']);

        return $type ? DB::table('account_categories')->where('id', $type->category_id)->value('type') : null;
    }

    /** ['target', 'unknown_balance', 'allowance', 'adjustment', 'pending_id'] as of $date. */
    public function figures(int $company, string $date): array
    {
        $target = $this->ecl->provisionTotal($date, $company);
        $allowance = self::account($company, self::ALLOWANCE, 'assets');
        $balance = $allowance ? round((float) DB::table('journal_entry_items')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_items.journal_entry_id')
            ->where('journal_entries.created_by', $company)->where('journal_entries.status', 'posted')
            ->whereDate('journal_entries.journal_date', '<=', $date)->where('journal_entry_items.account_id', $allowance->id)
            ->sum(DB::raw('journal_entry_items.credit_amount - journal_entry_items.debit_amount')), 2) : 0.0;

        return [
            'target' => $target['total'], 'unknown_balance' => $target['unknown_balance'], 'allowance' => $balance,
            'adjustment' => round($target['total'] - $balance, 2),
            'pending_id' => JournalEntry::where('created_by', $company)->where('reference_type', self::REFERENCE)->where('status', 'draft')->value('id'),
        ];
    }

    public function create(string $date): JournalEntry
    {
        $company = (int) creatorId();
        if (!Auth::user()?->can(self::PERMISSION)) {
            abort(403);
        }
        if (!self::enabled($company)) {
            throw ValidationException::withMessages(['draft_date' => ProvisionalFeatures::allowed()
                ? __('Provision drafts are switched off. Switch on the preview and the provision drafts first.') : ProvisionalFeatures::lockedMessage()]);
        }
        $expense = self::account($company, self::EXPENSE, 'expenses');
        $allowance = self::account($company, self::ALLOWANCE, 'assets');
        if (!$expense || !$allowance) {
            throw ValidationException::withMessages(['draft_date' => __('Set the expected credit loss expense account and the allowance account first.')]);
        }
        $date = CarbonImmutable::parse($date)->toDateString();
        if ($date > now()->toDateString()) {
            throw ValidationException::withMessages(['draft_date' => __('The provision date cannot be in the future.')]);
        }
        app(PeriodLock::class)->assertOpen($company, $date);

        return DB::transaction(function () use ($company, $date, $expense, $allowance) {
            // One provision draft at a time: the company row serialises two requests.
            DB::table('users')->where('id', $company)->lockForUpdate()->first();
            $figures = $this->figures($company, $date);
            if ($figures['pending_id']) {
                throw ValidationException::withMessages(['draft_date' => __('A provision draft is already waiting. Post or delete it first.')]);
            }
            if ($figures['unknown_balance'] != 0.0) {
                throw ValidationException::withMessages(['draft_date' => __('A bucket with an open balance has no loss rate, so the provision is Unknown. Set every rate first.')]);
            }
            $amount = abs($figures['adjustment']);
            if ($amount < 0.01) {
                throw ValidationException::withMessages(['draft_date' => __('The allowance already equals the provision: nothing to adjust.')]);
            }
            [$debit, $credit] = $figures['adjustment'] > 0 ? [$expense->id, $allowance->id] : [$allowance->id, $expense->id];
            $description = __('Expected credit loss provision as of :date: provision :target, allowance before :allowance', [
                'date' => $date, 'target' => number_format($figures['target'], 2), 'allowance' => number_format($figures['allowance'], 2)]);
            $currency = company_setting('defaultCurrency', $company) ?: 'QAR';
            $entry = JournalEntry::create([
                'journal_date' => $date, 'entry_type' => 'manual', 'reference_type' => self::REFERENCE, 'description' => mb_substr($description, 0, 500),
                'total_debit' => $amount, 'total_credit' => $amount, 'currency_code' => $currency, 'base_currency_code' => $currency, 'exchange_rate' => 1,
                'foreign_amount' => $amount, 'base_amount' => $amount, 'status' => 'draft', 'creator_id' => Auth::id(), 'created_by' => $company,
            ]);
            foreach ([[$debit, $amount, 0], [$credit, 0, $amount]] as [$account, $dr, $cr]) {
                JournalEntryItem::create(['journal_entry_id' => $entry->id, 'account_id' => $account, 'description' => mb_substr($description, 0, 255),
                    'debit_amount' => $dr, 'credit_amount' => $cr, 'creator_id' => Auth::id(), 'created_by' => $company]);
            }
            app(AuditTrail::class)->summary('setting', $company, 0, 'Expected credit loss provision draft', 'created', [
                'journal_id' => $entry->id, 'date' => $date, 'target' => $figures['target'], 'allowance' => $figures['allowance'], 'adjustment' => $figures['adjustment']]);

            return $entry;
        });
    }

    /** Null when the draft may be posted; otherwise why not. Called inside the locked posting of a manual journal. */
    public static function postRefusal(JournalEntry $entry): ?string
    {
        if ($entry->reference_type !== self::REFERENCE) {
            return null;
        }
        $company = (int) $entry->created_by;
        $allowance = self::account($company, self::ALLOWANCE, 'assets');
        if (!self::enabled($company) || !$allowance) {
            return __('Provision drafts are switched off. Switch on the preview and the provision drafts first.');
        }
        $draft = round((float) $entry->items->where('account_id', $allowance->id)->sum(fn ($i) => (float) $i->credit_amount - (float) $i->debit_amount), 2);
        $figures = app(self::class)->figures($company, CarbonImmutable::parse($entry->journal_date)->toDateString());
        if ($figures['unknown_balance'] != 0.0 || abs($draft - $figures['adjustment']) >= 0.01) {
            return __('The receivables or the allowance changed since this provision draft was made. Delete it and create a new one.');
        }

        return null;
    }
}
