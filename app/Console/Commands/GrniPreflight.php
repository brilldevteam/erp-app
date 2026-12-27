<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finance phase 2 D1 preflight (read only). Lists, per company, the old stage C2 data that D1 keeps but no longer
 * creates: the C2 posting switch and price-variance account, goods receipts with a GRNI journal, matches with
 * amounts, and month-end accrual runs. Counts only; no names or amounts of documents.
 */
class GrniPreflight extends Command
{
    protected $signature = 'finance:grni-preflight';

    protected $description = 'Read-only: list old GRNI (C2) posting data per company before switching on D1';

    public function handle(): int
    {
        $rows = [];
        $add = function (string $what, $counts) use (&$rows) {
            foreach ($counts as $company => $count) {
                $rows[$company][$what] = (int) $count;
            }
        };
        if (Schema::hasTable('settings')) {
            $add('c2_posting_on', DB::table('settings')->where('key', 'goods_receipts_posting')->where('value', 'on')->groupBy('created_by')->selectRaw('created_by, COUNT(*) c')->pluck('c', 'created_by'));
            $add('variance_account_set', DB::table('settings')->where('key', 'grni_price_variance_account_id')->whereNotNull('value')->where('value', '<>', '')->groupBy('created_by')->selectRaw('created_by, COUNT(*) c')->pluck('c', 'created_by'));
        }
        if (Schema::hasTable('goods_receipts')) {
            $add('receipts_with_journal', DB::table('goods_receipts')->whereNotNull('journal_entry_id')->groupBy('created_by')->selectRaw('created_by, COUNT(*) c')->pluck('c', 'created_by'));
        }
        if (Schema::hasTable('goods_receipt_bill_matches') && Schema::hasColumn('goods_receipt_bill_matches', 'grni_amount')) {
            $add('matches_with_amount', DB::table('goods_receipt_bill_matches')->whereNotNull('grni_amount')->groupBy('created_by')->selectRaw('created_by, COUNT(*) c')->pluck('c', 'created_by'));
        }
        if (Schema::hasTable('grni_accrual_runs')) {
            $add('accrual_runs_posted', DB::table('grni_accrual_runs')->where('status', 'posted')->groupBy('company_id')->selectRaw('company_id, COUNT(*) c')->pluck('c', 'company_id'));
        }
        if ($rows === []) {
            $this->info('No old GRNI posting data found.');

            return self::SUCCESS;
        }
        $columns = ['c2_posting_on', 'variance_account_set', 'receipts_with_journal', 'matches_with_amount', 'accrual_runs_posted'];
        ksort($rows);
        $this->table(['company', ...$columns], collect($rows)->map(fn ($r, $company) => [$company, ...array_map(fn ($c) => $r[$c] ?? 0, $columns)])->values()->all());

        return self::SUCCESS;
    }
}
