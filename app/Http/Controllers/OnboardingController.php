<?php

namespace App\Http\Controllers;

use App\Services\Industry\Industry;
use App\Services\Onboarding\Onboarding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** First-sign-in setup of a company: who they are, their industry, what they want to use. Company owner only. */
class OnboardingController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        abort_unless(Onboarding::appliesTo($request->user()), 403);
        // One time only: once it is done or skipped (and for every existing customer) the page is gone.
        if (! Onboarding::isPending($request->user())) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('onboarding', Onboarding::page($request->user()));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Onboarding::appliesTo($user), 403);

        $data = $this->validated($request);

        abort_unless(Onboarding::isPending($user), 403);
        Onboarding::save($user, $data);

        return redirect()->route('dashboard')->with('success', __('Your company is set up.'));
    }

    /** Later: the company owner opens the same questions again from Settings to change the industry or the tools. */
    public function edit(Request $request): Response
    {
        abort_unless(Onboarding::appliesTo($request->user()), 403);

        return Inertia::render('onboarding', Onboarding::page($request->user()) + ['mode' => 'edit']);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Onboarding::appliesTo($user), 403);
        Onboarding::save($user, $this->validated($request));

        return redirect()->route('settings.index')->with('success', __('Your industry and tools were updated.'));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'company_country' => ['nullable', 'string', 'max:100'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'tax_number' => ['nullable', 'string', 'max:100'],
            'industry' => ['required', 'string', Rule::in(Industry::keys())],
            'needs' => ['nullable', 'array'],
            'needs.*' => ['string', 'max:50'],
            'staff_size' => ['nullable', Rule::in(Onboarding::STAFF_SIZES)],
            'branches' => ['nullable', Rule::in(Onboarding::BRANCHES)],
        ]);
    }

    /** Skip for now: everything stays on (nothing is switched off) and the wizard is not shown again. */
    public function skip(Request $request): RedirectResponse
    {
        abort_unless(Onboarding::appliesTo($request->user()), 403);
        Onboarding::complete($request->user());

        return redirect()->route('dashboard');
    }
}
