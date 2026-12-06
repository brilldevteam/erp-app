<?php

namespace Workdo\Lead\Http\Controllers;

use App\Models\EmailTemplate;
use Workdo\Lead\Models\Deal;
use Workdo\Lead\Http\Requests\StoreDealRequest;
use Workdo\Lead\Http\Requests\UpdateDealRequest;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Lead\Models\Pipeline;
use App\Models\User;
use Illuminate\Http\Request;
use Workdo\Lead\Models\ClientDeal;
use Workdo\Lead\Models\DealStage;
use Workdo\Lead\Models\Label;
use Workdo\Lead\Models\UserDeal;
use Workdo\Lead\Models\DealEmail;
use Workdo\Lead\Models\DealDiscussion;
use Workdo\Lead\Models\DealCall;
use Workdo\Lead\Models\DealFile;
use Workdo\Lead\Http\Requests\StoreDealCallRequest;
use Workdo\Lead\Http\Requests\UpdateDealCallRequest;
use Workdo\Lead\Http\Requests\StoreDealEmailRequest;
use Workdo\Lead\Http\Requests\StoreDealDiscussionRequest;
use Workdo\Lead\Models\DealActivityLog;
use Workdo\Lead\Models\DealTask;
use Workdo\Lead\Models\Lead;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\Lead\Events\CreateDeal;
use Workdo\Lead\Events\UpdateDeal;
use Workdo\Lead\Events\DestroyDeal;
use Workdo\Lead\Events\DealMoved;
use Workdo\Lead\Events\DealAddUser;
use Workdo\Lead\Events\DestroyUserDeal;
use Workdo\Lead\Events\DealAddClient;
use Workdo\Lead\Events\DestroyDealClient;
use Workdo\Lead\Events\DealAddProduct;
use Workdo\Lead\Events\DestroyDealProduct;
use Workdo\Lead\Events\DealUploadFile;
use Workdo\Lead\Events\DestroyDealFile;
use Workdo\Lead\Events\DealSourceUpdate;
use Workdo\Lead\Events\DestroyDealSource;
use Workdo\Lead\Events\DealAddDiscussion;
use Workdo\Lead\Events\DealAddCall;
use Workdo\Lead\Events\DealCallUpdate;
use Workdo\Lead\Events\DestroyDealCall;
use Workdo\Lead\Events\DealAddEmail;
use Workdo\Lead\Models\Source;
use \Spatie\MediaLibrary\MediaCollections\Models\Media;

class DealController extends Controller
{
    public function index()
    {
        if (Auth::user()->can('manage-deals')) {
            // Get user's default pipeline or first available pipeline
            $usr = Auth::user();
            $defaultPipelineId = null;
            
            if ($usr->default_pipeline) {
                $pipeline = Pipeline::where('created_by', creatorId())
                    ->where('id', $usr->default_pipeline)
                    ->first();
                if ($pipeline) {
                    $defaultPipelineId = $pipeline->id;
                }
            }

            if (!$defaultPipelineId) {
                $pipeline = Pipeline::where('created_by', creatorId())->first();
                $defaultPipelineId = $pipeline ? $pipeline->id : null;
            }

            $dealsQuery = Deal::select('id', 'name', 'price', 'pipeline_id', 'stage_id', 'phone', 'status', 'sources', 'products', 'notes', 'labels', 'created_at')
                ->with([
                    'pipeline:id,name',
                    'stage:id,name',
                    'creator:id,name',
                    'users:id,name,avatar',
                    'userDeals:id,deal_id,user_id',
                    'userDeals.user:id,name,avatar',
                    'clientDeals:id,deal_id,client_id',
                    'clientDeals.client:id,name,avatar'
                ])
                ->withCount(['tasks', 'complete_tasks'])
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-deals')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-deals')) {
                        $q->where(function($subQ) {
                            $subQ->where('creator_id', Auth::id())
                                 ->orWhereHas('userDeals', function($dealQ) {
                                     $dealQ->where('user_id', Auth::id());
                                 });
                        });
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('name'), fn($q) => $q->where('name', 'like', '%' . request('name') . '%'))
                ->when(request('pipeline_id') && request('pipeline_id') !== '', fn($q) => $q->where('pipeline_id', request('pipeline_id')), function($q) use ($defaultPipelineId) {
                    if ($defaultPipelineId) {
                        $q->where('pipeline_id', $defaultPipelineId);
                    }
                })
                ->when(request('stage_id'), fn($q) => $q->where('stage_id', request('stage_id')))
                ->when(request('status') !== null && request('status') !== '', fn($q) => $q->where('status', request('status')))
                ->when(request('label_id') && request('label_id') !== '', fn($q) => $q->whereRaw('JSON_CONTAINS(labels, ?)', [json_encode((string) request('label_id'))]))
                ->when(in_array(request('sort'), ['name', 'price', 'status', 'created_at'], true), fn($q) => $q->orderBy(request('sort'), request('direction') === 'desc' ? 'desc' : 'asc'), fn($q) => $q->latest());

