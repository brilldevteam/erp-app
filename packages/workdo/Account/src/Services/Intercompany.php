<?php

namespace Workdo\Account\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Finance phase 2 E2a (PROVISIONAL, Shakir #9): intercompany tags (plan 14.8).
 * - A tag is data only, so a company may tag a contact or a manual line with any company that has an active group
 *   reporting grant with it in either direction. Reading another company's figures is decided elsewhere
 *   (GroupReporting: only with an active grant from that company to this one).
 * - A manual journal line may carry a counterparty only on an account flagged as an intercompany account.
 */
class Intercompany
{
    private static array $columns = [];

    public static function columnReady(string $table): bool
    {
        return self::$columns[$table] ??= Schema::hasColumn($table, 'counterparty_company_id');
    }

    /** The group company a customer or vendor contact stands for, or null. */
    public static function contactTag(string $side, int $userId, int $company): ?int
    {
        if ($userId <= 0 || !Schema::hasColumn($side === 'customer' ? 'customers' : 'vendors', 'group_company_id')) {
            return null;
        }
        $id = DB::table($side === 'customer' ? 'customers' : 'vendors')->where('user_id', $userId)->where('created_by', $company)->value('group_company_id');

        return $id ? (int) $id : null;
    }

    /** Companies this company may tag: those with an active grant either way. [id => name] */
    public static function taggable(int $company): array
    {
        if (!Schema::hasTable('group_reporting_grants')) {
            return [];
        }
        $active = DB::table('group_reporting_grants')->whereNull('revoked_at');
        $ids = (clone $active)->where('grantee_company_id', $company)->pluck('created_by')
            ->merge((clone $active)->where('created_by', $company)->pluck('grantee_company_id'))
            ->map(fn ($id) => (int) $id)->reject(fn ($id) => $id === $company)->unique()->all();

        return DB::table('users')->where('type', 'company')->whereIn('id', $ids ?: [0])->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    /** Validates a counterparty entered on a manual journal line; null when none was entered. */
    public static function forEnteredLine(int $accountId, $companyId, string $field): ?int
    {
        if ($companyId === null || $companyId === '' || (int) $companyId === 0) {
            return null;
        }
        if (!Schema::hasColumn('journal_entry_items', 'counterparty_company_id')) {
            throw ValidationException::withMessages([$field => __('Intercompany lines are not available.')]);
        }
        $company = (int) creatorId();
        $flagged = DB::table('chart_of_accounts')->where('id', $accountId)->where('created_by', $company)->where('is_intercompany', true)->exists();
        if (!$flagged) {
            throw ValidationException::withMessages([$field => __('A group company can only be set on an account marked as an intercompany account.')]);
        }
        if (!isset(self::taggable($company)[(int) $companyId])) {
            throw ValidationException::withMessages([$field => __('The selected group company is not linked to this company.')]);
        }

        return (int) $companyId;
    }
}
