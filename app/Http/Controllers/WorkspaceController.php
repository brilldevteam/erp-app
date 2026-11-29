<?php

namespace App\Http\Controllers;

use App\Services\Workspace\WorkspaceInsights;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    /**
     * Home of the workspace navigation. The apps and pages are built in the browser from the same permission-filtered
     * menu the sidebar uses. The live numbers (what needs attention, key figures) come from WorkspaceInsights, which only
     * returns figures for the user's own company that the user has the permission to open.
     */
    public function index(Request $request): Response
    {
        $insights = WorkspaceInsights::for($request->user());

        return Inertia::render('workspace/home', [
            'attention' => $insights->attention(),
            'figures' => $insights->figures(),
        ]);
    }
}
