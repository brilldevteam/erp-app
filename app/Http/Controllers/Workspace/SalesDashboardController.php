<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Services\Workspace\WorkspaceInsights;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Sales app dashboard: what was invoiced, who owes money, and what is overdue. */
class SalesDashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->canAny(['manage-sales-invoices', 'manage-quotations']), 403);

        return Inertia::render('workspace/app-dashboard', [
            'app' => ['title' => 'Sales', 'subtitle' => 'Quotations, invoices and customer payments at a glance.'],
            'dashboard' => WorkspaceInsights::for($user)->sales(),
        ]);
    }
}
