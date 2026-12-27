<?php

namespace Workdo\PurchaseOrder\Services;

use App\Support\ProvisionalFeatures;

/**
 * Company switches for Shakir Part C. Every switch is off unless the company's setting is exactly 'on',
 * so a company that never set it (live, today) keeps the old purchase flow.
 */
class GoodsReceiptPolicy
{
    public const ENABLED = 'goods_receipts_enabled';

    public static function enabled(?int $companyId = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $companyId ?? creatorId());
    }
}
