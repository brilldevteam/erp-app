<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the Petty cash step (21, right after Bank transfers) to every existing Zoho migration and renumbers the steps:
 * Warehouse stock becomes 22, Manual journals 23 and Final reconciliation 24. Petty cash entries posted later by the
 * Manual journals step are added to the Petty Cash menu when that step is imported.
 *
 * A migration whose final reconciliation is already done, or whose company already has records in the Petty Cash
 * menu, gets the step as completed: its petty cash was handled before the step existed, and leaving it open would
 * lock the final reconciliation of a finished migration. Every other migration gets it as not started.
 */
return new class extends Migration
{
    private const NEW_ORDER = [
        'configuration', 'chart_of_accounts', 'taxes', 'categories_units', 'items', 'warehouses', 'customers',
        'vendors', 'payment_accounts', 'income_expense_categories', 'quotations', 'sales_invoices',
        'purchase_invoices', 'credit_notes', 'vendor_credits', 'customer_payments', 'vendor_payments',
        'credit_applications', 'income_expenses', 'bank_activity', 'petty_cash', 'inventory_cutover', 'accounting',
        'reconciliation',
    ];

    private const OLD_ORDER = [
        'configuration', 'chart_of_accounts', 'taxes', 'categories_units', 'items', 'warehouses', 'customers',
        'vendors', 'payment_accounts', 'income_expense_categories', 'quotations', 'sales_invoices',
        'purchase_invoices', 'credit_notes', 'vendor_credits', 'customer_payments', 'vendor_payments',
        'credit_applications', 'income_expenses', 'bank_activity', 'inventory_cutover', 'accounting', 'reconciliation',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('zoho_migration_stages') || !Schema::hasTable('zoho_migration_batches')) {
            return;
        }

        $now = now();
        $batches = DB::table('zoho_migration_batches')
            ->whereNotIn('id', DB::table('zoho_migration_stages')->where('stage_key', 'petty_cash')->select('batch_id'))
            ->get(['id', 'tenant_id']);

        foreach ($batches as $batch) {
            $reconciled = DB::table('zoho_migration_stages')->where('batch_id', $batch->id)->where('stage_key', 'reconciliation')->where('status', 'completed')->exists();
            $existing = $this->existingPettyCash((int) $batch->tenant_id);
            $done = $reconciled || $existing > 0;

            DB::table('zoho_migration_stages')->insert([
                'batch_id' => $batch->id,
                'tenant_id' => $batch->tenant_id,
                'stage_key' => 'petty_cash',
                'position' => 21,
                'status' => $done ? 'completed' : 'not_started',
                'accepted_count' => 0,
                'rejected_count' => 0,
                'warning_count' => 0,
                'completed_at' => $done ? $now : null,
                'summary' => $done ? json_encode($existing > 0
                    ? ['existing_records_used' => true, 'added_after_completion' => true]
                    : ['added_after_completion' => true, 'no_records_used' => true]) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->applyOrder(self::NEW_ORDER);
    }

    public function down(): void
    {
        if (!Schema::hasTable('zoho_migration_stages')) {
            return;
        }

        DB::table('zoho_migration_stages')->where('stage_key', 'petty_cash')->delete();
        $this->applyOrder(self::OLD_ORDER);
    }

    private function existingPettyCash(int $tenantId): int
    {
        $count = 0;
        foreach (['petty_cashes', 'petty_cash_requests', 'petty_cash_reimbursements'] as $table) {
            if (Schema::hasTable($table)) {
                $count += DB::table($table)->where('created_by', $tenantId)->count();
            }
        }

        return $count;
    }

    private function applyOrder(array $order): void
    {
        foreach ($order as $index => $stageKey) {
            DB::table('zoho_migration_stages')->where('stage_key', $stageKey)->update(['position' => $index + 1]);
        }
    }
};
