<?php

namespace Workdo\Assets\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Workdo\Assets\Http\Requests\DisposeAssetRequest;
use Workdo\Assets\Models\Asset;
use Workdo\Assets\Services\AssetDisposalService;

/** Sell or scrap an asset, and undo it. */
class AssetDisposalController extends Controller
{
    public function __construct(private readonly AssetDisposalService $disposals)
    {
    }

    public function store(DisposeAssetRequest $request, Asset $asset)
    {
        $this->authorizeAsset($asset, 'dispose-assets');
        $this->disposals->dispose($asset, $request->validated());

        return back()->with('success', __('The asset has been disposed. Post the gain or loss journal from the Asset Disposals report.'));
    }

    public function destroy(Asset $asset)
    {
        $this->authorizeAsset($asset, 'undo-asset-disposal');
        $this->disposals->undo($asset);

        return back()->with('success', __('The disposal has been undone. The asset is back in use.'));
    }

    private function authorizeAsset(Asset $asset, string $permission): void
    {
        abort_unless($asset->created_by == creatorId(), 404);
        abort_unless(Auth::user()->can($permission), 403);
        // Someone limited to their own assets can only dispose those.
        abort_unless(Auth::user()->can('manage-any-assets') || $asset->creator_id == Auth::id(), 403);
    }
}
