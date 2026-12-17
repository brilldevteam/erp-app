<?php

namespace App\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Services\Audit\CompanySetupAudit;
use App\Models\User;
use App\Models\LoginHistory;
use App\Models\Plan;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Requests\ChangePasswordRequest;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use App\Events\CreateUser;
use App\Events\UpdateUser;
use App\Models\EmailTemplate;
use App\Models\HelpdeskTicket;
use App\Services\AuthSessionService;
use App\Models\Order;
use App\Models\AddOn;
use App\Models\UserActiveModule;
use Carbon\Carbon;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Workdo\Account\Models\Customer;
use Workdo\Account\Models\Vendor;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index()
    {
        if(Auth::user()->can('manage-users')){
            $visibleUsers = fn () => User::query()->where(function($q) {
                if(Auth::user()->can('manage-any-users')) {
                    $q->where('users.created_by', creatorId());
                } elseif(Auth::user()->can('manage-own-users')) {
                    $q->where('users.creator_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            });

            $sortField = in_array(request('sort'), ['name', 'email', 'type', 'is_enable_login', 'created_at'], true) ? request('sort') : 'created_at';
            $sortDirection = request('direction') === 'asc' ? 'asc' : 'desc';
            $perPage = in_array((int) request('per_page'), [10, 25, 50, 100], true) ? (int) request('per_page') : 10;

            $users = $visibleUsers()
                ->with('roles:id,name,label')
                ->when(request('search'), function ($q) {
                    $search = '%' . trim((string) request('search')) . '%';
                    $q->where(fn ($match) => $match
                        ->where('users.name', 'like', $search)
                        ->orWhere('users.email', 'like', $search)
                        ->orWhere('users.mobile_no', 'like', $search));
                })
                ->when(in_array(request('view'), ['staff', 'client', 'vendor'], true), fn($q) => $q->where('users.type', request('view')))
                ->when(request('view') === 'login_disabled', fn($q) => $q->where('users.is_enable_login', false))
                ->when(request('name'), fn($q) => $q->where('name', 'like', '%' . request('name') . '%'))
                ->when(request('email'), fn($q) => $q->where('email', 'like', '%' . request('email') . '%'))
                ->when(request('role'), fn($q) => $q->join('model_has_roles', 'users.id', '=', 'model_has_roles.model_id')
                    ->where('model_has_roles.role_id', request('role'))
                    ->where('model_has_roles.model_type', User::class))
                ->when(request()->filled('is_enable_login'), fn($q) => $q->where('is_enable_login', request('is_enable_login')))
                ->orderBy('users.' . $sortField, $sortDirection)
                ->orderBy('users.id', 'desc')
                ->select('users.*')
                ->paginate($perPage)
                ->withQueryString();

            $customerLinks = Schema::hasTable('customers')
                ? Customer::where('created_by', creatorId())->whereIn('user_id', $users->getCollection()->pluck('id'))->get(['id', 'user_id'])->keyBy('user_id')
                : collect();
            $vendorLinks = Schema::hasTable('vendors')
                ? Vendor::where('created_by', creatorId())->whereIn('user_id', $users->getCollection()->pluck('id'))->get(['id', 'user_id'])->keyBy('user_id')
                : collect();
            $users->getCollection()->transform(function ($user) use ($customerLinks, $vendorLinks) {
                $user->is_online = Cache::has("user_online_{$user->id}");
                $productionClientRole = $user->roles->firstWhere('name', 'production-client');
                $user->display_role = $productionClientRole?->label ?: Str::headline($user->type);
                $user->unsetRelation('roles');
                if ($customerLinks->has($user->id)) {
                    $user->linked_party = ['type' => 'customer', 'id' => $customerLinks[$user->id]->id];
                } elseif ($vendorLinks->has($user->id)) {
                    $user->linked_party = ['type' => 'vendor', 'id' => $vendorLinks[$user->id]->id];
                }
                return $user;
            });

            $roles = Role::where('created_by', creatorId())->pluck('label', 'id');
            $createRoles = Role::where('created_by', creatorId())->whereNotIn('name', ['client', 'vendor'])->pluck('label', 'id');

            $props = [
                'users' => $users,
                'summary' => [
                    'total' => $visibleUsers()->count(),
                    'enabled' => $visibleUsers()->where('is_enable_login', true)->count(),
                    'disabled' => $visibleUsers()->where('is_enable_login', false)->count(),
                ],
                'filters' => request()->only(['search', 'name', 'email', 'role', 'is_enable_login', 'view', 'sort', 'direction', 'per_page']),
                'roles' => $roles,
                'createRoles' => $createRoles,
                'plans' => Auth::user()->can('manage-any-plans')
                    ? Plan::active()
                        ->latest()
                        ->get([
                            'id',
                            'name',
                            'description',
                            'number_of_users',
                            'storage_limit',
                            'modules',
                            'free_plan',
                            'trial',
                            'trial_days',
                            'package_price_monthly',
                            'package_price_yearly',
                        ])
                    : [],
            ];

            if (Auth::user()->type === 'superadmin') {
                $pageUsers = $users->getCollection();
                $userIds = $pageUsers->pluck('id');
                $assignedPlans = Plan::whereIn('id', $pageUsers->pluck('active_plan')->filter()->unique())
                    ->get(['id', 'name', 'free_plan'])->keyBy('id');
                $memberCounts = User::whereIn('created_by', $userIds)
                    ->selectRaw('created_by, COUNT(*) as total, SUM(CASE WHEN is_disable = 0 THEN 1 ELSE 0 END) as active')
                    ->groupBy('created_by')->get()->keyBy('created_by');
                $addonCounts = UserActiveModule::whereIn('user_id', $userIds)
                    ->whereNotIn('module', User::$superadmin_activated_module)
                    ->selectRaw('user_id, COUNT(DISTINCT module) as total')
                    ->groupBy('user_id')->pluck('total', 'user_id');
                $lastLogins = LoginHistory::whereIn('user_id', $userIds)
                    ->selectRaw('user_id, MAX(created_at) as last_login_at')
                    ->groupBy('user_id')->pluck('last_login_at', 'user_id');
                $storageUsage = Media::whereIn('created_by', $userIds)
                    ->selectRaw('created_by, SUM(size) as total')
                    ->groupBy('created_by')->pluck('total', 'created_by');
                $latestOrders = Order::whereIn('id', Order::whereIn('created_by', $userIds)
                    ->where('payment_status', 'succeeded')
                    ->selectRaw('MAX(id)')->groupBy('created_by', 'plan_id'))
                    ->get(['id', 'created_by', 'plan_id', 'price', 'currency', 'created_at'])
                    ->keyBy(fn ($order) => $order->created_by . ':' . $order->plan_id);
                $today = now()->startOfDay();
                $todayString = $today->toDateString();

                $summary = $visibleUsers()->where('users.type', 'company')
                    ->leftJoin('plans as subscription_plan', 'users.active_plan', '=', 'subscription_plan.id')
                    ->selectRaw('COUNT(*) as total_companies')
                    ->selectRaw('COALESCE(SUM(CASE WHEN subscription_plan.id IS NOT NULL AND (users.plan_expire_date IS NULL OR users.plan_expire_date >= ?) THEN 1 ELSE 0 END), 0) as active_subscriptions', [$todayString])
                    ->selectRaw('COALESCE(SUM(CASE WHEN subscription_plan.id IS NOT NULL AND users.plan_expire_date BETWEEN ? AND ? THEN 1 ELSE 0 END), 0) as expiring_soon', [$todayString, $today->copy()->addDays(30)->toDateString()])
                    ->selectRaw('COALESCE(SUM(CASE WHEN subscription_plan.id IS NOT NULL AND users.plan_expire_date < ? THEN 1 ELSE 0 END), 0) as expired_plans', [$todayString])
                    ->first();
                $props['companySummary'] = [
                    'total_companies' => (int) $summary->total_companies,
                    'active_subscriptions' => (int) $summary->active_subscriptions,
                    'expiring_soon' => (int) $summary->expiring_soon,
                    'expired_plans' => (int) $summary->expired_plans,
                ];

                $pageUsers->each(function ($user) use ($assignedPlans, $memberCounts, $addonCounts, $lastLogins, $storageUsage, $latestOrders, $today, $todayString) {
                    $plan = $assignedPlans->get($user->active_plan);
                    $user->plan_name = $plan?->name;
                    $user->subscription_status = !$plan ? 'No Plan'
                        : ($user->plan_expire_date && $user->plan_expire_date < $todayString ? 'Expired'
                        : ((int) $user->is_trial_done === 2 ? 'Trial' : ($plan->free_plan ? 'Free' : 'Active')));
                    $user->company_users_count = (int) ($memberCounts->get($user->id)?->total ?? 0);
                    $user->active_users_count = (int) ($memberCounts->get($user->id)?->active ?? 0);
                    $user->active_addons_count = (int) ($addonCounts->get($user->id) ?? 0);
                    $user->last_login_at = $lastLogins->get($user->id);
                    $user->storage_used_bytes = (int) ($storageUsage->get($user->id) ?? 0);
                    $user->plan_days_remaining = $plan && $user->plan_expire_date
                        ? (int) $today->diffInDays(Carbon::parse($user->plan_expire_date)->startOfDay(), false) : null;
                    $lastOrder = $latestOrders->get($user->id . ':' . $user->active_plan);
                    $user->last_payment = $lastOrder ? [
                        'amount' => $lastOrder->price,
                        'currency' => $lastOrder->currency,
                        'date' => $lastOrder->created_at->toDateString(),
                    ] : null;
                });

                $props['plans'] = Plan::where('status', 1)->get();
                $props['activeModules'] = AddOn::where('is_enable', 1)->where('for_admin', false)
                    ->whereNotIn('module', User::$superadmin_activated_module)
                    ->select('module', 'name', 'image')
                    ->get();

                return Inertia::render('users/superadmin-index', $props);
            }

            return Inertia::render('users/company-index', $props);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreUserRequest $request)
    {
        if(Auth::user()->can('create-users')){
            $checkUser = canCreateUser();
            if (!$checkUser['can_create']) {
                return redirect()->route('users.index')->with('error', $checkUser['message']);
            }

            $validated = $request->validated();
            $validated['is_enable_login'] = $request->boolean('is_enable_login', true);
            $hasLoginEmail = filter_var($validated['email'] ?? null, FILTER_VALIDATE_EMAIL) !== false;

            $role = Role::where('created_by', creatorId())->whereNotIn('name', ['superadmin', 'company'])->find($validated['type'] ?? null);
            if ($role && in_array($role->name, ['client', 'vendor'], true)) {
                return back()->withErrors(['type' => __('Client and Vendor accounts must be created from their own module.')]);
            }
            $enableEmailVerification = admin_setting('enableEmailVerification');

            $user = new User();
            $user->name = $validated['name'];
            $user->email = $hasLoginEmail ? strtolower($validated['email']) : $this->placeholderEmail();
            $user->mobile_no = $validated['mobile_no'] ?? null;
            $user->password = Hash::make($validated['password'] ?? Str::password(14));
            $user->type = Auth::user()->type == 'superadmin' ? 'company' : ($role->name ?? 'staff');
            $user->is_enable_login = $validated['is_enable_login'];
            $user->is_disable = $validated['is_enable_login'] ? 0 : 1;
            $user->lang = company_setting('defaultLanguage') ?? 'en';
            $user->email_verified_at = $enableEmailVerification === 'on' && $hasLoginEmail ? null : now();
            $user->creator_id = Auth::id();
            $user->created_by = creatorId();
            app(AuditTrail::class)->created(function () use ($user, $role) {
                $user->save();

                if(Auth::user()->type == 'superadmin')
                {
                    User::CompanySetting($user->id);
                    app(CompanySetupAudit::class)->run($user->id, fn () => User::MakeRole($user->id));
                    $role = Role::findByName('company');
                }

                $user->assignRole($role);

                return $user;
            });

            // Dispatch event for packages to handle their fields
            CreateUser::dispatch($request, $user);

             // Send welcome email
            if($validated['is_enable_login'] && $hasLoginEmail && company_setting('New User') == 'on') {
                $emailData = [
                    'name' => $user->name,
                    'email' => $user->email,
                    'password' => $validated['password'],
                ];

                $message = EmailTemplate::sendEmailTemplate('New User', [$user->email], $emailData);
                if($message['is_success'] == false && !empty($message['error'])) {
                    return back()
                        ->with('success', __('The user has been created successfully.'))
                        ->with('error', $message['error']);
                }
            }

            if ($validated['is_enable_login'] && $hasLoginEmail && $enableEmailVerification === 'on') {
                // Apply dynamic mail configuration
                SetConfigEmail(creatorId());
                $user->sendEmailVerificationNotification();
            }

            return redirect()->route('users.index')->with('success', __('The user has been created successfully.'));
        }
        else{
            return redirect()->route('users.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateUserRequest $request, User $user)
    {
        if(Auth::user()->can('edit-users')){
            if ($this->linkedParty($user)) {
                return back()->with('error', __('Customer and vendor accounts must be edited from their own module.'));
            }
            $validated = $request->validated();
            $validated['is_enable_login'] = $request->boolean('is_enable_login', true);
            $hasLoginEmail = filter_var($validated['email'] ?? null, FILTER_VALIDATE_EMAIL) !== false;

            $user->name = $validated['name'];
            $user->email = $hasLoginEmail ? strtolower($validated['email']) : ($this->isPlaceholderEmail($user->email) ? $user->email : $this->placeholderEmail());
            $user->mobile_no = $validated['mobile_no'] ?? null;
            $user->is_enable_login = $validated['is_enable_login'];
            $user->is_disable = $validated['is_enable_login'] ? 0 : 1;
            app(AuditTrail::class)->record($user, 'changed', fn () => $user->save());

            if (
                Auth::user()->can('manage-any-plans')
                && $user->type === 'company'
                && !empty($validated['plan_id'])
                && !empty($validated['plan_changed'])
            ) {
                $plan = Plan::active()->findOrFail($validated['plan_id']);
                $duration = $validated['plan_duration'] ?? 'Month';
                $result = assignPlan(
                    $plan->id,
                    $duration,
                    implode(',', $plan->modules ?? []),
                    null,
                    $user->id,
                );

                if (!$result['is_success']) {
                    return back()->with('error', $result['error'] ?? __('The package could not be assigned.'));
                }
            }

            // Dispatch event for packages to handle their fields
            UpdateUser::dispatch($request, $user);

            return back()->with('success', __('The user details are updated successfully.'));
        }
        else{
            return redirect()->route('users.index')->with('error', __('Permission denied'));
        }
    }

    public function changePassword(ChangePasswordRequest $request, User $user)
    {
        if(Auth::user()->can('change-password-users') && $user->created_by == creatorId() ){
            if ($this->linkedParty($user)) {
                return back()->with('error', __('Customer and vendor accounts must be edited from their own module.'));
            }
            $validated = $request->validated();
            $user->password = Hash::make($validated['password']);
            $user->password_changed_at = now();
            app(AuditTrail::class)->record($user, 'password_changed', fn () => $user->save());

            return redirect()->route('users.index')->with('success', __('The password changed successfully.'));
        }
        else{
            return redirect()->route('users.index')->with('error', __('Permission denied'));
        }
    }

    public function sendPasswordReset(User $user)
    {
        if(Auth::user()->can('change-password-users') && $user->created_by == creatorId() ){
            if ($this->linkedParty($user)) {
                return back()->with('error', __('Customer and vendor accounts must be edited from their own module.'));
            }
            if ($this->isPlaceholderEmail($user->email)) {
                return back()->with('error', __('This user does not have a valid email address.'));
            }

            try {
                SetConfigEmail(creatorId());
                $status = Password::sendResetLink(['email' => $user->email]);

                if ($status === Password::RESET_LINK_SENT) {
                    return back()->with('success', __('Password reset link sent successfully.'));
                }

                return back()->with('error', __($status));
            } catch (\Throwable $e) {
                return back()->with('error', $e->getMessage() ?: __('Unable to send password reset link.'));
            }
        }
        else{
            return redirect()->route('users.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(User $user)
    {
        if(Auth::user()->can('delete-users')){
            if ($user->type === 'company' && HelpdeskTicket::withTrashed()->where('created_by', $user->id)->exists()) {
                return back()->with('error', __('This company has support tickets and cannot be deleted. The ticket history must be preserved.'));
            }
            if ($this->linkedParty($user)) {
                return back()->with('error', __('This account is linked to a customer or vendor and cannot be deleted here.'));
            }
            // Deleting a company removes all its data on purpose; any other user must not take invoices or payments along.
            if ($problem = app(\Workdo\Account\Services\DeletionGuard::class)->deleteUser($user)) {
                return back()->with('error', $problem);
            }

            return back()->with('success', __('The user has been deleted.'));
        }
        else{
            return redirect()->route('users.index')->with('error', __('Permission denied'));
        }
    }

    public function impersonate(User $user, AuthSessionService $authSessions)
    {
        if (Auth::user()->can('impersonate-users'))
        {
            if ($user->id === Auth::id()) {
                return redirect()->route('users.index')->with('error', __('You cannot login as user yourself'));
            }

            if ($user->created_by !== creatorId()) {
                return redirect()->route('users.index')->with('error', __('Permission denied'));
            }

            // Store the original user ID in session
            Session::put('impersonator_id', Auth::id());

            // Login as the target user
            Auth::login($user);
            $authSessions->initializeWebSession(request());
        }
        else
        {
            return redirect()->route('users.index')->with('error', __('Permission denied'));
        }

        return redirect()->route('dashboard')->with('success', __('You are now login as user :name', ['name' => $user->name]));
    }

    public function leaveImpersonation(AuthSessionService $authSessions)
    {
        if (!Session::has('impersonator_id')) {
            return redirect()->route('dashboard')->with('error', __('You are not login as user anyone'));
        }

        $originalUserId = Session::get('impersonator_id');
        $originalUser = User::find($originalUserId);

        if (!$originalUser) {
            Session::forget('impersonator_id');
            return redirect()->route('login')->with('error', __('Original user not found'));
        }

        $returnRoute = Session::pull('impersonator_return_route', 'users.index');
        Session::forget('impersonator_id');
        Auth::login($originalUser);
        $authSessions->initializeWebSession(request());

        return redirect()->route($returnRoute)->with('success', __('You have stopped login as user'));
    }

    public function adminHub(User $user)
    {
        if(Auth::user()->can('view-admin-hub') && Auth::user()->type === 'superadmin'){
            if($user->type !== 'company') {
                return back()->with('error', __('Invalid user type'));
            }

            $companyUsers = User::query()
                ->where('created_by', $user->id)
                ->where('id', '!=', $user->id)
                ->when(request('name'), function($q) {
                    $q->where(function($query) {
                        $query->where('name', 'like', '%' . request('name') . '%');
                        $query->orWhere('email', 'like', '%' . request('name') . '%');
                        $query->orWhere('mobile_no', 'like', '%' . request('name') . '%');
                    });
                })
                ->when(
                    in_array(request('sort'), ['name', 'email', 'type', 'is_enable_login', 'created_at'], true),
                    fn($q) => $q->orderBy(request('sort'), request('direction') === 'desc' ? 'desc' : 'asc'),
                    fn($q) => $q->latest()
                )
                ->get();

            $totalActiveUsers = User::where('created_by', $user->id)
                ->where('id', '!=', $user->id)
                ->where('is_enable_login', true)
                ->count();

            $totalInactiveUsers = User::where('created_by', $user->id)
                ->where('id', '!=', $user->id)
                ->where('is_enable_login', false)
                ->count();

            $roles = Role::where('created_by', $user->id)->pluck('label', 'id');
            $activePlan = Plan::find($user->active_plan);

            return Inertia::render('users/admin-hub', [
                'company' => $user,
                'companyUsers' => $companyUsers,
                'totalActiveUsers' => $totalActiveUsers,
                'totalInactiveUsers' => $totalInactiveUsers,
                'roles' => $roles,
                'activePlanName' => $activePlan?->name ?? '-',
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function toggleStatus(User $user)
    {
        if(Auth::user()->can('toggle-status-users')){
            if(Auth::user()->type !== 'superadmin' && (int) $user->created_by !== (int) creatorId()) {
                return back()->with('error', __('Permission denied'));
            }
            // Nobody can lock out their own account or the company owner from here.
            if((int) $user->id === (int) Auth::id() || (int) $user->id === (int) creatorId()) {
                return back()->with('error', __('Permission denied'));
            }

            $user->is_enable_login = !$user->is_enable_login;
            $user->is_disable = $user->is_enable_login ? 0 : 1;
            app(AuditTrail::class)->record($user, 'changed', fn () => $user->save());

            return back()->with('success', __('User status updated successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function assignPlan(Request $request, User $user)
    {
        if(Auth::user()->can('view-upgrade-plan') && Auth::user()->type === 'superadmin'){
            $request->validate([
                'plan_id' => 'nullable|exists:plans,id',
                'duration' => 'nullable|in:Month,Year,Trial',
            ]);

            $isCustomAddons = $request->has('modules') && is_array($request->modules);
            
            $plan = null;
            if ($request->plan_id) {
                $plan = Plan::find($request->plan_id);
            } else {
                $plan = Plan::where('free_plan', 1)->first();
            }

            if (!$plan) {
                return back()->with('error', __('Plan not found.'));
            }

            $duration = $request->duration ?: 'Month';

            // If custom modules are provided, use them; otherwise use plan's default modules
            if ($isCustomAddons) {
                $modules = implode(',', $request->modules);
            } else {
                $modules = is_array($plan->modules) ? implode(',', $plan->modules) : ($plan->modules ?? '');
            }

            // Build counter array - only pass custom values when custom add-ons are selected
            $counter = null;
            if ($isCustomAddons) {
                $counter = [
                    'user_counter' => (int)$request->user_counter,
                    'storage_limit' => (int)$request->storage_limit,
                ];
            }

            $result = assignPlan($plan->id, $duration, $modules, $counter, $user->id);

            if ($result['is_success']) {
                if ($isCustomAddons) {
                    User::where('id', $user->id)->update(['active_plan' => 1]);
                }

                $orderID = strtoupper(substr(uniqid(), -12));
                $order = new Order();
                $order->order_id = $orderID;
                $order->name = $user->name;
                $order->email = $user->email;
                $order->card_number = null;
                $order->card_exp_month = null;
                $order->card_exp_year = null;
                $order->plan_name = $plan->name;
                $order->plan_id = $isCustomAddons ? 1 : $plan->id;
                $order->price = 0;
                $order->currency = admin_setting('defaultCurrency') ?? 'USD';
                $order->txn_id = '';
                $order->payment_type = '-';
                $order->payment_status = 'succeeded';
                $order->receipt = null;
                $order->created_by = $user->id;
                $order->save();

                return back()->with('success', __('Plan assigned successfully to :name.', ['name' => $user->name]));
            } else {
                return back()->with('error', $result['error'] ?? __('Failed to assign plan.'));
            }
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function loginHistory()
    {
        if(Auth::user()->can('view-login-history')){
            $loginHistories = LoginHistory::with('user')
                ->when(Auth::user()->type !== 'superadmin', fn($q) => $q->where('created_by', creatorId()))
                ->when(request('user_name'), fn($q) => $q->whereHas('user', fn($q) => $q->where('name', 'like', '%' . request('user_name') . '%')))
                ->when(request('ip'), fn($q) => $q->where('ip', 'like', '%' . request('ip') . '%'))
                ->when(request('role'), fn($q) => $q->whereHas('user', fn($q) => $q->where('type', request('role'))))
                ->when(request('sort'), fn($q) => $q->orderBy(request('sort'), request('direction', 'asc')), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            $roles = Role::where('created_by', creatorId())->pluck('label', 'name');

            return Inertia::render('users/login-history', [
                'loginHistories' => $loginHistories,
                'roles' => $roles,
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    private function placeholderEmail(): string
    {
        do {
            $email = 'user.'.creatorId().'.'.Str::lower(Str::random(16)).'@import.local';
        } while (User::where('email', $email)->exists());

        return $email;
    }

    private function isPlaceholderEmail(?string $email): bool
    {
        $email = strtolower((string) $email);

        return $email === ''
            || str_ends_with($email, '@import.local')
            || str_starts_with($email, 'zoho.customer.');
    }

    private function linkedParty(User $user): Customer|Vendor|null
    {
        $customer = Schema::hasTable('customers')
            ? Customer::where('created_by', creatorId())->where('user_id', $user->id)->first()
            : null;
        return $customer ?? (Schema::hasTable('vendors')
            ? Vendor::where('created_by', creatorId())->where('user_id', $user->id)->first()
            : null);
    }
}
