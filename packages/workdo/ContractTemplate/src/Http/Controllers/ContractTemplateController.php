<?php

namespace Workdo\ContractTemplate\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use App\Models\User;
use Workdo\Contract\Models\Contract;
use Workdo\Contract\Models\ContractType;
use Workdo\ContractTemplate\Http\Requests\StoreContractTemplateRequest;
use Workdo\ContractTemplate\Http\Requests\UpdateContractTemplateRequest;
use Workdo\ContractTemplate\Http\Requests\ContractTemplateActionRequest;
use Workdo\ContractTemplate\Events\CreateContractTemplate;
use Workdo\ContractTemplate\Events\UpdateContractTemplate;
use Workdo\ContractTemplate\Events\DestroyContractTemplate;
use Workdo\ContractTemplate\Events\DuplicateContractTemplate;
use Workdo\ContractTemplate\Events\ConvertTemplateToContract;
use Workdo\ContractTemplate\Events\ConvertContractToTemplate;
use Workdo\ContractTemplate\Events\StatusChangeContractTemplate;

class ContractTemplateController extends Controller
{
    public function index()
    {
        if (Auth::user()->can('manage-contract-templates')) {
            $templates = Contract::visibleTemplates()
                ->with(['contractType', 'user:id,name'])
                ->when(request('subject'), function ($q) {
                    $searchTerm = request('subject');
                    $numericSearch = preg_replace('/[^0-9.]/', '', $searchTerm);

                    $q->where(function ($query) use ($searchTerm, $numericSearch) {
                        $query->where('subject', 'like', '%' . $searchTerm . '%')
                            ->orWhere('description', 'like', '%' . $searchTerm . '%')
                            ->orWhere('template_number', 'like', '%' . $searchTerm . '%')
                            ->orWhereHas('user', function ($userQuery) use ($searchTerm) {
                                $userQuery->where('name', 'like', '%' . $searchTerm . '%');
                            });
                        if ($numericSearch) {
                            $query->orWhere('value', 'like', '%' . $numericSearch . '%');
                        }
                    });
                })
                ->when(request('type_id') && request('type_id') !== 'all', fn($q) => $q->where('type_id', request('type_id')))
                ->when(request('status') && request('status') !== 'all', fn($q) => $q->where('status', request('status')))
                ->when(in_array(request('sort'), ['subject', 'template_number', 'value', 'start_date', 'end_date', 'status', 'created_at'], true), fn($q) => $q->orderBy(request('sort'), request('direction') === 'desc' ? 'desc' : 'asc'), fn($q) => $q->latest())
                ->paginate(request('per_page', 9))
                ->withQueryString();

            $contractTypes = ContractType::where(function ($q) {
                if (Auth::user()->can('manage-any-contract-types')) {
                    $q->where('created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-contract-types')) {
                    $q->where('creator_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
                ->where('is_active', true)
                ->pluck('name', 'id');

            // Calculate statistics
            $statisticsQuery = Contract::visibleTemplates();

            $totalTemplates = (clone $statisticsQuery)->count();
            $activeTemplates = (clone $statisticsQuery)->where('status', 'active')->count();
            $draftTemplates = (clone $statisticsQuery)->where('status', 'draft')->count();
            $archivedTemplates = (clone $statisticsQuery)->where('status', 'archived')->count();
            $totalValue = (clone $statisticsQuery)->sum('value');

            $statistics = [
                'total_templates' => $totalTemplates,
                'active_templates' => $activeTemplates,
                'draft_templates' => $draftTemplates,
                'archived_templates' => $archivedTemplates,
                'total_value' => $totalValue,
                'active_percentage' => $totalTemplates > 0 ? round(($activeTemplates / $totalTemplates) * 100, 2) : 0,
                'draft_percentage' => $totalTemplates > 0 ? round(($draftTemplates / $totalTemplates) * 100, 2) : 0,
                'archived_percentage' => $totalTemplates > 0 ? round(($archivedTemplates / $totalTemplates) * 100, 2) : 0,
            ];

            return Inertia::render('ContractTemplate/ContractTemplates/Index', [
                'templates' => $templates,
                'contractTypes' => $contractTypes,
                'statistics' => $statistics,
                'users' => User::where('created_by', creatorId())->emp([], ['vendor', 'client'])->pluck('name', 'id'),
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreContractTemplateRequest $request)
    {
        if (Auth::user()->can('create-contract-templates')) {
            $validated = $request->validated();

            $validated['source_type'] = 'template';
            $validated['status'] = $validated['status'] ?? 'draft';
            $validated['creator_id'] = Auth::id();
            $validated['created_by'] = creatorId();

            $template = Contract::create($validated);

            CreateContractTemplate::dispatch($request, $template);

            return back()->with('success', __('The contract template has been created successfully.'));
        } else {
            return redirect()->route('contract-templates.index')->with('error', __('Permission denied'));
        }
    }

    public function show(Contract $contractTemplate)
    {
        if (
            Auth::user()->can('view-contract-templates') &&
            $this->isVisible($contractTemplate)
        ) {

            $contractTemplate->load([
                'contractType',
                'user:id,name',
                'attachments' => function ($query) {
                    if (Auth::user()->can('manage-any-contract-template-attachments')) {
                        $query->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-contract-template-attachments')) {
                        $query->where('uploaded_by', Auth::id());
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                },
                'attachments.uploader:id,name',
                'comments' => function ($query) {
                    if (Auth::user()->can('manage-any-contract-template-comments')) {
                        $query->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-contract-template-comments')) {
                        $query->where('user_id', Auth::id());
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                },
                'notes' => function ($query) {
                    if (Auth::user()->can('manage-any-contract-template-notes')) {
                        $query->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-contract-template-notes')) {
                        $query->where('user_id', Auth::id());
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                },
            ]);


            $contractTypes = ContractType::where(function ($q) {
                if (Auth::user()->can('manage-any-contract-types')) {
                    $q->where('created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-contract-types')) {
                    $q->where('creator_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
                ->where('is_active', true)
                ->pluck('name', 'id');


            return Inertia::render('ContractTemplate/ContractTemplates/Show', [
                'template' => $contractTemplate,
                'contractTypes' => $contractTypes,
            ]);
        } else {
            return redirect()->route('contract-templates.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateContractTemplateRequest $request, Contract $contractTemplate)
    {
        if (Auth::user()->can('edit-contract-templates') && $this->isVisible($contractTemplate)) {
            $validated = $request->validated();
            $contractTemplate->update($validated);

            UpdateContractTemplate::dispatch($request, $contractTemplate);

            return back()->with('success', __('The contract template details are updated successfully.'));
        } else {
            return redirect()->route('contract-templates.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(Contract $contractTemplate)
    {
        if (
            Auth::user()->can('delete-contract-templates') &&
            $this->isVisible($contractTemplate)
        ) {
            DestroyContractTemplate::dispatch($contractTemplate);
            $contractTemplate->delete();
            return back()->with('success', __('The contract template has been deleted.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function convertToContract(ContractTemplateActionRequest $request, Contract $contractTemplate)
    {
        if (Auth::user()->can('convert-template-to-contract') && $this->isVisible($contractTemplate)) {
            $validated = $request->validated();

            $contract = new Contract();
            $contract->fill($validated);
            $contract->source_type = 'contract';
            $contract->creator_id = Auth::id();
            $contract->created_by = creatorId();
            $contract->description = $contractTemplate->description;
            $contract->scope_of_work = $contractTemplate->scope_of_work;
            $contract->save();

            $this->copyEntries($request, $contractTemplate, $contract, 'contract-template');

            ConvertTemplateToContract::dispatch($request, $contractTemplate, $contract);

            return back()->with('success', __('The contract template has been converted successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function duplicate(ContractTemplateActionRequest $request, Contract $contractTemplate)
    {
        if (Auth::user()->can('duplicate-contract-templates') && $this->isVisible($contractTemplate)) {
            $validated = $request->validated();

            $newTemplate = new Contract();
            $newTemplate->fill($validated);
            $newTemplate->source_type = 'template';
            $newTemplate->creator_id = Auth::id();
            $newTemplate->created_by = creatorId();
            $newTemplate->description = $contractTemplate->description;
            $newTemplate->scope_of_work = $contractTemplate->scope_of_work;
            $newTemplate->save();

            $this->copyEntries($request, $contractTemplate, $newTemplate, 'contract-template');

            DuplicateContractTemplate::dispatch($request, $contractTemplate, $newTemplate);

            return back()->with('success', __('The contract template has been duplicated successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function updateStatus(Request $request, Contract $contractTemplate)
    {
        if (Auth::user()->can('change-status-contract-templates') && $this->isVisible($contractTemplate)) {
            $request->validate([
                'status' => 'required|in:draft,active,archived'
            ]);

            $contractTemplate->update(['status' => $request->status]);

            StatusChangeContractTemplate::dispatch($request, $contractTemplate);

            return back()->with('success', __('The contract template status updated successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function convertToTemplate(ContractTemplateActionRequest $request, Contract $contract)
    {
        if (Auth::user()->can('convert-contract-to-template') && Contract::visible()->whereKey($contract->id)->exists()) {
            $validated = $request->validated();

            $template = new Contract();
            $template->fill($validated);
            $template->source_type = 'template';
            $template->creator_id = Auth::id();
            $template->created_by = creatorId();
            $template->description = $contract->description;
            $template->scope_of_work = $contract->scope_of_work;
            $template->save();

            $this->copyEntries($request, $contract, $template, 'contract');

            ConvertContractToTemplate::dispatch($contract, $template);

            return back()->with('success', __('The contract has been converted successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function preview(Contract $contractTemplate)
    {
        if (
            Auth::user()->can('preview-contract-templates') &&
            $this->isVisible($contractTemplate)
        ) {
            return Inertia::render('ContractTemplate/ContractTemplates/Preview', [
                'template' => $contractTemplate->load(['contractType', 'user:id,name'])
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    private function isVisible(Contract $contractTemplate): bool
    {
        return Contract::visibleTemplates()->whereKey($contractTemplate->id)->exists();
    }

    /** Copy the ticked comments, notes and attachments, but only the ones this user may see on the original. */
    private function copyEntries(Request $request, Contract $from, Contract $to, string $permission): void
    {
        $owners = ['comments' => 'user_id', 'notes' => 'user_id', 'attachments' => 'uploaded_by'];
        $fields = ['comments' => ['comment'], 'notes' => ['note'], 'attachments' => ['file_name', 'file_path']];

        foreach ($owners as $relation => $owner) {
            if (!$request->boolean("{$relation}_duplicate")) {
                continue;
            }

            $query = $from->$relation()->where('created_by', creatorId());
            if (!Auth::user()->can("manage-any-{$permission}-{$relation}")) {
                if (!Auth::user()->can("manage-own-{$permission}-{$relation}")) {
                    continue;
                }
                $query->where($owner, Auth::id());
            }

            foreach ($query->get() as $entry) {
                $to->$relation()->create($entry->only($fields[$relation]) + [
                    $owner => Auth::id(),
                    'creator_id' => Auth::id(),
                    'created_by' => creatorId(),
                ]);
            }
        }
    }
}
