<?php

namespace Workdo\Account\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Workdo\Account\Services\PartyPortalAccountService;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Account\Models\Vendor;
use Workdo\Account\Http\Requests\StoreVendorRequest;
use Workdo\Account\Http\Requests\UpdateVendorRequest;
use Workdo\Account\Events\CreateVendor;
use Workdo\Account\Events\UpdateVendor;
use Workdo\Account\Events\DestroyVendor;
use Illuminate\Support\Facades\Schema;
use Workdo\Account\Services\PartyAttachmentService;
use Workdo\Account\Services\VendorDirectoryService;
use Illuminate\Http\Request;

class VendorController extends Controller
{
    public function index(Request $request, VendorDirectoryService $directory)
    {
        if(Auth::user()->can('manage-vendors')){
            return Inertia::render('Account/Vendors/Index', [
                'vendors' => $directory->directory($request, creatorId()),
                'summary' => $directory->summary(creatorId()),
                'filters' => $request->only(['search', 'view', 'sort', 'direction', 'currency', 'portal', 'activity_from']),
                'editVendor' => request('edit') ? Vendor::with('user:id,email,preferred_currency_code,is_enable_login,is_disable')->where('created_by', creatorId())->find(request('edit')) : null,
                'openCreate' => request()->boolean('create'),
                'returnTo' => request('return_to') === 'project.contractors.index' ? request('return_to') : null,
            ]);
        }
        return back()->with('error', __('Permission denied'));
    }



    public function store(StoreVendorRequest $request, PartyPortalAccountService $portalAccounts, PartyAttachmentService $attachments)
    {
        if(Auth::user()->can('create-vendors')){
            $validated = $request->validated();

            $paths = [];
            $vendor = new Vendor();
            $vendor->company_name = $validated['company_name'];
            $vendor->contact_person_name = $validated['contact_person_name'];
            $vendor->contact_person_email = $validated['contact_person_email'] ?? null;
            $vendor->contact_person_mobile = $validated['contact_person_mobile'] ?? null;
            $vendor->tax_number = $validated['tax_number'] ?? null;
            $vendor->cr_number = $validated['cr_number'] ?? null;
            $vendor->payment_terms = $validated['payment_terms'] ?? null;
            $vendor->billing_address = $validated['billing_address'];
            $vendor->shipping_address = $validated['same_as_billing'] ? $validated['billing_address'] : $validated['shipping_address'];
            $vendor->same_as_billing = $validated['same_as_billing'] ?? false;
            $vendor->notes = $validated['notes'] ?? null;
            $vendor->creator_id = Auth::id();
            $vendor->created_by = creatorId();
            try {
                $user = null;
                app(AuditTrail::class)->created(function () use ($vendor, $validated, $request, $portalAccounts, $attachments, &$paths, &$user) {
                    $user = $portalAccounts->create($vendor, 'vendor', $validated, creatorId(), Auth::id());
                    $user->update(['preferred_currency_code' => strtoupper((string) ($validated['preferred_currency_code'] ?? company_setting('defaultCurrency', creatorId()) ?: 'USD'))]);
                    $vendor->save();
                    $attachments->store($vendor, $request->file('attachments', []), $paths);
                    CreateVendor::dispatch($request, $vendor);

                    return $vendor;
                });
            } catch (\Throwable $e) {
                $attachments->cleanup($paths);
                throw $e;
            }

            $portalAccounts->sendAccessNotifications($user, $validated['password'] ?? null);

            if (($validated['return_to'] ?? null) === 'current') {
                return back()->with('success', __('The vendor has been created successfully.'))->with('createdVendorUserId', $vendor->user_id);
            }

            $redirectRoute = ($validated['return_to'] ?? null) === 'project.contractors.index'
                ? 'project.contractors.index'
                : 'account.vendors.index';

            return redirect()->route($redirectRoute)->with('success', __('The vendor has been created successfully.'));
        }
        return redirect()->route('account.vendors.index')->with('error', __('Permission denied'));
    }

    public function update(UpdateVendorRequest $request, Vendor $vendor, PartyPortalAccountService $portalAccounts, PartyAttachmentService $attachments)
    {
        if(Auth::user()->can('edit-vendors')){
            $validated = $request->validated();

            $vendor->company_name = $validated['company_name'];
            $vendor->contact_person_name = $validated['contact_person_name'];
            $vendor->contact_person_email = $validated['contact_person_email'] ?? null;
            $vendor->contact_person_mobile = $validated['contact_person_mobile'] ?? null;
            $vendor->tax_number = $validated['tax_number'] ?? null;
            $vendor->cr_number = $validated['cr_number'] ?? null;
            $vendor->payment_terms = $validated['payment_terms'] ?? null;
            $vendor->billing_address = $validated['billing_address'];
            $vendor->shipping_address = $validated['same_as_billing'] ? $validated['billing_address'] : $validated['shipping_address'];
            $vendor->same_as_billing = $validated['same_as_billing'] ?? false;
            $vendor->notes = $validated['notes'] ?? null;
            // D1b: only a user who may grant the exception can change it; others keep the saved value.
            if (array_key_exists('allow_bill_before_receipt', $validated) && Auth::user()->can('allow-bill-before-receipt')
                && \Illuminate\Support\Facades\Schema::hasColumn('vendors', 'allow_bill_before_receipt')) {
                $vendor->allow_bill_before_receipt = (bool) $validated['allow_bill_before_receipt'];
            }
            $wasEnabled = (bool) $vendor->user?->is_enable_login;
            $paths = [];
            try {
                $user = app(AuditTrail::class)->record($vendor, 'changed', function () use ($vendor, $validated, $request, $portalAccounts, $attachments, &$paths) {
                    $user = $portalAccounts->sync($vendor, 'vendor', $validated, creatorId(), Auth::id());
                    $user->update(['preferred_currency_code' => strtoupper((string) ($validated['preferred_currency_code'] ?? company_setting('defaultCurrency', creatorId()) ?: 'USD'))]);
                    $vendor->save();
                    $attachments->store($vendor, $request->file('attachments', []), $paths);
                    UpdateVendor::dispatch($request, $vendor);

                    return $user;
                });
            } catch (\Throwable $e) {
                $attachments->cleanup($paths);
                throw $e;
            }

            $portalAccounts->sendAccessNotifications($user, $validated['password'] ?? null, $wasEnabled);

            return back()->with('success', __('The vendor details are updated successfully.'));
        }
        return back()->with('error', __('Permission denied'));
    }

    public function destroy(Vendor $vendor, PartyPortalAccountService $portalAccounts)
    {
        if(Auth::user()->can('delete-vendors')){
            if (Schema::hasTable('project_contracts') && $vendor->projectContracts()->exists()) {
                return back()->with('error', __('This vendor cannot be deleted because project contracts are linked to it.'));
            }
            app(AuditTrail::class)->record($vendor, 'deleted', function () use ($vendor, $portalAccounts) {
                $portalAccounts->disable($vendor);
                DestroyVendor::dispatch($vendor);
                $vendor->delete();
            });
            return back()->with('success', __('The vendor has been deleted.'));
        }
        return back()->with('error', __('Permission denied'));
    }
}
