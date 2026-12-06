<?php

namespace Workdo\LandingPage\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use App\Models\AddOn;
use App\Models\Plan;
use App\Models\User;
use Workdo\LandingPage\Models\LandingPageSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Workdo\LandingPage\Models\CustomPage;
use Illuminate\Support\Facades\Auth;
use Workdo\LandingPage\Http\Requests\StoreLandingPageRequest;
use Workdo\LandingPage\Http\Requests\StorePlanSelectionRequest;
use Illuminate\Support\Facades\Validator;

class LandingPageController extends Controller
{
    public function index(Request $request)
    {
        $settings = Cache::remember('landing_page_settings', 3600, function () {
            return LandingPageSetting::first();
        });

        $enableRegistration = admin_setting('enableRegistration');

        if (!isLandingPageEnabled()) {
            return Inertia::render('auth/login', [
                'canResetPassword' => Route::has('password.request'),
                'status' => session('status'),
                'enableRegistration' => $enableRegistration === 'on',
            ]);
        }

        $settingsData = $settings ? $settings->toArray() : [];
        $settingsData['enable_registration'] = $enableRegistration === 'on';
        $settingsData['is_authenticated'] = $request->user() !== null;

        $pricingVisible = data_get($settingsData, 'config_sections.section_visibility.pricing', true) !== false
            && (data_get($settingsData, 'config_sections.sections.pricing.show_pre_package', true) !== false
                || data_get($settingsData, 'config_sections.sections.pricing.show_usage_subscription', true) !== false);

        return Inertia::render('LandingPage/Landing', [
            'auth' => [
                'user' => $request->user(),
                'lang' => app()->getLocale()
            ],
            'settings' => $settingsData,
            'pricingData' => $pricingVisible ? fn () => $this->getPricingData() : null,
        ]);
    }

    public function addons(Request $request)
    {
        $landingPageSettings = LandingPageSetting::first();
        $query = AddOn::where('is_enable', true)->whereNotIn('module', User::$superadmin_activated_module);
        
        // Search filter
        if ($request->filled('search')) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }
        
        // Price filter
        if ($request->filled('price')) {
            $priceColumn = $request->get('price_type', 'monthly') === 'yearly' ? 'yearly_price' : 'monthly_price';
            
            switch ($request->price) {
                case 'free':
                    $query->where(function($q) use ($priceColumn) {
                        $q->whereNull($priceColumn)->orWhere($priceColumn, 0);
                    });
                    break;
                case '0-50':
                    $query->whereBetween($priceColumn, [0.00, 50]);
                    break;
                case '50-100':
                    $query->whereBetween($priceColumn, [50.00, 100]);
                    break;
                case '100+':
                    $query->where($priceColumn, '>', 100);
                    break;
            }
        }
        
        // Sorting
        $priceColumn = $request->get('price_type', 'monthly') === 'yearly' ? 'yearly_price' : 'monthly_price';
        
        switch ($request->get('sort', 'name')) {
            case 'name':
                $query->orderBy('name', 'asc');
                break;
            case 'price_low':
                $query->orderBy($priceColumn, 'asc');
                break;
            case 'price_high':
                $query->orderBy($priceColumn, 'desc');
                break;
            case 'newest':
                $query->orderBy('created_at', 'desc');
                break;
            default:
                $query->orderBy('name', 'asc');
                break;
        }
        
        $addons = $query->paginate($landingPageSettings->config_sections['sections']['addons']['per_page'] ?? 20);

