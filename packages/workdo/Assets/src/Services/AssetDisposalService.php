<?php

namespace Workdo\Assets\Services;

use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Assets\Models\Asset;
use Workdo\Assets\Models\AssetDisposal;

/**
 * Takes an asset out of use (sold or scrapped) and puts it back when that was a mistake.
 * Nothing is posted to the ledger here: the gain or loss is shown in the Asset Disposals report for
 * the accounts team to post.
 */
class AssetDisposalService
{
    public function dispose(Asset $asset, array $data): AssetDisposal
    {
        return app(AuditTrail::class)->created(function () use ($asset, $data) {
            // Locked, so two people cannot dispose the same asset, and an assignment cannot slip in between.
            $asset = Asset::where('created_by', creatorId())->lockForUpdate()->findOrFail($asset->id);

            if (self::isDisposed($asset->id)) {
                throw ValidationException::withMessages(['disposal_date' => __('This asset is already disposed.')]);
            }
            if ($asset->assignments()->whereNull('returned_date')->whereIn('status', ['active', 'overdue'])->exists()) {
                throw ValidationException::withMessages(['disposal_date' => __('This asset is assigned to someone. Return it first, then dispose it.')]);
            }
            if ($asset->purchase_date && $data['disposal_date'] < $asset->purchase_date->toDateString()) {
                throw ValidationException::withMessages(['disposal_date' => __('The disposal date cannot be before the purchase date.')]);
            }

            return AssetDisposal::create([
                'asset_id' => $asset->id,
                'active_asset_id' => $asset->id,
                'disposal_date' => $data['disposal_date'],
                'disposal_type' => $data['disposal_type'],
                'proceeds' => $data['disposal_type'] === 'sold' ? $data['proceeds'] : 0,
                'reason' => $data['reason'],
                'creator_id' => Auth::id(),
                'created_by' => creatorId(),
            ]);
        });
    }

    public function undo(Asset $asset): void
    {
        DB::transaction(function () use ($asset) {
            $disposal = AssetDisposal::where('created_by', creatorId())->where('active_asset_id', $asset->id)->lockForUpdate()->first();
            if (!$disposal) {
                throw ValidationException::withMessages(['disposal' => __('This asset is not disposed.')]);
            }
            app(AuditTrail::class)->record($disposal, 'undone', fn () => $disposal->update(['active_asset_id' => null, 'voided_at' => now(), 'voided_by' => Auth::id()]));
        });
    }

    public static function isDisposed(int $assetId): bool
    {
        return AssetDisposal::where('active_asset_id', $assetId)->exists();
    }

    /** The message shown when a change is tried on a disposed asset; null when the asset is in use. */
    public static function blockMessage(int $assetId): ?string
    {
        return self::isDisposed($assetId) ? __('This asset is disposed. Undo the disposal first.') : null;
    }

    /** @return array<int,string> asset id => date of its active disposal, for this company */
    public static function dates(): array
    {
        return AssetDisposal::where('created_by', creatorId())->whereNotNull('active_asset_id')
            ->get(['active_asset_id', 'disposal_date'])
            ->mapWithKeys(fn ($disposal) => [(int) $disposal->active_asset_id => $disposal->disposal_date->toDateString()])
            ->all();
    }
}
