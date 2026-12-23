<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Support\ProvisionalFeatures;
use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\DoubleEntry\Services\GratuityPreview;

/**
 * Shakir Step 5 stage S5 (PROVISIONAL): the switch and formula of the gratuity preview. There is no action
 * that posts a journal, creates a payable or changes payroll.
 */
class GratuityPreviewController extends Controller
{
    public function index()
    {
        $this->authorizeManage();
        $company = creatorId();

        return Inertia::render('DoubleEntry/GratuityPreview/Index', [
            'enabled' => GratuityPreview::enabled($company),
            'formula' => GratuityPreview::formula($company),
            'employmentTypes' => GratuityPreview::employmentTypes($company),
        ]);
    }

    public function toggle(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $old = GratuityPreview::enabled($company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(GratuityPreview::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Gratuity preview', 'changed', [GratuityPreview::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('The gratuity preview is switched on.') : __('The gratuity preview is switched off.'));
    }

    /** The formula. An empty value means "not set": the preview then shows the gratuity as Unknown. */
    public function saveFormula(Request $request)
    {
        $this->authorizeManage(true);
        $company = creatorId();
        $data = $request->validate([
            'days_per_year' => 'nullable|numeric|min:0|max:365|decimal:0,4',
            'divisor' => 'nullable|in:30,365',
            'minimum_years' => 'nullable|numeric|min:0|max:50|decimal:0,4',
            'partial_years' => 'nullable|in:prorate,completed',
            'types' => 'nullable|array',
            'types.*' => ['string', 'max:255', Rule::in(GratuityPreview::employmentTypes($company))],
        ], [], [
            'days_per_year' => __('Gratuity days per year'), 'divisor' => __('Daily rate'), 'minimum_years' => __('Minimum service (years)'),
            'partial_years' => __('Part years'), 'types.*' => __('Employment type'),
        ]);
        $clean = fn ($v) => $v === null || $v === '' ? '' : rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.');
        $values = [
            GratuityPreview::DAYS_PER_YEAR => $clean($data['days_per_year'] ?? null),
            GratuityPreview::DIVISOR => (string) ($data['divisor'] ?? ''),
            GratuityPreview::MINIMUM_YEARS => $clean($data['minimum_years'] ?? null),
            GratuityPreview::PARTIAL_YEARS => (string) ($data['partial_years'] ?? ''),
            GratuityPreview::TYPES => empty($data['types']) ? '' : json_encode(array_values(array_unique($data['types']))),
        ];
        DB::transaction(function () use ($values, $company) {
            $before = [];
            foreach ($values as $key => $value) {
                $before[$key] = (string) company_setting($key, $company);
                setSetting($key, $value, $company);
            }
            if ($before !== $values) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Gratuity formula', 'changed', $values);
            }
        });

        return back()->with('success', __('Gratuity formula saved. Nothing is posted and payroll is not changed.'));
    }

    /** Changes also need the switch on, so nothing is edited by accident while the feature is off. */
    private function authorizeManage(bool $change = false): void
    {
        abort_unless(Auth::user()->can('manage-gratuity-preview'), 403);
        if ($change && !GratuityPreview::enabled()) {
            abort(403, __('The gratuity preview is switched off for this company.'));
        }
    }
}
