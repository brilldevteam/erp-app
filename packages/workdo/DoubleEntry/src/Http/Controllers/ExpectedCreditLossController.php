<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Support\ProvisionalFeatures;
use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\DoubleEntry\Services\ExpectedCreditLoss;

/**
 * Shakir Step 5 stage S4 (PROVISIONAL): the switch and loss rates of the expected credit loss preview.
 * There is no action that posts a journal.
 */
class ExpectedCreditLossController extends Controller
{
    public function index()
    {
        $this->authorizeManage();
        $company = creatorId();

        return Inertia::render('DoubleEntry/ExpectedCreditLoss/Index', [
            'enabled' => ExpectedCreditLoss::enabled($company),
            'buckets' => collect(ExpectedCreditLoss::bucketLabels())->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'rates' => ExpectedCreditLoss::rates($company),
        ]);
    }

    public function toggle(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $old = ExpectedCreditLoss::enabled($company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(ExpectedCreditLoss::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Expected credit loss preview', 'changed', [ExpectedCreditLoss::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('The expected credit loss preview is switched on.') : __('The expected credit loss preview is switched off.'));
    }

    /** Loss rates in percent, 0 to 100; an empty value means "not set" (Unknown in the preview), never 0. */
    public function saveRates(Request $request)
    {
        $this->authorizeManage(true);
        $company = creatorId();
        $rules = [];
        foreach (ExpectedCreditLoss::BUCKETS as $bucket) {
            $rules["rates.{$bucket}"] = 'nullable|numeric|min:0|max:100|decimal:0,4';
        }
        $data = $request->validate($rules, [], collect(ExpectedCreditLoss::bucketLabels())->mapWithKeys(fn ($label, $key) => ["rates.{$key}" => $label])->all());
        $old = ExpectedCreditLoss::rates($company);
        $values = [];
        foreach (ExpectedCreditLoss::BUCKETS as $bucket) {
            $value = $data['rates'][$bucket] ?? null;
            $values[ExpectedCreditLoss::RATE_PREFIX.$bucket] = $value === null || $value === '' ? '' : rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.');
        }
        DB::transaction(function () use ($values, $company, $old) {
            foreach ($values as $key => $value) {
                setSetting($key, $value, $company);
            }
            $before = collect($old)->mapWithKeys(fn ($v, $b) => [ExpectedCreditLoss::RATE_PREFIX.$b => $v === null ? '' : rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.')])->all();
            if ($before !== $values) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Expected credit loss rates', 'changed', $values);
            }
        });

        return back()->with('success', __('Loss rates saved. Nothing is posted.'));
    }

    /** Changes also need the switch on, so nothing is edited by accident while the feature is off. */
    private function authorizeManage(bool $change = false): void
    {
        abort_unless(Auth::user()->can('manage-ecl-preview'), 403);
        if ($change && !ExpectedCreditLoss::enabled()) {
            abort(403, __('The expected credit loss preview is switched off for this company.'));
        }
    }
}
