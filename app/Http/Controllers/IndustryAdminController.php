<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Industry\Industry;
use App\Services\Industry\IndustryDefaults;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Platform admin: see and set the industry of every company. */
class IndustryAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeAdmin($request);

        $companies = User::where('type', 'company')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'type', 'created_by', 'created_at'])
            ->map(fn (User $company) => [
                'id' => $company->id,
                'name' => $company->name,
                'email' => $company->email,
                'industry' => Industry::keyFor($company),
                'onboarded' => ! \App\Services\Onboarding\Onboarding::isPending($company),
            ]);

        return Inertia::render('industries/index', [
            'companies' => $companies,
            'industries' => collect(config('industries.profiles'))->map(fn ($p, $key) => ['key' => $key, 'name' => $p['name']])->values(),
        ]);
    }

    public function update(Request $request, User $company): RedirectResponse
    {
        $this->authorizeAdmin($request);
        abort_unless($company->type === 'company', 404);
        $data = $request->validate(['industry' => ['required', 'string', Rule::in(Industry::keys())]]);

        Industry::set($company, $data['industry']);
        // The old industry's ticked tools mean nothing for the new one: start from "everything on" again.
        setSetting(Industry::NEEDS_KEY, '', $company->id, false);
        IndustryDefaults::apply($company, $data['industry']);

        return back()->with('success', __('Industry updated.'));
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->type === 'superadmin', 403);
    }
}
