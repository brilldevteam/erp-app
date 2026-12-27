<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\PeriodLock;
use Workdo\Assets\Models\Asset;
use Workdo\Assets\Models\AssetDepreciation;
use Workdo\DoubleEntry\Models\CwipCost;
use Workdo\DoubleEntry\Models\CwipProject;

/**
 * Finance phase 2 D4a (PROVISIONAL, switched off unless cwip_capitalisation_enabled and cwip_enabled are on and the
 * server lock allows it): capitalising a whole CWIP project (Odoo-style: in-service date entered by the user).
 *
 * Posting needs: project status "ready"; a clean preview (accounts valid, every cost posted, not cancelled, unchanged
 * and posted to the CWIP account); no cost counted twice (a bill line and a line of that bill's own journal are the
 * same cost); the eligible total not above the CWIP account's posted balance on the in-service date; an asset
 * category with depreciation and accumulated depreciation accounts; a valid method, useful life and salvage value;
 * an open period. In one transaction it posts Dr fixed asset / Cr CWIP on the in-service date, creates the asset
 * (cost centre on the asset, not on the balance-sheet lines) and its depreciation record starting that date, and
 * links both to the project. Undo is allowed only while the asset has no depreciation posting, disposal, assignment
 * or maintenance record: a compensating journal on the in-service date, the asset and its depreciation record removed.
 */
class CwipCapitalisation
{
    public const ENABLED = 'cwip_capitalisation_enabled';
    public const PERMISSION = 'capitalise-cwip';
    public const METHODS = ['straight_line' => 'Straight line', 'declining_balance' => 'Declining balance', 'sum_of_years' => 'Sum of years'];

    public function __construct(private CwipPreview $cwip, private PeriodLock $lock)
    {
    }

    public static function enabled(?int $company = null): bool
    {
        $company ??= creatorId();

        return CwipPreview::enabled($company) && ProvisionalFeatures::on(self::ENABLED, $company);
    }

    /** Reasons why the project cannot be capitalised now (empty = it can). Read-only. */
    public function blockers(CwipProject $project, ?string $inService = null): array
    {
        $company = (int) $project->created_by;
        $detail = $this->cwip->detail($project);
        $blockers = $detail['capitalisation_blockers'];
        if ($project->status !== 'ready') {
            $blockers[] = __('Set the project to "Ready to capitalise" first.');
        }
        if (collect($detail['costs'])->contains(fn ($c) => $c['amount'] === null || $c['flags'] !== [])) {
            $blockers[] = __('Every cost line must be posted, not cancelled, unchanged and in the CWIP account.');
        }
        foreach ($this->duplicates($project) as $message) {
            $blockers[] = $message;
        }
        $category = $project->asset_category_id ? DB::table('assets_categories')->where('created_by', $company)->where('id', $project->asset_category_id)->first() : null;
        $accounts = $this->cwip->accounts($company);
        if (!$category) {
            $blockers[] = __('Choose the asset category of the asset this project becomes.');
        } else {
            foreach (['expense_account_id' => __('depreciation expense account'), 'accumulated_account_id' => __('accumulated depreciation account')] as $field => $label) {
                $account = $category->{$field} ? ($accounts[(int) $category->{$field}] ?? null) : null;
                if (!$account || !$account['active']) {
                    $blockers[] = __('The asset category :category has no valid :account.', ['category' => $category->name, 'account' => $label]);
                }
            }
        }
        if ($inService !== null && $detail['total'] > 0) {
            $latest = collect($detail['costs'])->pluck('date')->filter()->max();
            if ($latest && $inService < $latest) {
                $blockers[] = __('The in-service date cannot be before the last cost (:date).', ['date' => $latest]);
            }
            $balance = $this->cwipBalance($company, (int) $project->cwip_account_id, $inService);
            if ($detail['total'] - $balance >= 0.005) {
                $blockers[] = __('The CWIP account balance on :date is :balance, less than the project cost :total.', [
                    'date' => $inService, 'balance' => number_format($balance, 2), 'total' => number_format($detail['total'], 2)]);
            }
        }

        return array_values(array_unique($blockers));
    }