            $isKanban = request('view', 'kanban') === 'kanban';

            $allDeals = $isKanban ? (clone $dealsQuery)->get() : collect();

            $deals = $isKanban
                ? collect()
                : $dealsQuery->paginate(min(max((int) request('per_page', 10), 1), 100))->withQueryString();

            $pipelines = Pipeline::where('created_by', creatorId())->get(['id', 'name']);
            $stages = DealStage::where('created_by', creatorId())->get(['id', 'name', 'pipeline_id']);
            $users = User::where('created_by', creatorId())->where('type', 'client')->get(['id', 'name']);
            $sources = Source::where('created_by', creatorId())->get(['id', 'name']);
            $products = Module_is_active('ProductService') ? ProductServiceItem::where('created_by', creatorId())->get(['id', 'name']) : [];
            $labels = Label::with('pipeline')->where('created_by', creatorId())->select('id', 'name', 'color', 'pipeline_id')->get();

            return Inertia::render('Lead/Deals/Index', [
                'deals' => $deals,
                'allDeals' => $allDeals,
                'pipelines' => $pipelines,
                'stages' => $stages,
                'users' => $users,
                'sources' => $sources,
                'products' => $products,
                'labels' => $labels,
                'currentPipelineId' => request('pipeline_id') ?: $defaultPipelineId,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreDealRequest $request)
    {
        if (Auth::user()->can('create-deals')) {
            $validated = $request->validated();
            $usr = Auth::user();
            $pipelines = Pipeline::where('created_by', '=', creatorId());
            if ($usr->default_pipeline) {
                $pipeline = $pipelines->where('id', '=', $usr->default_pipeline)->first();
                if (!$pipeline) {
                    $pipeline = $pipelines->first();
                }
            } else {
                $pipeline = $pipelines->first();
            }
            $stage = DealStage::where('pipeline_id', '=', $pipeline->id)->first();
            if (empty($stage)) {
                return redirect()->route('lead.deals.index')->with('error', __('Please create stage for this pipeline.'));
            } else {

                $deal              = new Deal();
                $deal->name        = $validated['name'];
                $deal->price       = $validated['price'] ?? 0;
                $deal->pipeline_id = $pipeline->id;
                $deal->stage_id    = $stage->id;
                $deal->phone       = $validated['phone'];
                $deal->status      = 'Active';
                $deal->creator_id  = Auth::id();
                $deal->created_by  = creatorId();
                $deal->save();

                $clients = User::whereIN('id', array_filter($validated['clients']))->get()->pluck('email', 'id')->toArray();
                foreach (array_keys($clients) as $client) {
                    ClientDeal::create(
                        [
                            'deal_id' => $deal->id,
                            'client_id' => $client,
                        ]
                    );
                }

                // Create user deals
                if (Auth::user()->type == 'company') {
                    $usrDeals = [
                        creatorId()
                    ];
                } else {
                    $usrDeals = [
                        creatorId(),
                        Auth::user()->id,
                    ];
                }

                foreach ($usrDeals as $usrDeal) {
                    UserDeal::create(
                        [
                            'user_id' => $usrDeal,
                            'deal_id' => $deal->id,
                        ]
                    );
                }
                // Dispatch event for packages to handle their fields
                CreateDeal::dispatch($request, $deal);

                if (company_setting('Deal Assign') == 'on') {
                    $emailData = [
                        'deal_name'     => $deal->name,
                        'deal_pipeline' => $pipeline->name,
                        'deal_stage'    => $stage->name,
                        'deal_status'   => $deal->status,
                        'deal_price'    => $deal->price,
                    ];
                    $allRecipients = array_merge(
                        $clients,
                        User::whereIn('id', $usrDeals)->get()->pluck('email', 'id')->toArray()
                    );

                    $message = EmailTemplate::sendEmailTemplate('Deal Assign', $allRecipients, $emailData);
                    if($message['is_success'] == false && !empty($message['error'])) {
                        return back()
                            ->with('success', __('The deal has been created successfully.'))
                            ->with('error', $message['error']);
                    }
                }
                return redirect()->route('lead.deals.index', ['pipeline_id' => $pipeline->id, 'view' => 'kanban'])->with('success', __('The deal has been created successfully.'));
            }
        } else {
            return redirect()->route('lead.deals.index')->with('error', __('Permission denied'));
        }
    }

    public function show(Deal $deal)
    {
        if (Auth::user()->can('view-deals') && $deal->created_by == creatorId()) {
                $deal = Deal::with([
                    'pipeline',
                    'stage',
                    'creator',
                    'tasks',
                    'userDeals' => function ($query) {
                        $query->with('user:id,name,email,avatar')->orderBy('created_at', 'desc');
                    },
                    'emails',
                    'discussions.creator:id,name,email,avatar',
                    'calls' => function ($query) {
                        $query->with('user:id,name,email,avatar')->latest();
                    },
                    'files',
                    'activities.user:id,name',
                    'clientDeals.client:id,name,email,avatar'
                ])->find($deal->id);

                $assignedUserIds = $deal->userDeals->pluck('user_id')->toArray();
                $availableUsers = User::where('created_by', creatorId())
                    ->whereNotIn('id', $assignedUserIds)
                    ->get(['id', 'name']);
                $availableProducts = module_is_active('ProductService') ? ProductServiceItem::where('created_by', creatorId())->get(['id', 'name']) : [];
                $availableSources = Source::where('created_by', creatorId())->get(['id', 'name']);
                $assignedClientIds = $deal->clientDeals->pluck('client_id')->toArray();
                $availableClients = User::where('created_by', creatorId())
                    ->where('type', 'client')
                    ->whereNotIn('id', $assignedClientIds)
                    ->get(['id', 'name']);

                $productItems = [];
                if ($deal->products) {
                    $productIds = is_array($deal->products) ? $deal->products : array_filter(array_map('trim', explode(',', $deal->products)));
                    if (!empty($productIds) && module_is_active('ProductService')) {
                        $productItems = ProductServiceItem::whereIn('id', $productIds)
                            ->get(['id', 'name', 'sku', 'image'])
                            ->toArray();
                    }
                }

                $sourceItems = [];
                if ($deal->sources) {
                    $sourceIds = is_array($deal->sources) ? $deal->sources : array_filter(array_map('trim', explode(',', $deal->sources)));
                    if (!empty($sourceIds)) {
                        $sourceItems = Source::whereIn('id', $sourceIds)
                            ->get(['id', 'name'])
                            ->toArray();
                    }
                }


                $clientItems = [];
                if ($deal->clientDeals && $deal->clientDeals->count() > 0) {
                    $clientItems = $deal->clientDeals->map(function($clientDeal) {
                        return [
                            'id' => $clientDeal->client->id,
                            'name' => $clientDeal->client->name,
                            'email' => $clientDeal->client->email,
                            'avatar' => $clientDeal->client->avatar ?? null,
                        ];
                    })->toArray();
                }

                return Inertia::render('Lead/Deals/Show', [
                    'deal' => $deal,
                    'availableUsers' => $availableUsers,
                    'availableProducts' => $availableProducts,
                    'availableSources' => $availableSources,
                    'clientItems' => $clientItems,
                    'availableClients' => $availableClients,
                    'productItems' => $productItems,
                    'sourceItems' => $sourceItems,
                ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateDealRequest $request, Deal $deal)
    {
        if (Auth::user()->can('edit-deals')) {
            $validated = $request->validated();
            $deal->name        = $validated['name'];
            $deal->price       = $validated['price'];
            $deal->pipeline_id = $validated['pipeline_id'];
            $deal->stage_id    = $validated['stage_id'];
            $deal->phone       = $validated['phone'];
            $deal->sources     = isset($validated['sources']) && !empty($validated['sources']) ? implode(',', array_filter($validated['sources'])) : null;
            $deal->products    = isset($validated['products']) && !empty($validated['products']) ? implode(',', array_filter($validated['products'])) : null;
            $deal->notes       = $validated['notes'] ?? $deal->notes;
            $deal->save();

            // Sync clients
            if (isset($validated['clients'])) {
                ClientDeal::where('deal_id', $deal->id)->delete();
                foreach (array_filter($validated['clients']) as $clientId) {
                    ClientDeal::firstOrCreate([
                        'deal_id'   => $deal->id,
                        'client_id' => $clientId,
                    ]);
                }
            }

            UpdateDeal::dispatch($request, $deal);

            return back()->with('success', __('The deal details are updated successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(Deal $deal)
    {
        try {
            if (Auth::user()->can('delete-deals') && $deal->created_by == creatorId()) {
                    DestroyDeal::dispatch($deal);

                    DealDiscussion::where('deal_id', '=', $deal->id)->delete();
                    $dealfiles = DealFile::where('deal_id', '=', $deal->id)->get();
                    foreach ($dealfiles as $dealfile) {

                        delete_file($dealfile->file_path);
                        $dealfile->delete();
                    }
                    ClientDeal::where('deal_id', '=', $deal->id)->delete();
                    UserDeal::where('deal_id', '=', $deal->id)->delete();
                    DealTask::where('deal_id', '=', $deal->id)->delete();
                    DealActivityLog::where('deal_id', '=', $deal->id)->delete();
                    DealCall::where('deal_id', '=', $deal->id)->delete();
                    DealEmail::where('deal_id', '=', $deal->id)->delete();
                    $lead = Lead::where(['is_converted' => $deal->id])->update(['is_converted' => 0]);

                    $deal->delete();
                    return back()->with('success', __('The deal has been deleted.'));
            } else {
                return back()->with('error', __('Permission denied'));
            }
        } catch (\Exception $e) {
            return back()->with('error', __('Deal not found'));
        }
    }

    public function updateLabels(Request $request, $id)
    {
        if (Auth::user()->can('edit-deals')) {
            $deal = Deal::find($id);
            if ($deal->created_by == creatorId()) {
                if ($request->labels) {
                    $ids = is_array($request->labels)
                        ? array_values(array_filter($request->labels))
                        : array_values(array_filter(array_map('trim', explode(',', $request->labels))));
                    $deal->labels = array_map('strval', $ids);
                } else {
                    $deal->labels = null;
                }
                $deal->save();
                return back()->with('success', __('The label details are updated successfully.'));
            }
            return back()->with('error', __('Permission Denied.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function getAvailableUsers(Deal $deal)
    {
        if (Auth::user()->can('manage-deal-users')) {
            $assignedUserIds = $deal->userDeals->pluck('user_id')->toArray();
            $users = User::where('created_by', creatorId())
                ->whereNotIn('id', $assignedUserIds)
                ->select('id', 'name', 'email', 'avatar')
                ->get();
            return response()->json($users);
        } else {
            return response()->json(['error' => __('Permission denied')], 403);
        }
    }

    public function assignUsers(Request $request, Deal $deal)
    {
        if (Auth::user()->can('create-deal-users')) {
            $userIds = $request->input('user_ids', []);
            $users = User::whereIn('id', array_filter($userIds))->get()->pluck('email', 'id')->toArray();

            foreach (array_keys($users) as $userId) {
                UserDeal::create([
                    'deal_id' => $deal->id,
                    'user_id' => $userId
                ]);
                DealAddUser::dispatch($request, $deal);
            }

            if (company_setting('Deal Assign') == true) {
                $emailData = [
                    'deal_name'     => $deal->name,
                    'deal_pipeline' => $deal->pipeline->name,
                    'deal_stage'    => $deal->stage->name,
                    'deal_status'   => $deal->status,
                    'deal_price'    => $deal->price,
                ];
                if (!empty($emailData)) {
                    $message = EmailTemplate::sendEmailTemplate('Deal Assign', $users, $emailData);
                    if($message['is_success'] == false && !empty($message['error'])) {
                        return back()
                            ->with('success', __('Users have been updated successfully.'))
                            ->with('error', $message['error']);
                    }
                }
            }

            if (!empty($users) && !empty($userIds)) {
                return back()->with('success', __('Users have been updated successfully.'));
            } else {
                return back()->with('error', __('Please select valid user.'));
            }
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function removeUser(Deal $deal, User $user)
    {
        if (Auth::user()->can('delete-deal-users')) {
            DestroyUserDeal::dispatch($deal);
            UserDeal::where('deal_id', $deal->id)->where('user_id', $user->id)->delete();
            return back()->with('success', __('The user has been deleted.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function assignProducts(Request $request, Deal $deal)
    {
        if (Auth::user()->can('create-deal-products')) {
            $usr = Auth::user();

            $existingIds = $deal->products ? (is_array($deal->products) ? $deal->products : explode(',', $deal->products)) : [];
            $newIds = array_merge($existingIds, $request->product_ids);
            $uniqueIds = array_unique(array_filter($newIds));
            $deal->products = implode(',', $uniqueIds);
            $deal->save();
            DealAddProduct::dispatch($request, $deal);
            $productIds = explode(',', $deal->products);
            $objProduct = [];
            if(module_is_active('ProductService')){
                $objProduct = ProductServiceItem::whereIN('id', $productIds)->get()->pluck('name', 'id')->toArray();
            }

            DealActivityLog::create(
                [
                    'user_id' => $usr->id,
                    'deal_id' => $deal->id,
                    'log_type' => 'Add Product',
                    'remark' => json_encode(['title' => implode(",", $objProduct)]),
                ]
            );
            return back()->with('success', __('The products have been assigned successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function getAvailableProducts(Deal $deal)
    {
        if (Auth::user()->can('manage-deal-products')) {
            $assignedIds = is_array($deal->products)
                ? array_filter($deal->products)
                : array_filter(array_map('trim', explode(',', $deal->products ?? '')));

            $products = module_is_active('ProductService')
                ? ProductServiceItem::where('created_by', creatorId())
                    ->when(!empty($assignedIds), fn($q) => $q->whereNotIn('id', $assignedIds))
                    ->select('id', 'name', 'sku', 'image')
                    ->get()
                : collect([]);

            return response()->json($products);
        } else {
            return response()->json(['error' => __('Permission denied')], 403);
        }
    }

    public function removeProduct(Deal $deal, $productId)
    {
        if (Auth::user()->can('delete-deal-products')) {
            $products = $deal->products ? (is_array($deal->products) ? $deal->products : explode(',', $deal->products)) : [];
            $products = array_filter($products, fn($id) => $id != $productId);
            $deal->products = !empty($products) ? implode(',', array_values($products)) : null;
            $deal->save();
            DestroyDealProduct::dispatch($deal);
            return back()->with('success', __('The product has been deleted.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function getAvailableSources(Deal $deal)
    {
        if (Auth::user()->can('manage-deal-sources')) {
            $assignedIds = is_array($deal->sources)
                ? array_filter($deal->sources)
                : array_filter(array_map('trim', explode(',', $deal->sources ?? '')));

            $sources = Source::where('created_by', creatorId())
                ->when(!empty($assignedIds), fn($q) => $q->whereNotIn('id', $assignedIds))
                ->select('id', 'name')
                ->get();

            return response()->json($sources);
        } else {
            return response()->json(['error' => __('Permission denied')], 403);
        }
    }

    public function assignSources(Request $request, Deal $deal)
    {
        if (Auth::user()->can('create-deal-sources')) {
            $usr = Auth::user();

            $existingIds = $deal->sources ? (is_array($deal->sources) ? $deal->sources : explode(',', $deal->sources)) : [];
            $newIds = array_merge($existingIds, $request->source_ids);
            $uniqueIds = array_unique(array_filter($newIds));
            $deal->sources = implode(',', $uniqueIds);
            $deal->save();
            DealSourceUpdate::dispatch($request, $deal);
            DealActivityLog::create(
                [
                    'user_id' => $usr->id,
                    'deal_id' => $deal->id,
                    'log_type' => 'Update Sources',
                    'remark' => json_encode(['title' => 'Update Sources']),
                ]
            );
            return back()->with('success', __('The sources have been assigned successfully.'));
        }else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function removeSource(Deal $deal, $sourceId)
    {
        if (Auth::user()->can('delete-deal-sources')) {
            $sources = $deal->sources ? (is_array($deal->sources) ? $deal->sources : explode(',', $deal->sources)) : [];
            $sources = array_filter($sources, fn($id) => $id != $sourceId);
            $deal->sources = !empty($sources) ? implode(',', array_values($sources)) : null;
            $deal->save();
            DestroyDealSource::dispatch($deal);
            return back()->with('success', __('The source has been deleted.'));
        }else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function storeEmail(StoreDealEmailRequest $request, Deal $deal)
    {
        if (Auth::user()->can('edit-deals')) {
            $validated = $request->validated();

            $deal_email = DealEmail::create([
                'deal_id' => $deal->id,
                'to' => $validated['to'],
                'subject' => $validated['subject'],
                'description' => $validated['description'],
            ]);
            DealAddEmail::dispatch($request, $deal, $deal_email);

            DealActivityLog::create([
                'user_id' => Auth::user()->id,
                'deal_id' => $deal->id,
                'log_type' => 'Create Deal Email',
                'remark' => json_encode(['title' => 'Create new Deal Email']),
            ]);

            if (company_setting('Deal Emails') == 'on') {
                $emailData = [
                    'deal_name' => $deal->name,
                    'deal_email_subject' => $validated['subject'],
                    'deal_email_description' => $validated['description'],
                ];

                $message = EmailTemplate::sendEmailTemplate('Deal Emails', [$validated['to']], $emailData);
                if($message['is_success'] == false && !empty($message['error'])) {
                    return back()
                        ->with('success', __('The email has been created successfully.'))
                        ->with('error', $message['error']);
                }
            }
            return back()->with('success', __('The email has been created successfully.'));
        }else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function storeDiscussion(StoreDealDiscussionRequest $request, Deal $deal)
    {
        if (Auth::user()->can('edit-deals')) {
            $validated = $request->validated();

            DealDiscussion::create([
                'deal_id' => $deal->id,
                'comment' => $validated['message'],
                'creator_id' => Auth::id(),
                'created_by' => creatorId(),
            ]);
            DealAddDiscussion::dispatch($request, $deal);

            return back()->with('success', __('The discussion has been created successfully.'));
        }else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function getAvailableClients(Deal $deal)
    {
        if (Auth::user()->can('manage-deal-clients')) {
            $assignedClientIds = $deal->clientDeals->pluck('client_id')->toArray();
            $clients = User::where('created_by', creatorId())
                ->where('type', 'client')
                ->whereNotIn('id', $assignedClientIds)
                ->select('id', 'name', 'email', 'avatar')
                ->get();
            return response()->json($clients);
        } else {
            return response()->json(['error' => __('Permission denied')], 403);
        }
    }

    public function assignClients(Request $request, Deal $deal)
    {
        if (Auth::user()->can('create-deal-clients')) {
            $clientIds = $request->input('client_ids', []);
            $clients = User::whereIn('id', array_filter($clientIds))->get()->pluck('email', 'id')->toArray();

            foreach (array_keys($clients) as $clientId) {
                ClientDeal::firstOrCreate([
                    'deal_id' => $deal->id,
                    'client_id' => $clientId
                ]);
                DealAddClient::dispatch($request, $deal);
            }

            if (company_setting('Deal Assign') == 'on') {
                $emailData = [
                    'deal_name'     => $deal->name,
                    'deal_pipeline' => $deal->pipeline->name,
                    'deal_stage'    => $deal->stage->name,
                    'deal_status'   => $deal->status,
                    'deal_price'    => $deal->price,
                ];
                if (!empty($emailData)) {
                    $message = EmailTemplate::sendEmailTemplate('Deal Assign', $clients, $emailData);
                    if($message['is_success'] == false && !empty($message['error'])) {
                        return back()
                            ->with('success', __('The clients have been assigned successfully.'))
                            ->with('error', $message['error']);
                    }
                }
            }

            if (!empty($clients) && !empty($clientIds)) {
                return back()->with('success', __('The clients have been assigned successfully.'));
            } else {
                return back()->with('error', __('Please select valid client.'));
            }
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function removeClient(Deal $deal, User $client)
    {
        if (Auth::user()->can('delete-deal-clients')) {
            DestroyDealClient::dispatch($deal);
            ClientDeal::where('deal_id', $deal->id)->where('client_id', $client->id)->delete();
            return back()->with('success', __('The client has been deleted.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function callStore(StoreDealCallRequest $request)
    {
        if (Auth::user()->can('create-deal-calls')) {
            $usr = Auth::user();
            $deal = Deal::where('created_by', creatorId())->find($request->deal_id);

            $call              = new DealCall();
            $call->deal_id     = $request->deal_id;
            $call->subject     = $request->subject;
            $call->call_type   = $request->call_type;
            $call->duration    = $request->duration;
            $call->user_id     = $request->assignee;
            $call->description = $request->description;
            $call->call_result = $request->call_result;
            $call->save();
            DealAddCall::dispatch($request, $deal);

            DealActivityLog::create([
                'user_id' => $usr->id,
                'deal_id' => $request->deal_id,
                'log_type' => 'Create Deal Call',
                'remark' => json_encode(['title' => 'Create new Deal Call']),
            ]);

            return back()->with('success', __('The call has been created successfully.'))->with('status', 'calls');
        } else {
            return back()->with('error', __('Permission denied'))->with('status', 'calls');
        }
    }

    public function callUpdate(UpdateDealCallRequest $request, $callId)
    {
        if (Auth::user()->can('edit-deal-calls')) {
            $call = DealCall::whereHas('deal', fn ($q) => $q->where('created_by', creatorId()))->find($callId);
            $call->subject     = $request->subject;
            $call->call_type   = $request->call_type;
            $call->duration    = $request->duration;
            $call->user_id     = $request->assignee;
            $call->description = $request->description;
            $call->call_result = $request->call_result;
            $call->save();
            DealCallUpdate::dispatch($request, $call);

            return back()->with('success', __('The call details are updated successfully.'))->with('status', 'calls');
        } else {
            return back()->with('error', __('Permission denied'))->with('status', 'calls');
        }
    }

    public function callDestroy($callId)
    {
        if (Auth::user()->can('delete-deal-calls')) {
            $call = DealCall::whereHas('deal', fn ($q) => $q->where('created_by', creatorId()))->find($callId);
            DestroyDealCall::dispatch($call);
            $call->delete();

            return back()->with('success', __('The call has been deleted.'))->with('status', 'calls');
        } else {
            return back()->with('error', __('Permission denied'))->with('status', 'calls');
        }
    }

    public function storeFile(Request $request, Deal $deal)
    {
        if (Auth::user()->can('create-deal-files')) {
            $request->validate([
                'images' => 'required|array',
                'images.*' => 'string'
            ]);

            foreach ($request->images as $filePath) {
                $mediaFile = Media::where('file_name', basename($filePath))->first();
                $fileName = basename($filePath);
                DealFile::create([
                    'deal_id'   => $deal->id,
                    'file_name' => $mediaFile ? $mediaFile->name : $fileName,
                    'file_path' => $fileName,
                ]);
                DealUploadFile::dispatch($request, $deal);
            }

            DealActivityLog::create([
                'user_id' => Auth::user()->id,
                'deal_id' => $deal->id,
                'log_type' => 'Upload File',
                'remark' => json_encode(['title' => 'File Upload - ' . count($request->images) . ' file(s) uploaded']),
            ]);

            return back()->with('success', __('Files have been uploaded successfully.'));
        }else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function deleteFile(Deal $deal, $fileId)
    {
        if (Auth::user()->can('delete-deal-files')) {
            $file = DealFile::where('id', $fileId)->where('deal_id', $deal->id)->first();
            if ($file) {
                DestroyDealFile::dispatch($deal);
                $file->delete();
            }

            return back()->with('success', __('The file has been deleted.'));
        }else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function order(Request $request)
    {
        try {
            if (Auth::user()->can('deal-move')) {
                $usr = Auth::user();
                $post = $request->all();
                $deal = Deal::where('created_by', creatorId())->find($post['deal_id']);
                $clients    = ClientDeal::select('client_id')->where('deal_id', '=', $deal->id)->get()->pluck('client_id')->toArray();
                $deal_users = $deal->users->pluck('id')->toArray();
                $usrs       = User::whereIN('id', array_merge($deal_users, $clients))->get()->pluck('email', 'id')->toArray();

                if ($deal->stage_id != $post['stage_id']) {
                    $newStage     = DealStage::where('created_by', creatorId())->find($post['stage_id']);
                    $oldStage     = $deal->stage;

                    DealActivityLog::create([
                        'user_id'  => Auth::user()->id,
                        'deal_id'  => $deal->id,
                        'log_type' => 'Move',
                        'remark'   => json_encode([
                            'title'      => $deal->name,
                            'old_status' => $oldStage->name,
                            'new_status' => $newStage->name,
                        ]),
                    ]);

                    if (company_setting('Deal Move') == 'on') {
                        $emailData = [
                            'deal_name'      => $deal->name,
                            'deal_pipeline'  => $deal->pipeline->name, 
                            'deal_status'    => $deal->status,
                            'deal_price'     => $deal->price,
                            'deal_old_stage' => $oldStage->name,
                            'deal_new_stage' => $newStage->name,
                        ];
                        $message = EmailTemplate::sendEmailTemplate('Deal Move', $usrs, $emailData);
                        if($message['is_success'] == false && !empty($message['error'])) {
                            return back()
                                ->with('success', __('The deal moved successfully.'))
                                ->with('error', $message['error']);
                        }
                    }
                }
                foreach ($post['order'] as $key => $item) {
                    $deal           = Deal::where('created_by', creatorId())->find($item);
                    $deal->order    = $key;
                    $deal->stage_id = $post['stage_id'];
                    $deal->save();
                }
                DealMoved::dispatch($request, $deal, $oldStage);
                return back()->with('success', __('The deal moved successfully.'));
            } else {
                return back()->with('error', __('Permission denied.'));
            }
        } catch (\Throwable $th) {
            return back()->with('error', __('Something went wrong.'));
        }
    }

    public function changeStatus(Request $request, Deal $deal)
    {
        if (Auth::user()->can('edit-deals')) {
            abort_unless((int) $deal->created_by === (int) creatorId(), 404);
            $deal->status = $request->deal_status;
            $deal->save();
            return back()->with('success', __('The deal status updated successfully.'));
        }else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function saveDefaultPipeline(Request $request)
    {
        $user = Auth::user();
        $user->default_pipeline = $request->pipeline_id;
        $user->save();

        return response()->json(['success' => true]);
    }
}
