<?php

namespace Workdo\Account\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Workdo\Account\Services\PartyPortalAccountService;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Account\Models\Customer;
use Workdo\Account\Http\Requests\StoreCustomerRequest;
use Workdo\Account\Http\Requests\UpdateCustomerRequest;
use Workdo\Account\Events\CreateCustomer;
use Workdo\Account\Events\UpdateCustomer;
use Workdo\Account\Events\DestroyCustomer;
use Workdo\Account\Services\PartyAttachmentService;
use Workdo\Account\Services\CustomerWorkspaceService;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request, CustomerWorkspaceService $workspace)
    {
        if(Auth::user()->can('manage-customers')){
            $customers = $workspace->directory($request, creatorId());

            return Inertia::render('Account/Customers/Index', [
                'customers' => $customers,
                'filters' => $request->only(['search', 'view', 'sort', 'direction', 'currency', 'portal', 'activity_from']),
                'editCustomer' => request('edit') ? Customer::with('user:id,email,preferred_currency_code,is_enable_login,is_disable')->where('created_by', creatorId())->find(request('edit')) : null,
            ]);
        }
        return back()->with('error', __('Permission denied'));
    }

    public function store(StoreCustomerRequest $request, PartyPortalAccountService $portalAccounts, PartyAttachmentService $attachments)
    {
        if(Auth::user()->can('create-customers')){
            $validated = $request->validated();

            $paths = [];
            $customer = new Customer();
            $customer->company_name = $validated['company_name'];
            $customer->contact_person_name = $validated['contact_person_name'];
            $customer->contact_person_email = $validated['contact_person_email'] ?? null;
            $customer->contact_person_mobile = $validated['contact_person_mobile'] ?? null;
            $customer->tax_number = $validated['tax_number'] ?? null;
            $customer->cr_number = $validated['cr_number'] ?? null;
            $customer->customer_group = trim((string) ($validated['customer_group'] ?? '')) ?: null;
            $customer->payment_terms = $validated['payment_terms'] ?? null;
            $customer->billing_address = $validated['billing_address'];
            $customer->shipping_address = $validated['same_as_billing'] ? $validated['billing_address'] : $validated['shipping_address'];
            $customer->same_as_billing = $validated['same_as_billing'] ?? false;
            $customer->notes = $validated['notes'] ?? null;
            $customer->creator_id = Auth::id();
            $customer->created_by = creatorId();
            try {
                $user = null;
                app(AuditTrail::class)->created(function () use ($customer, $validated, $request, $portalAccounts, $attachments, &$paths, &$user) {
                    $user = $portalAccounts->create($customer, 'client', $validated, creatorId(), Auth::id());
                    $user->update(['preferred_currency_code' => strtoupper((string) ($validated['preferred_currency_code'] ?? company_setting('defaultCurrency', creatorId()) ?: 'USD'))]);
                    $customer->save();
                    $attachments->store($customer, $request->file('attachments', []), $paths);
                    CreateCustomer::dispatch($request, $customer);

                    return $customer;
                });
            } catch (\Throwable $e) {
                $attachments->cleanup($paths);
                throw $e;
            }

            $portalAccounts->sendAccessNotifications($user, $validated['password'] ?? null);

            if (in_array($request->query('return_to'), ['quotation', 'current'], true)) {
                return back()->with('success', __('The customer has been created successfully.'))->with('createdCustomerUserId', $customer->user_id);
            }

            return redirect()->route('account.customers.index')->with('success', __('The customer has been created successfully.'));
        }
        return redirect()->route('account.customers.index')->with('error', __('Permission denied'));
    }

    public function update(UpdateCustomerRequest $request, Customer $customer, PartyPortalAccountService $portalAccounts, PartyAttachmentService $attachments)
    {
        if(Auth::user()->can('edit-customers')){
            $validated = $request->validated();

            $customer->company_name = $validated['company_name'];
            $customer->contact_person_name = $validated['contact_person_name'];
            $customer->contact_person_email = $validated['contact_person_email'] ?? null;
            $customer->contact_person_mobile = $validated['contact_person_mobile'] ?? null;
            $customer->tax_number = $validated['tax_number'] ?? null;
            $customer->cr_number = $validated['cr_number'] ?? null;
            $customer->customer_group = trim((string) ($validated['customer_group'] ?? '')) ?: null;
            $customer->payment_terms = $validated['payment_terms'] ?? null;
            $customer->billing_address = $validated['billing_address'];
            $customer->shipping_address = $validated['same_as_billing'] ? $validated['billing_address'] : ($validated['shipping_address'] ?? null);
            $customer->same_as_billing = $validated['same_as_billing'] ?? false;
            $customer->notes = $validated['notes'] ?? null;
            $wasEnabled = (bool) $customer->user?->is_enable_login;
            $paths = [];
            try {
                $user = app(AuditTrail::class)->record($customer, 'changed', function () use ($customer, $validated, $request, $portalAccounts, $attachments, &$paths) {
                    $user = $portalAccounts->sync($customer, 'client', $validated, creatorId(), Auth::id());
                    $user->update(['preferred_currency_code' => strtoupper((string) ($validated['preferred_currency_code'] ?? company_setting('defaultCurrency', creatorId()) ?: 'USD'))]);
                    $customer->save();
                    $attachments->store($customer, $request->file('attachments', []), $paths);
                    UpdateCustomer::dispatch($request, $customer);

                    return $user;
                });
            } catch (\Throwable $e) {
                $attachments->cleanup($paths);
                throw $e;
            }

            $portalAccounts->sendAccessNotifications($user, $validated['password'] ?? null, $wasEnabled);

            return back()->with('success', __('The customer details are updated successfully.'));
        }
        return back()->with('error', __('Permission denied'));
    }

    public function destroy(Customer $customer, PartyPortalAccountService $portalAccounts)
    {
        if(Auth::user()->can('delete-customers')){
            app(AuditTrail::class)->record($customer, 'deleted', function () use ($customer, $portalAccounts) {
                $portalAccounts->disable($customer);
                DestroyCustomer::dispatch($customer);
                $customer->delete();
            });
            return back()->with('success', __('The customer has been deleted.'));
        }
        return back()->with('error', __('Permission denied'));
    }
}