    public function capitalise(CwipProject $project, array $data, int $userId): CwipProject
    {
        $this->authorize();
        $company = (int) $project->created_by;
        $inService = (string) $data['in_service_date'];
        $method = (string) $data['depreciation_method'];
        $life = (int) $data['useful_life_years'];
        $salvage = round((float) ($data['salvage_value'] ?? 0), 2);
        if (!isset(self::METHODS[$method]) || $life < 1 || $life > 100 || $salvage < 0) {
            throw ValidationException::withMessages(['depreciation_method' => __('Choose a depreciation method, a useful life of 1 to 100 years and a salvage value of 0 or more.')]);
        }
        $this->lock->assertOpen($company, $inService);

        return DB::transaction(function () use ($project, $company, $inService, $method, $life, $salvage, $data, $userId) {
            $project = CwipProject::whereKey($project->id)->lockForUpdate()->firstOrFail();
            if ($project->capitalisation_journal_id) {
                throw ValidationException::withMessages(['project' => __('This project is already capitalised.')]);
            }
            if ($blockers = $this->blockers($project, $inService)) {
                throw ValidationException::withMessages(['project' => implode(' ', $blockers)]);
            }
            $total = $this->cwip->detail($project)['total'];
            if ($salvage >= $total) {
                throw ValidationException::withMessages(['salvage_value' => __('The salvage value must be less than the cost :total.', ['total' => number_format($total, 2)])]);
            }
            $costCentre = !empty($data['cost_centre_id']) ? (int) $data['cost_centre_id'] : null;
            if ($costCentre && !DB::table('cost_centres')->where('created_by', $company)->where('id', $costCentre)->where('is_active', 1)->exists()) {
                throw ValidationException::withMessages(['cost_centre_id' => __('The selected cost centre is not available.')]);
            }

            $journal = $this->journal($company, $inService, 'cwip_capitalisation', (int) $project->id, "Capitalisation of {$project->number} {$project->name}", [
                ['account_id' => (int) $project->asset_account_id, 'debit' => $total, 'credit' => 0.0],
                ['account_id' => (int) $project->cwip_account_id, 'debit' => 0.0, 'credit' => $total],
            ]);
            $asset = Asset::create([
                'name' => mb_substr($project->name, 0, 191), 'serial_code' => mb_substr((string) $project->number, 0, 50), 'purchase_date' => $inService, 'quantity' => 1, 'unit_price' => $total, 'purchase_cost' => $total,
                'category_id' => (int) $project->asset_category_id, 'cost_centre_id' => $costCentre, 'purchase_voucher_no' => $project->number,
                'description' => "Capitalised from CWIP project {$project->number}", 'creator_id' => $userId, 'created_by' => $company,
            ]);
            AssetDepreciation::create([
                'asset_id' => $asset->id, 'depreciation_method' => $method, 'useful_life_years' => $life, 'salvage_value' => $salvage,
                'annual_depreciation' => round($this->annual($method, $total, $salvage, $life), 2), 'accumulated_depreciation' => 0, 'book_value' => $total,
                'depreciation_start_date' => $inService, 'last_calculated_date' => $inService, 'is_fully_depreciated' => false,
                'notes' => "Capitalised from CWIP project {$project->number}", 'creator_id' => $userId, 'created_by' => $company,
            ]);
            $project->update(['status' => 'capitalised', 'in_service_date' => $inService, 'capitalisation_journal_id' => $journal->id, 'asset_id' => $asset->id,
                'capitalised_amount' => $total, 'capitalised_by' => $userId, 'capitalised_at' => now(),
                'undo_journal_id' => null, 'undo_reason' => null, 'undone_by' => null, 'undone_at' => null]);

            return $project;
        });
    }

