<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Services\Workspace\WorkspaceInsights;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Purchases app dashboard: what is owed to vendors, bills past due, and orders waiting. */
class PurchasesDashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->canAny(['manage-purchase-invoices', 'manage-purchase-orders']), 403);

        return Inertia::render('workspace/app-dashboard', [
            'app' => ['title' => 'Purchases', 'subtitle' => 'Bills, orders and vendor payments at a glance.'],
            'dashboard' => WorkspaceInsights::for($user)->purchases(),
        ]);
    }
}