        return Inertia::render('LandingPage/Addons', [
            'addons' => $addons,
            'settings' => $landingPageSettings,
            'filters' => $request->only(['search', 'price', 'price_type', 'sort'])
        ]);
    }

    private function getPricingData(): array
    {
        // Get active plans from the main app
        $plans = Plan::select([
                'id', 'name', 'description', 'custom_plan', 'free_plan', 'modules',
                'number_of_users', 'storage_limit', 'trial', 'trial_days',
                'package_price_monthly', 'package_price_yearly',
                'price_per_user_monthly', 'price_per_user_yearly',
                'price_per_storage_monthly', 'price_per_storage_yearly',
            ])
            ->where('status', true)
            ->where(function ($query) {
                $query->where('custom_plan', false)
                    ->orWhereIn('created_by', User::select('id')->where('type', 'superadmin'));
            })
            ->withCount('orders')
            ->get();

        // Get active modules/addons
        $activeModules = AddOn::where('is_enable', true)
            ->whereNotIn('module', User::$superadmin_activated_module)
            ->select('module', 'name as alias', 'monthly_price', 'yearly_price', 'for_admin')
            ->get();

        $publicPlans = $plans->map(function ($plan) {
            return [
                'id' => $plan->id,
                'name' => $plan->name,
                'description' => $plan->description,
                'custom_plan' => $plan->custom_plan,
                'package_price_monthly' => $plan->package_price_monthly,
                'package_price_yearly' => $plan->package_price_yearly,
                'price_per_user_monthly' => $plan->price_per_user_monthly,
                'price_per_user_yearly' => $plan->price_per_user_yearly,
                'price_per_storage_monthly' => $plan->price_per_storage_monthly,
                'price_per_storage_yearly' => $plan->price_per_storage_yearly,
                'number_of_users' => $plan->number_of_users,
                'storage_limit' => $plan->storage_limit,
                'modules' => $plan->modules ?? [],
                'free_plan' => $plan->free_plan,
                'trial' => $plan->trial,
                'trial_days' => $plan->trial_days,
                'orders_count' => $plan->orders_count
            ];
        });

        return [
            'plans' => $publicPlans->where('custom_plan', false)->values(),
            'customPlans' => $publicPlans->where('custom_plan', true)->values(),
            'activeModules' => $activeModules,
        ];
    }

    public function pricing(Request $request)
    {
        $landingPageSettings = Cache::remember('landing_page_settings', 3600, fn () => LandingPageSetting::first());
        $settingsData = $landingPageSettings ? $landingPageSettings->toArray() : [];
        $settingsData['enable_registration'] = admin_setting('enableRegistration') === 'on';
        $settingsData['is_authenticated'] = $request->user() !== null;

        return Inertia::render('LandingPage/Pricing', [
            ...$this->getPricingData(),
            'settings' => $settingsData,
        ]);
    }

    public function selectPlan(StorePlanSelectionRequest $request)
    {
        $data = $request->validated();
        $plan = Plan::findOrFail($data['plan_id']);
        $request->session()->forget('landing_checkout_selection');
        $request->session()->put('landing_plan_selection', [
            'plan_id' => $plan->id,
            'price_type' => $data['price_type'],
            'users' => $plan->custom_plan ? (int) ($data['users'] ?? 0) : 0,
            'storage' => $plan->custom_plan ? (float) ($data['storage'] ?? 0) : 0,
            'modules' => $plan->custom_plan ? ($data['modules'] ?? []) : [],
        ]);

        return redirect()->route($request->user() ? 'pricing.continue'
            : (admin_setting('enableRegistration') === 'on' ? 'register' : 'login'));
    }

    public function continuePlan(Request $request)
    {
        $selection = $request->session()->get('landing_plan_selection');
        if ($request->user()->type !== 'company' || !$selection) {
            $request->session()->forget('landing_plan_selection');
            return redirect()->route('dashboard');
        }

        // A plan or add-on may have been disabled while the visitor was signing up.
        if (Validator::make($selection, (new StorePlanSelectionRequest())->rules())->fails()) {
            $request->session()->forget('landing_plan_selection');
            return redirect()->route('pricing.page')->with('error', __('The selected plan or add-ons are no longer available. Please choose again.'));
        }

        return redirect()->route('plans.subscribe', $selection['plan_id']);
    }

    public function settings()
    {
        if(Auth::user()->can('manage-landing-page')){
            $settings = LandingPageSetting::first();
            $customPages = CustomPage::where('is_active', true)->select('id', 'title', 'slug')->get();
            return Inertia::render('LandingPage/Settings', [
                'settings' => $settings ?: [
                    'company_name' => '',
                    'contact_email' => '',
                    'contact_phone' => '',
                    'contact_address' => '',
                    'config_sections' => [
                        'sections' => [],
                        'section_visibility' => [
                            'header' => true,
                            'hero' => true,
                            'client_logos' => true,
                            'stats' => true,
                            'features' => true,
                            'modules' => true,
                            'benefits' => true,
                            'gallery' => true,
                            'testimonials' => true,
                            'cta' => true,
                            'footer' => true,
                            'announcement' => false
                        ],
                        'section_order' => ['header', 'hero', 'client_logos', 'stats', 'features', 'modules', 'benefits', 'gallery', 'testimonials', 'pricing', 'cta', 'footer']
                    ]
                ],
                'customPages' => $customPages,
                'pricingData' => fn () => $this->getPricingData(),
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreLandingPageRequest $request)
    {
        if(Auth::user()->can('edit-landing-page')){
            $validated = $request->validated();

            // Handle image paths - store only filename
            if (isset($validated['config_sections']['sections'])) {
                $this->processImagePaths($validated['config_sections']['sections']);
            }

            LandingPageSetting::updateOrCreate(['id' => 1], $validated);

            return back()->with('success', __('Settings saved successfully'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    // Choose File in Landing Page Settings (hero, CTA, modules, gallery, client logos, testimonials): stores the image straight away and returns its path,
    // which is then saved with the settings. The folder keeps each section's uploads apart.
    public function uploadImage(Request $request)
    {
        if (!Auth::user()->can('edit-landing-page')) {
            return response()->json(['message' => __('Permission denied')], 403);
        }

        $request->validate([
            // No SVG: an SVG can carry script and is served from our own domain.
            'image'  => 'required|file|mimes:png,jpg,jpeg,webp|max:2048',
            'folder' => 'required|in:hero,cta,modules,gallery,client_logos,testimonials',
        ]);

        // Extension from the file content, not from the name the browser sent.
        $extension = $request->file('image')->guessExtension();
        if (!in_array($extension, ['png', 'jpg', 'jpeg', 'webp'], true)) {
            return response()->json(['message' => __('Upload failed')], 422);
        }
        $name = time() . '_' . uniqid() . '.' . $extension;
        $upload = upload_file($request, 'image', $name, 'landing_page/' . $request->folder);

        if (($upload['flag'] ?? 0) != 1) {
            return response()->json(['message' => $upload['msg'] ?? __('Upload failed')], 422);
        }

        return response()->json(['path' => $upload['url']]);
    }

    private function processImagePaths(&$sections)
    {
        foreach ($sections as $sectionKey => &$sectionData) {
            if (is_array($sectionData)) {
                // Handle single images (hero, cta) and the hero's side images
                foreach (['image', 'left_image', 'right_image'] as $imageKey) {
                    if (!empty($sectionData[$imageKey]) && is_string($sectionData[$imageKey])) {
                        $sectionData[$imageKey] = $this->processImagePath($sectionData[$imageKey]);
                    }
                }
                
                // Handle gallery images array
                if (isset($sectionData['images']) && is_array($sectionData['images'])) {
                    $sectionData['images'] = array_map([$this, 'processImagePath'], $sectionData['images']);
                }
            }
        }
    }

    private function processImagePath($imagePath)
    {
        // bundled images and files uploaded through Choose File (media/landing_page/...) keep their folder
        if (strpos($imagePath, 'packages/workdo') !== false || strpos($imagePath, 'landing_page/') === 0) {
            return $imagePath;
        }
        return basename($imagePath);
    }
}