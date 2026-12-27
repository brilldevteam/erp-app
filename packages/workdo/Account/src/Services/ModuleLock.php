<?php

namespace Workdo\Account\Services;

use App\Services\Audit\AuditTrail;
use App\Support\ProvisionalFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Exceptions\PeriodClosedException;

/**
 * Finance phase 2 D4c (PROVISIONAL, applies only while module_locks_enabled is on and the server lock allows it):
 * module locks (Zoho transaction locking). A module locked up to a date refuses any posted journal of that module
 * dated on or before it, whether it is created, changed, cancelled or deleted, and the non-journal stock actions
 * (goods receipts, stock counts) of the Inventory module. The company-wide period lock still applies on top.
 *
 * A journal's module comes from its reference_type. Actions that touch two modules (a credit note refund, a goods
 * receipt, a COGS journal) check both. Anything not mapped belongs to Journals. Drafts that post nothing are not
 * locked; they are checked when they post.
 */
class ModuleLock
{
    public const ENABLED = 'module_locks_enabled';
    public const PERMISSION = 'manage-module-locks';
    public const MODULES = ['sales' => 'Sales', 'purchases' => 'Purchases', 'banking' => 'Banking', 'inventory' => 'Inventory', 'journals' => 'Journals', 'payroll' => 'Payroll'];

    private static ?bool $table = null;

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company ?? creatorId());
    }

    /** The modules a journal of this reference type belongs to. */
    public static function modulesFor(?string $referenceType): array
    {
        $type = strtolower(trim((string) $referenceType));
        $modules = [];
        $starts = fn (string ...$prefixes) => (bool) array_filter($prefixes, fn ($p) => str_starts_with($type, $p));
        if ($starts('sales_invoice', 'service_invoice', 'credit_note', 'pos', 'retainer_to_invoice', 'invoice_write_off', 'zoho invoice', 'zoho credit note')) {
            $modules[] = 'sales';
        }
        if ($starts('purchase_invoice', 'debit_note', 'goods_receipt', 'grni', 'expense', 'zoho bill', 'zoho vendor credit', 'zoho expense')) {
            $modules[] = 'purchases';
        }
        if ($starts('customer_payment', 'vendor_payment', 'bank_', 'transfer_fund', 'petty_cash', 'fee_receive', 'customer_deposit', 'finance_loan', 'owner_contribution',
            'credit_note_refund', 'expense_refund', 'zoho customer payment', 'zoho vendor payment', 'zoho transfer', 'zoho owner', 'zoho credit note refund', 'zoho expense refund')
            || str_ends_with($type, '_payment')) {
            $modules[] = 'banking';
        }
        if ($starts('stock_count', 'stock_transfer', 'goods_receipt') || str_ends_with($type, '_cogs')) {
            $modules[] = 'inventory';
        }
        if ($starts('payroll')) {
            $modules[] = 'payroll';
        }

        return $modules ? array_values(array_unique($modules)) : ['journals'];
    }

    /** Throws when $date is on or before the lock date of any of the modules. */
    public function assertOpen(int $company, array $modules, mixed $date, bool $existing = false): void
    {
        if ($date === null || !self::tableReady() || !self::enabled($company)) {
            return;
        }
        $day = CarbonImmutable::parse($date)->toDateString();
        $locks = DB::table('module_locks')->where('company_id', $company)->whereIn('module', $modules)->whereNotNull('locked_through')
            ->where('locked_through', '>=', $day)->get(['module', 'locked_through', 'reason']);
        if ($locks->isEmpty()) {
            return;
        }
        $lock = $locks->first();
        $label = __(self::MODULES[$lock->module] ?? $lock->module);
        throw new PeriodClosedException($existing
            ? __(':module is locked up to :date (:reason), so this cannot be changed.', ['module' => $label, 'date' => substr((string) $lock->locked_through, 0, 10), 'reason' => (string) $lock->reason])
            : __(':module is locked up to :date (:reason). Choose a later date or ask for the module to be unlocked.', ['module' => $label, 'date' => substr((string) $lock->locked_through, 0, 10), 'reason' => (string) $lock->reason]));
    }

    /** Lock state of every module of a company, for the settings page. */
    public function state(int $company): array
    {
        $rows = self::tableReady() ? DB::table('module_locks')->where('company_id', $company)->get()->keyBy('module') : collect();
        $names = DB::table('users')->whereIn('id', $rows->pluck('locked_by')->merge($rows->pluck('unlocked_by'))->filter()->unique())->pluck('name', 'id');

        return collect(self::MODULES)->map(fn ($label, $module) => [
            'module' => $module, 'label' => __($label),
            'locked_through' => ($r = $rows->get($module)) && $r->locked_through ? substr((string) $r->locked_through, 0, 10) : null,
            'reason' => $r->reason ?? null, 'locked_by' => isset($r->locked_by) ? ($names[$r->locked_by] ?? null) : null, 'locked_at' => $r->locked_at ?? null,
            'unlock_reason' => $r->unlock_reason ?? null, 'unlocked_at' => $r->unlocked_at ?? null,
        ])->values()->all();
    }

    public function lock(int $company, string $module, string $through, string $reason): void
    {
        $this->authorize($company);
        if (!isset(self::MODULES[$module])) {
            throw ValidationException::withMessages(['module' => __('Choose a module.')]);
        }
        DB::transaction(function () use ($company, $module, $through, $reason) {
            $old = DB::table('module_locks')->where('company_id', $company)->where('module', $module)->lockForUpdate()->first();
            DB::table('module_locks')->updateOrInsert(['company_id' => $company, 'module' => $module], [
                'locked_through' => $through, 'reason' => mb_substr($reason, 0, 500), 'locked_by' => Auth::id(), 'locked_at' => now(),
                'unlock_reason' => null, 'unlocked_by' => null, 'unlocked_at' => null, 'updated_at' => now(), 'created_at' => $old->created_at ?? now(),
            ]);
            app(AuditTrail::class)->summary('module_lock', $company, 0, self::MODULES[$module], 'locked', [
                'module' => $module, 'locked_through' => $through, 'previous' => $old->locked_through ?? null, 'reason' => $reason]);
        });
    }

    public function unlock(int $company, string $module, string $reason): void
    {
        $this->authorize($company);
        DB::transaction(function () use ($company, $module, $reason) {
            $old = DB::table('module_locks')->where('company_id', $company)->where('module', $module)->lockForUpdate()->first();
            if (!$old || !$old->locked_through) {
                throw ValidationException::withMessages(['module' => __('This module is not locked.')]);
            }
            DB::table('module_locks')->where('id', $old->id)->update(['locked_through' => null, 'unlock_reason' => mb_substr($reason, 0, 500),
                'unlocked_by' => Auth::id(), 'unlocked_at' => now(), 'updated_at' => now()]);
            app(AuditTrail::class)->summary('module_lock', $company, 0, self::MODULES[$module] ?? $module, 'unlocked', [
                'module' => $module, 'previous' => substr((string) $old->locked_through, 0, 10), 'reason' => $reason]);
        });
    }

    private function authorize(int $company): void
    {
        abort_unless(Auth::user()?->can(self::PERMISSION), 403);
        abort_unless(self::enabled($company), 403, __('Module locks are switched off for this company.'));
    }

    private static function tableReady(): bool
    {
        return self::$table ??= Schema::hasTable('module_locks');
    }
}
