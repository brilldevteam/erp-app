<?php

namespace Workdo\ProductService\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\Workspace\WorkspaceInsights;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Inventory app dashboard: items in stock, what ran out, stock value and the latest movements. */
class InventoryDashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->canAny(['manage-stock', 'manage-products']), 403);

        return Inertia::render('workspace/app-dashboard', [
            'app' => ['title' => 'Inventory', 'subtitle' => 'Stock levels, stock value and recent movements.'],
            'dashboard' => WorkspaceInsights::for($user)->inventory(),
        ]);
    }
}
