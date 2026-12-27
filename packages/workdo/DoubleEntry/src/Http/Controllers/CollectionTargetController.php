<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\Account\Models\Customer;
use Workdo\DoubleEntry\Models\CollectionTarget;
use Workdo\DoubleEntry\Services\Collectors;

/**
 * Finance phase 2, stage C4 (Shakir #25): a Responsible user per customer (Odoo) and monthly collection targets
 * per responsible user. The Collections report compares cash collected with these targets. Nothing is posted.
 */
class CollectionTargetController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Auth::user()->can('manage-collection-targets'), 403);
        $company = (int) creatorId();
        $search = trim((string) $request->query('search', ''));
        $year = (int) ($request->query('year') ?: now()->year);
        $year = max(2000, min(2100, $year));
        $collectors = Collectors::options($company);

        $customers = Customer::where('created_by', $company)
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('company_name', 'like', "%{$search}%")->orWhere('customer_code', 'like', "%{$search}%")))
            ->orderBy('company_name')->orderBy('id')
            ->paginate(25, ['id', 'customer_code', 'company_name', 'responsible_user_id'])->withQueryString();

        $targets = CollectionTarget::where('created_by', $company)->where('month', 'like', $year.'-%')->get(['user_id', 'month', 'amount'])
            ->groupBy('user_id')->map(fn ($rows) => $rows->mapWithKeys(fn ($row) => [$row->month => (string) $row->amount]));

        return Inertia::render('DoubleEntry/CollectionTargets/Index', [
            'customers' => $customers,
            'collectors' => collect($collectors)->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values(),
            'targets' => $targets,
            'year' => $year,
            'search' => $search,
            'baseCurrency' => strtoupper((string) (company_setting('defaultCurrency', $company) ?: 'QAR')),
        ]);
    }

    /** Set or clear a customer's Responsible user. */
    public function responsible(Request $request, Customer $customer)
    {
        abort_unless(Auth::user()->can('manage-collection-targets'), 403);
        abort_unless((int) $customer->created_by === (int) creatorId(), 404);
        $data = $request->validate(['responsible_user_id' => ['nullable', 'integer']]);
        $userId = isset($data['responsible_user_id']) ? (int) $data['responsible_user_id'] : null;
        if (!Collectors::valid($userId)) {
            return back()->withErrors(['responsible_user_id' => __('Choose an active user of this company.')]);
        }
        if ((int) $customer->responsible_user_id !== (int) $userId) {
            app(AuditTrail::class)->record($customer, 'changed', function () use ($customer, $userId) {
                $customer->responsible_user_id = $userId;
                $customer->save();
            });
        }

        return back()->with('success', $userId ? __('Responsible user saved.') : __('Responsible user cleared.'));
    }

    /** Set or clear one user's target for one month. Empty clears it. */
    public function target(Request $request)
    {
        abort_unless(Auth::user()->can('manage-collection-targets'), 403);
        $company = (int) creatorId();
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::in(array_keys(Collectors::options($company)))],
            'month' => ['required', 'date_format:Y-m'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99', 'decimal:0,2'],
        ], ['user_id.in' => __('Choose an active user of this company.')], ['amount' => __('Target')]);

        $existing = CollectionTarget::where('created_by', $company)->where('user_id', $data['user_id'])->where('month', $data['month'])->first();
        $amount = ($data['amount'] ?? null) === null || $data['amount'] === '' ? null : round((float) $data['amount'], 2);
        $audit = app(AuditTrail::class);
        if ($amount === null) {
            if ($existing) {
                $audit->record($existing, 'deleted', fn () => $existing->delete());
            }

            return back()->with('success', __('Target cleared.'));
        }
        if ($existing) {
            if (round((float) $existing->amount, 2) !== $amount) {
                $audit->record($existing, 'changed', function () use ($existing, $amount) {
                    $existing->amount = $amount;
                    $existing->save();
                });
            }
        } else {
            $audit->created(fn () => CollectionTarget::create(['created_by' => $company, 'user_id' => $data['user_id'], 'month' => $data['month'], 'amount' => $amount]));
        }

        return back()->with('success', __('Target saved.'));
    }
}
