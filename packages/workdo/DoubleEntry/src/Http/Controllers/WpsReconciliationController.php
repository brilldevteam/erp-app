<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Support\ProvisionalFeatures;
use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\DoubleEntry\Services\WpsReconciliation;

/**
 * Shakir Step 5 stage S7 (PROVISIONAL): the switch of the read-only WPS reconciliation preview. There is no
 * action that makes a WPS file, changes payroll or posts a payment.
 */
class WpsReconciliationController extends Controller
{
    public function index()
    {
        abort_unless(Auth::user()->can('manage-wps-preview'), 403);

        return Inertia::render('DoubleEntry/WpsReconciliation/Index', ['enabled' => WpsReconciliation::enabled()]);
    }

    public function toggle(Request $request)
    {
        abort_unless(Auth::user()->can('manage-wps-preview'), 403);
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $old = WpsReconciliation::enabled($company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(WpsReconciliation::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'WPS preview', 'changed', [WpsReconciliation::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('The WPS reconciliation preview is switched on.') : __('The WPS reconciliation preview is switched off.'));
    }
}