    public function undo(CwipProject $project, string $reason, int $userId): CwipProject
    {
        $this->authorize();
        $company = (int) $project->created_by;

        return DB::transaction(function () use ($project, $company, $reason, $userId) {
            $project = CwipProject::whereKey($project->id)->lockForUpdate()->firstOrFail();
            if ($project->status !== 'capitalised' || !$project->capitalisation_journal_id) {
                throw ValidationException::withMessages(['project' => __('This project is not capitalised.')]);
            }
            $date = $project->in_service_date instanceof \DateTimeInterface ? $project->in_service_date->format('Y-m-d') : substr((string) $project->in_service_date, 0, 10);
            $this->lock->assertOpen($company, $date, true);
            $assetId = (int) $project->asset_id;
            foreach (['asset_depreciation_postings' => __('depreciation postings'), 'asset_disposals' => __('a disposal'), 'asset_assignments' => __('assignments'), 'asset_maintenance' => __('maintenance records')] as $table => $label) {
                if (DB::table($table)->where('asset_id', $assetId)->exists()) {
                    throw ValidationException::withMessages(['project' => __('The asset already has :what, so the capitalisation cannot be undone.', ['what' => $label])]);
                }
            }
            $original = JournalEntry::where('created_by', $company)->findOrFail($project->capitalisation_journal_id);
            $lines = JournalEntryItem::where('journal_entry_id', $original->id)->orderBy('id')->get()
                ->map(fn ($l) => ['account_id' => (int) $l->account_id, 'debit' => (float) $l->credit_amount, 'credit' => (float) $l->debit_amount])->all();
            $undo = $this->journal($company, $date, 'cwip_capitalisation_cancel', (int) $project->id, "Undo capitalisation of {$project->number}: {$reason}", $lines);
            AssetDepreciation::where('asset_id', $assetId)->delete();
            Asset::where('created_by', $company)->whereKey($assetId)->delete();
            $project->update(['status' => 'ready', 'capitalisation_journal_id' => null, 'asset_id' => null, 'undo_journal_id' => $undo->id,
                'undo_reason' => mb_substr($reason, 0, 500), 'undone_by' => $userId, 'undone_at' => now()]);

            return $project;
        });
    }

    /** Cost lines that count the same cost twice: a bill line and a line of the same bill's journal. */
    private function duplicates(CwipProject $project): array
    {
        $costs = $project->costs()->get();
        $bills = $costs->where('source_type', 'purchase_invoice')->pluck('source_id')->map(fn ($id) => (int) $id)->unique()->all();
        if (!$bills) {
            return [];
        }
        $journalLines = $costs->where('source_type', 'journal_entry')->pluck('source_line_id')->all();
        if (!$journalLines) {
            return [];
        }
        $rows = DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->whereIn('i.id', $journalLines)->where('j.reference_type', 'purchase_invoice')->whereIn('j.reference_id', $bills)
            ->get(['j.journal_number']);

        return $rows->map(fn ($r) => __('Journal :number belongs to a bill that is already linked: the same cost is counted twice. Remove one of the two.', ['number' => $r->journal_number]))->unique()->values()->all();
    }

    private function cwipBalance(int $company, int $accountId, string $date): float
    {
        $row = DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', $company)->where('j.status', 'posted')->where('j.journal_date', '<=', $date)->where('i.account_id', $accountId)
            ->selectRaw('COALESCE(SUM(i.debit_amount), 0) - COALESCE(SUM(i.credit_amount), 0) as net')->first();

        return round((float) ($row->net ?? 0), 2);
    }

    private function annual(string $method, float $cost, float $salvage, int $life): float
    {
        return match ($method) {
            'declining_balance' => $cost * (2 / $life),
            'sum_of_years' => (($cost - $salvage) * $life) / (($life * ($life + 1)) / 2),
            default => ($cost - $salvage) / $life,
        };
    }

    private function journal(int $company, string $date, string $type, int $projectId, string $description, array $lines): JournalEntry
    {
        $currency = company_setting('defaultCurrency', $company) ?: 'QAR';
        $debit = round(array_sum(array_column($lines, 'debit')), 2);
        $credit = round(array_sum(array_column($lines, 'credit')), 2);
        if ($debit <= 0 || abs($debit - $credit) >= 0.005) {
            throw new \RuntimeException('The CWIP capitalisation journal does not balance.');
        }
        $journal = JournalEntry::create([
            'journal_date' => $date, 'entry_type' => 'automatic', 'reference_type' => $type, 'reference_id' => $projectId,
            'description' => mb_substr($description, 0, 500), 'total_debit' => $debit, 'total_credit' => $credit,
            'currency_code' => $currency, 'base_currency_code' => $currency, 'exchange_rate' => 1, 'foreign_amount' => $debit, 'base_amount' => $debit,
            'status' => 'posted', 'creator_id' => Auth::id(), 'created_by' => $company,
        ]);
        foreach ($lines as $line) {
            JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => $line['account_id'], 'description' => mb_substr($description, 0, 255),
                'debit_amount' => $line['debit'], 'credit_amount' => $line['credit'], 'creator_id' => Auth::id(), 'created_by' => $company]);
        }
        app(JournalService::class)->updateAccountBalances($journal);

        return $journal;
    }

    private function authorize(): void
    {
        abort_unless(Auth::user()?->can(self::PERMISSION), 403);
        abort_unless(self::enabled(), 403, __('CWIP capitalisation is switched off for this company.'));
    }
}
