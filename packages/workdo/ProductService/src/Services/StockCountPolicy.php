<?php

namespace Workdo\ProductService\Services;

use App\Support\ProvisionalFeatures;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\ChartOfAccount;

/**
 * Company switches and accounts for stock counts (Shakir Part C stage C4, PROVISIONAL).
 * Every switch is off unless the company's setting is exactly 'on', so live companies are unchanged.
 */
class StockCountPolicy
{
    public const ENABLED = 'stock_counts_enabled';
    public const POSTING = 'stock_counts_posting';
    public const VALUATION = 'stock_count_valuation';
    public const INVENTORY_ACCOUNT = 'stock_count_inventory_account_id';
    public const GAIN_ACCOUNT = 'stock_count_gain_account_id';
    public const LOSS_ACCOUNT = 'stock_count_loss_account_id';
    /** D4b: a user who submitted a count cannot approve it. Default: on when count journals post. */
    public const SEPARATE_APPROVER = 'stock_count_separate_approver';

    /** Cost used to value a difference. Neither is a claim about the company's valuation policy. */
    public const METHODS = [
        'purchase_price' => 'Product purchase price',
        'last_bill_price' => 'Last posted bill price',
    ];

    public static function enabled(?int $companyId = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $companyId ?? creatorId());
    }

    /** Approval posts a gain/loss journal only when both switches are on. */
    public static function posting(?int $companyId = null): bool
    {
        $companyId ??= creatorId();

        return self::enabled($companyId) && ProvisionalFeatures::on(self::POSTING, $companyId);
    }

    public static function separateApprover(?int $companyId = null): bool
    {
        $companyId ??= creatorId();
        $value = company_setting(self::SEPARATE_APPROVER, $companyId);

        return $value === null || $value === '' ? self::posting($companyId) : $value === 'on';
    }

    public static function valuation(?int $companyId = null): string
    {
        $method = company_setting(self::VALUATION, $companyId ?? creatorId());

        return array_key_exists((string) $method, self::METHODS) ? $method : 'purchase_price';
    }

    /** @return array{inventory: int, gain: int, loss: int} */
    public static function accounts(int $companyId): array
    {
        $accounts = [];
        foreach (['inventory' => self::INVENTORY_ACCOUNT, 'gain' => self::GAIN_ACCOUNT, 'loss' => self::LOSS_ACCOUNT] as $key => $setting) {
            $id = (int) company_setting($setting, $companyId);
            if (!$id || !ChartOfAccount::whereKey($id)->where('created_by', $companyId)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['accounts' => __('Choose the inventory, count gain and count loss accounts in Stock count settings before approving.')]);
            }
            // D4b: inventory must be an asset, the loss an expense, the gain income or an expense (contra) account; never COGS by default.
            $category = (string) \Illuminate\Support\Facades\DB::table('chart_of_accounts as coa')->leftJoin('account_types as t', 't.id', '=', 'coa.account_type_id')
                ->leftJoin('account_categories as c', 'c.id', '=', 't.category_id')->where('coa.id', $id)->value('c.type');
            $allowed = ['inventory' => ['assets'], 'gain' => ['revenue', 'expenses'], 'loss' => ['expenses']][$key];
            if (!in_array($category, $allowed, true)) {
                throw ValidationException::withMessages(['accounts' => __('The :kind account in Stock count settings has the wrong type: inventory must be an asset, the loss an expense, the gain income or expense.', ['kind' => __(ucfirst($key))])]);
            }
            $accounts[$key] = $id;
        }

        return $accounts;
    }

    /** The account bills use for stock lines without an account (1200 Inventory). */
    public static function billInventoryAccountId(int $companyId): ?int
    {
        $id = ChartOfAccount::where('created_by', $companyId)->where('account_code', '1200')->value('id');

        return $id ? (int) $id : null;
    }
}
