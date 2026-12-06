<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\AddOn;
use App\Models\Order;
use App\Classes\Module;
use App\Http\Requests\StorePlanRequest;
use App\Http\Requests\UpdatePlanRequest;
use App\Http\Requests\UpdateModulePriceRequest;
use App\Http\Requests\ApplyCouponRequest;
use App\Models\User;
use App\Models\UserActiveModule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class PlanController extends Controller
{
    public function index()
    {
        if (Auth::user()->can('manage-plans')) {
            $user = Auth::user();

            // Super admin sees all plans, company users see default + their custom plans
            $plans = Plan::query()
                ->when(!$user->can('manage-any-plans'), function ($query) use ($user) {
                    $query->where(function ($q) use ($user) {
                        $q->where('custom_plan', false)
                            ->orWhere('created_by', $user->id);
                    });
                })
                ->with('creator')
                ->withCount(['orders' => function ($query) {
                    $query->where('payment_status', 'succeeded');
                }])
                ->latest()
                ->get();

            // Get enabled addons with details
            $activeModules = AddOn::where('is_enable', 1)->where('for_admin',false)
                ->whereNotIn('module',User::$superadmin_activated_module)
                ->select('module', 'name', 'image', 'monthly_price', 'yearly_price')
                ->get()
                ->map(function ($addon) {
                    return [
                        'module' => $addon->module,
                        'alias' => $addon->name,
                        'image' => $addon->image ?: route('module-assets.favicon', ['module' => $addon->module]),
                        'monthly_price' => $addon->monthly_price ?? 0,
                        'yearly_price' => $addon->yearly_price ?? 0,
                    ];
                })
                ->toArray();

            $userTrialInfo = null;
            if (!$user->can('manage-any-plans')) {
                $userTrialInfo = [
                    'is_trial_done' => $user->is_trial_done ?? 0,
                ];
            }

            $adminSettings = getAdminAllSetting();

            return Inertia::render('plans/index', [
                'plans' => $plans,
                'canCreate' => ($user->can('create-plans') && $user->hasRole('superadmin')),
                'activeModules' => $activeModules,
                'bankTransferEnabled' => $adminSettings['bankTransferEnabled'] ?? false,
                'bankTransferInstructions' => $adminSettings['instructions'] ?? '',
                'userTrialInfo' => $userTrialInfo,
                'createPackageEnabled' => ($adminSettings['create_package_enabled'] ?? 'on') === 'on',
                'customDesignPackageEnabled' => ($adminSettings['custom_design_package_enabled'] ?? 'on') === 'on',
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function create()
    {
        if (Auth::user()->can('create-plans') && Auth::user()->hasRole('superadmin')) {
            $user = Auth::user();

            // Get all enabled addons
            $allAddons = AddOn::where('is_enable', 1)->where('for_admin',false)
                ->select('module', 'name', 'image')
                ->get();

            // Filter modules based on user's subscription
            $availableModules = [];
            if ($user->hasRole('superadmin')) {
                // Super admin can see all modules except superadmin_activated_module
                $availableModules = $allAddons->whereNotIn('module', User::$superadmin_activated_module)->map(function ($addon) {
                    return [
                        'module' => $addon->module,
                        'alias' => $addon->name,
                        'image' => $addon->image ?: route('module-assets.favicon', ['module' => $addon->module]),
                    ];
                })->values()->toArray();
            } else {
                // Company users see only modules from their subscription
                $userAvailableModules = (new Plan())->getAvailableModulesForUser($user->id);

                $availableModules = $allAddons->whereNotIn('module', User::$superadmin_activated_module)->filter(function ($addon) use ($userAvailableModules) {
                    return in_array($addon->module, $userAvailableModules);
                })->map(function ($addon) {
                    return [
                        'module' => $addon->module,
                        'alias' => $addon->name,
                        'image' => $addon->image ?: route('module-assets.favicon', ['module' => $addon->module]),
                    ];
                })->values()->toArray();
            }

            return Inertia::render('plans/create', [
                'activeModules' => $availableModules,
                'userSubscriptionInfo' => [
                    'is_superadmin' => $user->hasRole('superadmin'),
                    'active_plan_id' => $user->active_plan,
                    'available_modules_count' => count($availableModules),
                ],
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StorePlanRequest $request)
    {
        if (Auth::user()->can('create-plans') && Auth::user()->hasRole('superadmin')) {
            $validated = $request->validated();
            $plan = new Plan();
            $plan->name = $validated['name'];
            $plan->description = $validated['description'];
            $plan->number_of_users = $validated['number_of_users'];
            $plan->storage_limit = $validated['storage_limit'] * 1024 * 1024;
            $plan->status = $request->boolean('status', true);
            $plan->free_plan = $request->boolean('free_plan', false);
            $plan->modules = $validated['modules'] ?? [];
            $plan->package_price_yearly = $validated['package_price_yearly'];
            $plan->package_price_monthly = $validated['package_price_monthly'];
            $plan->trial = $request->boolean('trial', false);
            $plan->trial_days = $validated['trial_days'] ?? 0;
            $plan->created_by = creatorId();
            $plan->custom_plan = !Auth::user()->hasRole('superadmin');
            $plan->save();

            return redirect()->route('plans.index')
                ->with('success', __('The plan has been created successfully.'));
        } else {
            return redirect()->route('plans.index')->with('error', __('Permission denied'));
        }
    }

    public function show(Plan $plan)
    {
        return redirect()->back();
    }

    public function edit(Plan $plan)
    {
        if (Auth::user()->can('edit-plans') && (Auth::user()->hasRole('superadmin'))) {
            $user = Auth::user();

            // Get all enabled addons
            $allAddons = AddOn::where('is_enable', 1)->where('for_admin',false)
                ->select('module', 'name', 'image')
                ->get();

            // Filter modules based on user's subscription
            $availableModules = [];
            if ($user->hasRole('superadmin')) {
                // Super admin can see all modules except superadmin_activated_module
                $availableModules = $allAddons->whereNotIn('module',User::$superadmin_activated_module)->map(function ($addon) {
                    return [
                        'module' => $addon->module,
                        'alias' => $addon->name,
                        'image' => $addon->image ?: route('module-assets.favicon', ['module' => $addon->module]),
                    ];
                })->values()->toArray();
            } else {
                // Company users see only modules from their subscription
                $userAvailableModules = (new Plan())->getAvailableModulesForUser($user->id);

                $availableModules = $allAddons->whereNotIn('module', User::$superadmin_activated_module)->filter(function ($addon) use ($userAvailableModules) {
                    return in_array($addon->module, $userAvailableModules);
                })->map(function ($addon) {
                    return [
                        'module' => $addon->module,
                        'alias' => $addon->name,
                        'image' => $addon->image ?: route('module-assets.favicon', ['module' => $addon->module]),
                    ];
                })->values()->toArray();
            }

            // Convert storage_limit from KB to GB for display
            $planData = $plan->toArray();
            $planData['storage_limit'] = $plan->storage_limit ? round($plan->storage_limit / (1024 * 1024)) : 0;

            return Inertia::render('plans/edit', [
                'plan' => $planData,
                'activeModules' => $availableModules,
                'userSubscriptionInfo' => [
                    'is_superadmin' => $user->hasRole('superadmin'),
                    'active_plan_id' => $user->active_plan,
                    'available_modules_count' => count($availableModules),
                ],
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function update(UpdatePlanRequest $request, Plan $plan)
    {
        if (Auth::user()->can('edit-plans') && Auth::user()->hasRole('superadmin')) {
            $validated = $request->validated();

            if ($plan->custom_plan) {
                $plan->package_price_yearly = $validated['package_price_yearly'];
                $plan->package_price_monthly = $validated['package_price_monthly'];
                $plan->price_per_user_monthly = $validated['price_per_user_monthly'];
                $plan->price_per_user_yearly = $validated['price_per_user_yearly'];
                $plan->price_per_storage_monthly = $validated['price_per_storage_monthly'];
                $plan->price_per_storage_yearly = $validated['price_per_storage_yearly'];
            } else {
                $plan->name = $validated['name'];
                $plan->description = $validated['description'];
                $plan->number_of_users = $validated['number_of_users'];
                $plan->storage_limit = $validated['storage_limit'] * 1024 * 1024;
                $plan->status = $request->boolean('status', true);
                $plan->free_plan = $request->boolean('free_plan', false);
                $plan->modules = $validated['modules'] ?? [];
                $plan->package_price_yearly = $validated['package_price_yearly'];
                $plan->package_price_monthly = $validated['package_price_monthly'];
                $plan->trial = $request->boolean('trial', false);
                $plan->trial_days = $validated['trial_days'] ?? 0;
            }

            $plan->save();

            return redirect()->route('plans.index')->with('success', __('The plan details are updated successfully.'));
        } else {
            return redirect()->route('plans.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(Plan $plan)
    {
        if (Auth::user()->can('delete-plans') && Auth::user()->hasRole('superadmin')) {
            $userPlan = User::where('active_plan', $plan->id)->first();
            if ($userPlan != null) {
                return redirect()->back()->with('error', __('The company has subscribed to this plan, so it cannot be deleted.'));
            }

            $plan->delete();
            return redirect()->route('plans.index')
                ->with('success', __('The plan has been deleted.'));
        } else {
            return redirect()->route('plans.index')->with('error', __('Permission denied'));
        }
    }

    public function updateModulePrice(UpdateModulePriceRequest $request)
    {
        $validated = $request->validated();

        $addon = AddOn::where('module', $validated['module'])->first();

        if (!$addon) {
            return back()->with('error', __('Module not found.'));
        }

        $updateData = [
            'monthly_price' => $validated['monthly_price'],
            'yearly_price' => $validated['yearly_price'],
        ];

        if (isset($validated['name'])) {
            $updateData['name'] = $validated['name'];
        }

        if($request->hasFile('image')){
            $name = $addon->module . '.'.$request->image->getClientOriginalExtension();
            $file = upload_file($request,'image',$name,'add-ons');
            if($file['flag'])
            {
                $updateData['image'] = $file['url'];
            }
            else
            {
                return back()->with('error', $file['msg']);
            }
        }

        $addon->update($updateData);

        (new Module())->moduleCacheForget($validated['module']);

        return back()->with('success', __('Add-On price updated successfully.'));
    }

    public function applyCoupon(ApplyCouponRequest $request)
    {
        $validated = $request->validated();

        $result = applyCouponDiscount($validated['coupon_code'], $validated['total_amount'], Auth::id());
        if (!$result['valid']) {
            return response()->json([
                'success' => false,
                'message' => $result['message']
            ]);
        }
        return response()->json([
            'success' => true,
            'discount_amount' => $result['discount_amount'],
            'final_amount' => $result['final_amount'],
            'coupon' => [
                'code' => $result['coupon']->code,
                'name' => $result['coupon']->name,
                'type' => $result['coupon']->type,
                'discount' => $result['coupon']->discount
            ]
        ]);
    }

    public function subscribe(Request $request, Plan $plan)
    {
        if (Auth::user()->can('view-plans')) {
            $user = Auth::user();

            // Get enabled addons with details
            $activeModules = AddOn::where('is_enable', 1)->where('for_admin',false)
                ->select('module', 'name', 'image', 'monthly_price', 'yearly_price')
                ->whereNotIn('module',User::$superadmin_activated_module)
                ->get()
                ->map(function ($addon) {
                    return [
                        'module' => $addon->module,
                        'alias' => $addon->name,
                        'image' => $addon->image ?: route('module-assets.favicon', ['module' => $addon->module]),
                        'monthly_price' => $addon->monthly_price ?? 0,
                        'yearly_price' => $addon->yearly_price ?? 0,
                    ];
                })
                ->toArray();

            // Get user's active modules
            $userActiveModules = UserActiveModule::where('user_id', $user->id)
                ->pluck('module')
                ->toArray();

            $initialSelection = null;
            $pendingSelection = $request->session()->get('landing_plan_selection');
            if ($user->type === 'company' && (int) ($pendingSelection['plan_id'] ?? 0) === $plan->id) {
                $request->session()->forget('landing_plan_selection');
                if (!$plan->status) {
                    return redirect()->route('plans.index')->with('error', __('Plan not found.'));
                }
                if (!$plan->free_plan || $plan->custom_plan) {
                    $request->session()->put('landing_checkout_selection', $pendingSelection);
                }
            }
            $checkoutSelection = $pendingSelection && (int) ($pendingSelection['plan_id'] ?? 0) === $plan->id
                ? $pendingSelection : $request->session()->get('landing_checkout_selection');
            if ($user->type === 'company' && (int) ($checkoutSelection['plan_id'] ?? 0) === $plan->id) {
                $initialSelection = [
                    'priceType' => $checkoutSelection['price_type'] === 'yearly' ? 'yearly' : 'monthly',
                    'users' => (int) ($checkoutSelection['users'] ?? 0),
                    'storage' => (float) ($checkoutSelection['storage'] ?? 0),
                    'modules' => array_values(array_intersect($checkoutSelection['modules'] ?? [], array_column($activeModules, 'module'))),
                ];
            }

            return Inertia::render('plans/subscribe', [
                'plan' => $plan,
                'activeModules' => $activeModules,
                'userActiveModules' => $userActiveModules,
                'bankTransferEnabled' => getAdminAllSetting()['bankTransferEnabled'] ?? false,
                'bankTransferInstructions' => getAdminAllSetting()['instructions'] ?? '',
                'planExpireDate' => $user->plan_expire_date,
                'initialSelection' => $initialSelection,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function startTrial(Plan $plan)
    {
        $user = Auth::user();
        // Check if trial already done or active
        if ($user->is_trial_done == 1 || $user->is_trial_done == 2) {
            return back()->with('error', __('Your Plan trial already done.'));
        }

        $counter = [
            'user_counter' => $plan->number_of_users ?? '0',
            'storage_limit' => ($plan->storage_limit ?? 0) / (1024 * 1024),
        ];
        try {
            // Use assignPlan method similar to old code
            $result = assignPlan($plan->id, 'Trial', implode(',', $plan->modules ?? []),$counter,  $user->id);
            if ($result['is_success']) {
                return back()->with('success', __('Your trial has been started.'));
            } else {
                return back()->with('error', $result['error'] ?? __('Failed to start trial.'));
            }
        } catch (\Exception $e) {
            return back()->with('error', __('Plan Not Found.'));
        }
    }

    public function assignFreePlan(Request $request, Plan $plan)
    {
        $user = Auth::user();

        if (!$plan->free_plan) {
            return back()->with('error', __('This plan is not a free plan.'));
        }

        $duration = $request->duration == 'Year' ? 'Year' : 'Month';
        $counter = [
            'user_counter' => $plan->number_of_users ?? '0',
            'storage_limit' => ($plan->storage_limit ?? 0) / (1024 * 1024),
        ];
        $result = assignPlan($plan->id, $duration, implode(',', $plan->modules ?? []), $counter, $user->id);
        $orderID = strtoupper(substr(uniqid(), -12));

        if ($result['is_success']) {
            $order = new Order();
            $order->order_id = $orderID;
            $order->name = $user->name;
            $order->email = $user->email;
            $order->card_number = null;
            $order->card_exp_month = null;
            $order->card_exp_year = null;
            $order->plan_name = $plan->name;
            $order->plan_id = $plan->id;
            $order->price = 0;
            $order->currency = admin_setting('defaultCurrency') ?? 'USD';
            $order->txn_id = '';
            $order->payment_type = '-';
            $order->payment_status = 'succeeded';
            $order->receipt = null;
            $order->created_by = $user->id;
            $order->save();
            return ($request->boolean('from_landing') ? redirect()->route('dashboard') : back())
                ->with('success', __('Free plan has been assigned successfully.'));
        } else {
            return back()->with('error', $result['error'] ?? 'Failed to assign free plan.');
        }
    }

    public function updatePackageSettings(Request $request)
    {
        if (Auth::user()->can('manage-plans') && Auth::user()->hasRole('superadmin')) {
            $request->validate([
                'create_package_enabled' => 'required|string|in:on,off',
                'custom_design_package_enabled' => 'required|string|in:on,off',
            ]);

            setSetting('create_package_enabled', $request->input('create_package_enabled'), null, false);
            setSetting('custom_design_package_enabled', $request->input('custom_design_package_enabled'), null, false);

            return redirect()->back()->with('success', __('Package settings updated successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }
}
