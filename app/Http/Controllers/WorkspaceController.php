<?php

namespace App\Http\Controllers;

use App\Services\Workspace\WorkspaceDefault;
use App\Services\Workspace\WorkspaceInsights;
use Illuminate\Http\RedirectResponse;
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
    public function index(Request $request): Response|RedirectResponse
    {
        if (\App\Services\Onboarding\Onboarding::isPending($request->user())) {
            return redirect()->route('onboarding.show');
        }

        $insights = WorkspaceInsights::for($request->user());

        return Inertia::render('workspace/home', [
            'attention' => $insights->attention(),
            'figures' => $insights->figures(),
        ]);
    }

    /**
     * Company admin: choose the menu people see when they have not chosen one for themselves.
     * Only the company of the signed-in user is changed, and only a company admin (edit-system-settings) may do it.
     */
    public function updateDefault(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(WorkspaceDefault::canManage($user), 403);

        $data = $request->validate(['mode' => ['required', 'string', 'in:' . implode(',', WorkspaceDefault::MODES)]]);
        WorkspaceDefault::set($user, $data['mode']);

        return back()->with('success', $data['mode'] === 'workspace'
            ? __('Your company now opens the workspace menu by default.')
            : __('Your company now opens the classic menu by default.'));
    }
}
