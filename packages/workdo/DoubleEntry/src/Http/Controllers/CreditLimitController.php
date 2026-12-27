<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Support\ProvisionalFeatures;
use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\Account\Models\Customer;
use Workdo\DoubleEntry\Services\CreditLimitPreview;

/**
 * Shakir Step 5 stage S8 (PROVISIONAL): the switch of the credit limit preview, and the customer credit limits.
 * A limit is changed only with "edit-customer-credit-limits" and only while the switch is on; each change is in
 * the customer's audit history. Nothing warns, blocks a sale, changes an invoice or posts a journal.
 */
class CreditLimitController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Auth::user()->can('manage-credit-limit-preview'), 403);
        $company = creatorId();
        $access = CreditLimitPreview::customerAccess();
        $search = trim((string) $request->query('search', ''));
        $customers = $access === null ? null : Customer::where('created_by', $company)
            ->when($access === 'own', fn ($q) => $q->where('creator_id', Auth::id()))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('company_name', 'like', "%{$search}%")->orWhere('customer_code', 'like', "%{$search}%")))
            ->orderBy('company_name')->orderBy('id')
            ->paginate(25, ['id', 'customer_code', 'company_name', 'credit_limit'])->withQueryString();

        return Inertia::render('DoubleEntry/CreditLimits/Index', [
            'enabled' => CreditLimitPreview::enabled($company),
            'checkEnabled' => \Workdo\DoubleEntry\Services\CreditLimitControl::enabled($company),
            'restrict' => \Workdo\DoubleEntry\Services\CreditLimitControl::restrict($company),
            'canEdit' => Auth::user()->can('edit-customer-credit-limits'),
            'customers' => $customers,
            'search' => $search,
            'baseCurrency' => strtoupper((string) (company_setting('defaultCurrency', $company) ?: 'QAR')),
        ]);
    }

    public function toggle(Request $request)
    {
        abort_unless(Auth::user()->can('manage-credit-limit-preview'), 403);
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $old = CreditLimitPreview::enabled($company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(CreditLimitPreview::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Credit limit preview', 'changed', [CreditLimitPreview::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('The credit limit preview is switched on.') : __('The credit limit preview is switched off.'));
    }

    /** Finance phase 2 D2a (PROVISIONAL): the invoice credit limit check (warn) and its optional restrict mode. */
    public function control(Request $request)
    {
        abort_unless(Auth::user()->can('manage-credit-limit-preview'), 403);
        $data = $request->validate(['check' => 'required|boolean', 'restrict' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['check']);
        $company = creatorId();
        $values = [\Workdo\DoubleEntry\Services\CreditLimitControl::ENABLED => $data['check'] ? 'on' : 'off',
            \Workdo\DoubleEntry\Services\CreditLimitControl::RESTRICT => $data['check'] && $data['restrict'] ? 'on' : 'off'];
        DB::transaction(function () use ($values, $company) {
            foreach ($values as $key => $value) {
                setSetting($key, $value, $company);
            }
            app(AuditTrail::class)->summary('setting', $company, 0, 'Credit limit check', 'changed', $values);
        });

        return back()->with('success', __('Credit limit check saved.'));
    }

    /** Set or clear one customer's limit. Empty clears it ("not set"); 0 is kept as a limit of zero. */
    public function update(Request $request, Customer $customer)
    {
        $user = Auth::user();
        abort_unless($user->can('edit-customer-credit-limits') && $user->can('manage-credit-limit-preview'), 403);
        abort_unless((int) $customer->created_by === (int) creatorId(), 404);
        abort_unless(CreditLimitPreview::customerAccess() === 'any' || (CreditLimitPreview::customerAccess() === 'own' && (int) $customer->creator_id === (int) $user->id), 403);
        abort_unless(CreditLimitPreview::enabled(), 403, __('The credit limit preview is switched off for this company.'));
        $data = $request->validate(['credit_limit' => 'nullable|numeric|min:0|max:9999999999999.99|decimal:0,2'], [], ['credit_limit' => __('Credit Limit')]);
        $value = ($data['credit_limit'] ?? null) === null || $data['credit_limit'] === '' ? null : round((float) $data['credit_limit'], 2);

        $old = $customer->credit_limit === null ? null : round((float) $customer->credit_limit, 2);
        if ($old !== $value) {
            app(AuditTrail::class)->record($customer, 'changed', function () use ($customer, $value) {
                $customer->credit_limit = $value;
                $customer->save();
            });
        }

        return back()->with('success', $value === null ? __('Credit limit cleared: not set.') : __('Credit limit saved. Nothing is blocked or posted.'));
    }
}
