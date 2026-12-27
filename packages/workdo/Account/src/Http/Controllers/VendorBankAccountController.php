<?php

namespace Workdo\Account\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Account\Models\Vendor;
use Workdo\Account\Models\VendorBankAccount;

/**
 * Finance phase 2, stage C2 (Shakir #20): vendor bank details with a trust step and an audit trail.
 * Rules (Odoo "trusted" bank accounts): a new or changed account is untrusted; a user with trust-vendor-bank-accounts
 * who did not enter it trusts it; once trusted its bank, number and IBAN are locked (add a new account to change them);
 * accounts are switched off, never deleted. The payment run shows each vendor's trusted account, masked.
 */
class VendorBankAccountController extends Controller
{
    private const LOCKED = ['bank_name', 'account_number', 'iban', 'swift_code'];

    public function index(Request $request)
    {
        $user = Auth::user();
        abort_unless($user->can('manage-vendor-bank-accounts') || $user->can('trust-vendor-bank-accounts'), 403);
        $search = trim((string) $request->query('search', ''));
        $vendors = Vendor::where('created_by', creatorId())
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('company_name', 'like', "%{$search}%")->orWhere('vendor_code', 'like', "%{$search}%")))
            ->when($request->query('show') === 'untrusted', fn ($q) => $q->whereIn('id', VendorBankAccount::where('created_by', creatorId())->where('is_active', true)->whereNull('trusted_by')->select('vendor_id')))
            ->orderBy('company_name')->orderBy('id')
            ->paginate(20, ['id', 'vendor_code', 'company_name'])->withQueryString();
        $accounts = VendorBankAccount::where('created_by', creatorId())->whereIn('vendor_id', $vendors->pluck('id'))
            ->with(['trustedBy:id,name', 'enteredBy:id,name'])->orderByDesc('is_active')->orderBy('id')->get()->groupBy('vendor_id');
        $canSeeNumbers = $user->can('manage-vendor-bank-accounts');

        $vendors->through(fn ($vendor) => [
            'id' => $vendor->id, 'vendor_code' => $vendor->vendor_code, 'company_name' => $vendor->company_name,
            'accounts' => ($accounts[$vendor->id] ?? collect())->map(fn (VendorBankAccount $a) => [
                'id' => $a->id, 'bank_name' => $a->bank_name, 'account_name' => $a->account_name,
                'account_number' => $canSeeNumbers ? $a->account_number : VendorBankAccount::mask($a->account_number),
                'iban' => $canSeeNumbers ? $a->iban : ($a->iban ? VendorBankAccount::mask($a->iban) : null),
                'swift_code' => $a->swift_code, 'currency_code' => $a->currency_code, 'is_active' => $a->is_active,
                'trusted' => $a->isTrusted(), 'trusted_by' => $a->trustedBy?->name, 'trusted_at' => $a->trusted_at?->toDateTimeString(),
                'entered_by' => $a->enteredBy?->name,
                'can_trust' => $this->trustRefusal($a) === null,
            ])->values(),
        ]);

        return Inertia::render('Account/VendorBankAccounts/Index', [
            'vendors' => $vendors,
            'search' => $search,
            'show' => $request->query('show') === 'untrusted' ? 'untrusted' : 'all',
            'canManage' => $canSeeNumbers,
        ]);
    }

    public function store(Request $request, Vendor $vendor)
    {
        abort_unless(Auth::user()->can('manage-vendor-bank-accounts'), 403);
        abort_unless((int) $vendor->created_by === (int) creatorId(), 404);
        $data = $this->validated($request);
        app(AuditTrail::class)->created(fn () => VendorBankAccount::create($data + [
            'created_by' => creatorId(), 'vendor_id' => $vendor->id, 'is_active' => true, 'entered_by' => Auth::id(),
        ]));

        return back()->with('success', __('Bank account added. It must be trusted by another user before it is used for payments.'));
    }

    public function update(Request $request, VendorBankAccount $account)
    {
        abort_unless(Auth::user()->can('manage-vendor-bank-accounts'), 403);
        abort_unless((int) $account->created_by === (int) creatorId(), 404);
        $data = $this->validated($request);
        if ($account->isTrusted()) {
            foreach (self::LOCKED as $field) {
                if ((string) ($data[$field] ?? '') !== (string) ($account->{$field} ?? '')) {
                    return back()->withErrors(['account_number' => __('A trusted bank account cannot be changed. Switch it off and add the new details as a new account.')]);
                }
            }
        }
        app(AuditTrail::class)->record($account, 'changed', function () use ($account, $data) {
            $account->fill($data);
            if ($account->isDirty()) {
                $account->entered_by = Auth::id();
                $account->save();
            }
        });

        return back()->with('success', __('Bank account saved.'));
    }

    public function trust(VendorBankAccount $account)
    {
        abort_unless((int) $account->created_by === (int) creatorId(), 404);
        $error = app(AuditTrail::class)->record($account, 'approved', function () use ($account) {
            $fresh = VendorBankAccount::lockForUpdate()->findOrFail($account->id);
            if ($reason = $this->trustRefusal($fresh)) {
                return $reason;
            }
            $fresh->trusted_by = Auth::id();
            $fresh->trusted_at = now();
            $fresh->save();

            return null;
        });

        return $error ? back()->with('error', $error) : back()->with('success', __('Bank account trusted.'));
    }

    /** Switch an account off or on again. Switching on again needs a new trust. */
    public function active(Request $request, VendorBankAccount $account)
    {
        abort_unless(Auth::user()->can('manage-vendor-bank-accounts'), 403);
        abort_unless((int) $account->created_by === (int) creatorId(), 404);
        $active = (bool) $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        app(AuditTrail::class)->record($account, 'changed', function () use ($account, $active) {
            if ($account->is_active === $active) {
                return;
            }
            $account->is_active = $active;
            if ($active) {
                $account->trusted_by = null;
                $account->trusted_at = null;
                $account->entered_by = Auth::id();
            }
            $account->save();
        });

        return back()->with('success', $active ? __('Bank account switched on. It must be trusted again.') : __('Bank account switched off.'));
    }

    private function trustRefusal(VendorBankAccount $account): ?string
    {
        $user = Auth::user();
        if (!$user->can('trust-vendor-bank-accounts')) {
            return __('Permission denied');
        }
        if (!$account->is_active) {
            return __('Switch the bank account on before trusting it.');
        }
        if ($account->isTrusted()) {
            return __('This bank account is already trusted.');
        }
        if ((int) $account->entered_by === (int) $user->id) {
            return __('The person who entered or changed bank details cannot trust them.');
        }

        return null;
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'bank_name' => ['required', 'string', 'max:120'],
            'account_name' => ['required', 'string', 'max:120'],
            'account_number' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9 \-]+$/'],
            'iban' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z]{2}[0-9]{2}[A-Za-z0-9 ]+$/'],
            'swift_code' => ['nullable', 'string', 'regex:/^[A-Za-z]{6}[A-Za-z0-9]{2}([A-Za-z0-9]{3})?$/'],
            'currency_code' => ['nullable', 'string', 'size:3'],
        ], [], ['iban' => 'IBAN', 'swift_code' => 'SWIFT']);
        $data['account_number'] = trim(preg_replace('/\s+/', ' ', $data['account_number']));
        $data['iban'] = isset($data['iban']) && $data['iban'] !== '' ? strtoupper(str_replace(' ', '', $data['iban'])) : null;
        $data['swift_code'] = isset($data['swift_code']) && $data['swift_code'] !== '' ? strtoupper($data['swift_code']) : null;
        $data['currency_code'] = isset($data['currency_code']) && $data['currency_code'] !== '' ? strtoupper($data['currency_code']) : null;

        return $data;
    }
}
