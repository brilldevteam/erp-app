<?php

namespace Workdo\Contract\Http\Controllers;

use Workdo\Contract\Models\Contract;
use Workdo\Contract\Http\Requests\StoreContractRequest;
use Workdo\Contract\Http\Requests\UpdateContractRequest;
use Workdo\Contract\Http\Requests\DuplicateContractRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use App\Models\User;
use Workdo\Contract\Events\StatusChangeContract;
use Workdo\Contract\Events\CreateContract;
use Workdo\Contract\Events\UpdateContract;
use Workdo\Contract\Events\DestroyContract;
use Workdo\Contract\Models\ContractType;

class ContractController extends Controller
{
    private function fillContract(Contract $contract, array $validated): void
    {
        if (array_key_exists('amount_paid', $validated)) {
            $validated['amount_paid'] ??= 0; // the column does not accept empty
        }
        $contract->fill($validated);
    }

    private function dateFilter(string $name): ?string
    {
        $time = is_string(request($name)) ? strtotime(request($name)) : false;

        return $time ? date('Y-m-d', $time) : null;
    }

    public function index()
    {
        if (Auth::user()->can('manage-contracts')) {
            $contract = Contract::query()
                ->with(['user:id,name,avatar', 'contractType', 'renewals' => function ($q) {
                    $q->latest()->limit(1);
                }])
                ->visible()
                ->when(request('subject'), function ($q) {
                    $searchTerm = request('subject');
                    $numericSearch = preg_replace('/[^0-9.]/', '', $searchTerm);

                    $q->where(function ($query) use ($searchTerm, $numericSearch) {
                        $query->where('subject', 'like', '%' . $searchTerm . '%')
                            ->orWhere('description', 'like', '%' . $searchTerm . '%')
                            ->orWhere('contract_number', 'like', '%' . $searchTerm . '%');
                        if ($numericSearch) {
                            $query->orWhere('value', 'like', '%' . $numericSearch . '%');
                        }
                    });
                })
                ->when(request('type_id') && request('type_id') !== '', fn($q) => $q->where('type_id', request('type_id')))
                ->when(request('status') !== null && request('status') !== '', fn($q) => $q->where('status', request('status')))
                ->when(request('expiring_soon') === '1', fn($q) => $q
                    ->whereNotIn('status', ['closed', 'declined'])
                    ->whereDate('end_date', '>=', now())
                    ->whereDate('end_date', '<=', now()->addDays(30))
                )
                ->when(request('user_id') && request('user_id') !== '', fn($q) => $q->where('user_id', request('user_id')))
                ->when($this->dateFilter('date_from'), fn($q, $date) => $q->whereDate('start_date', '>=', $date))
                ->when($this->dateFilter('date_to'), fn($q, $date) => $q->whereDate('start_date', '<=', $date))

                ->when(in_array(request('sort'), ['contract_number', 'subject', 'value', 'start_date', 'end_date', 'status', 'created_at'], true), fn($q) => $q->orderBy(request('sort'), request('direction') === 'desc' ? 'desc' : 'asc'), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            $users = User::select('id', 'name')->emp([], ['vendor', 'client'])->where(function ($q) {
                if (Auth::user()->id == creatorId()) {
                    $q->where('created_by', creatorId());
                } else {
                    $q->where('id', Auth::id());
                }
            })->get();

            $contracttypes = ContractType::where(function ($q) {
                if (Auth::user()->can('manage-any-contract-types')) {
                    $q->where('created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-contract-types')) {
                    $q->where('creator_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->where('is_active', true)->select('id', 'name')->get();

            // Shared base query for stats
            $baseQuery = Contract::query()
                ->visible();

            $allContracts = (clone $baseQuery)
                ->selectRaw('status, COUNT(*) as count')
                ->groupBy('status')
                ->pluck('count', 'status')
                ->toArray();

            $expiringSoon = (clone $baseQuery)
                ->whereNotIn('status', ['closed', 'declined'])
                ->whereDate('end_date', '>=', now())
                ->whereDate('end_date', '<=', now()->addDays(30))
                ->count();

            $stats = [
                'total' => array_sum($allContracts),
                'pending' => $allContracts['pending'] ?? 0,
                'accepted' => $allContracts['accepted'] ?? 0,
                'closed' => $allContracts['closed'] ?? 0,
                'declined' => $allContracts['declined'] ?? 0,
                'expiring_soon' => $expiringSoon,
            ];

            return Inertia::render('Contract/Contracts/Index', [
                'contracts' => $contract,
                'users' => $users,
                'contracttypes' => $contracttypes,
                'stats' => $stats,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreContractRequest $request)
    {
        if (Auth::user()->can('create-contracts')) {
            $validated = $request->validated();

            $contract = new Contract();
            $this->fillContract($contract, $validated);
            $contract->creator_id = Auth::id();
            $contract->created_by = creatorId();
            $contract->save();

            CreateContract::dispatch($request, $contract);

            return redirect()->route('contract.index')->with('success', __('The contract has been created successfully.'));
        } else {
            return redirect()->route('contract.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateContractRequest $request, $id)
    {
        if (Auth::user()->can('edit-contracts')) {
            $contract = Contract::visible()->find($id);

            if (!$contract) {
                return redirect()->route('contract.index')->with('error', __('The contract not found.'));
            }

            $validated = $request->validated();

            $this->fillContract($contract, $validated);
            $contract->save();

            UpdateContract::dispatch($request, $contract);

            return redirect()->back()->with('success', __('The contract details are updated successfully.'));
        } else {
            return redirect()->route('contract.index')->with('error', __('Permission denied'));
        }
    }

    public function updateStatus(Request $request, $id)
    {
        if (Auth::user()->can('edit-contracts')) {
            $contract = Contract::visible()->find($id);

            if (!$contract) {
                return redirect()->route('contract.index')->with('error', __('Contract not found.'));
            }

            $request->validate([
                'status' => 'required|in:pending,accepted,declined,closed'
            ]);

            $contract->status = $request->status;
            $contract->save();

            StatusChangeContract::dispatch($request, $contract);

            return redirect()->back()->with('success', __('The contract status updated successfully.'));
        } else {
            return redirect()->route('contract.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy($id)
    {
        if (Auth::user()->can('delete-contracts')) {
            $contract = Contract::visible()->find($id);

            if (!$contract) {
                return redirect()->route('contract.index')->with('error', __('The contract not found.'));
            }

            DestroyContract::dispatch($contract);
            $contract->delete();

            return redirect()->back()->with('success', __('The contract has been deleted.'));
        } else {
            return redirect()->route('contract.index')->with('error', __('Permission denied'));
        }
    }

    public function show($id)
    {
        if (Auth::user()->can('view-contracts')) {
            $contract = Contract::visible()->find($id);

            if (!$contract) {
                return redirect()->route('contract.index')->with('error', __('The contract not found.'));
            }

            $contract->load([
                'user:id,name,avatar',
                'contractType',
                'attachments' => function ($query) {
                    if (Auth::user()->can('manage-any-contract-attachments')) {
                        $query->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-contract-attachments')) {
                        $query->where('uploaded_by', Auth::id());
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                },
                'attachments.uploader:id,name',
                'comments' => function ($query) {
                    if (Auth::user()->can('manage-any-contract-comments')) {
                        $query->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-contract-comments')) {
                        $query->where('user_id', Auth::id());
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                },
                'notes' => function ($query) {
                    if (Auth::user()->can('manage-any-contract-notes')) {
                        $query->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-contract-notes')) {
                        $query->where('user_id', Auth::id());
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                },
                'renewals' => function ($query) {
                    if (Auth::user()->can('manage-any-contract-renewals')) {
                        $query->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-contract-renewals')) {
                        $query->where('creator_id', Auth::id());
                    } else {
                        $query->whereRaw('1 = 0');
                    }

                    $query->with('creator:id,name,avatar')->latest();
                },
                'signatures.user:id,name,avatar'
            ]);

            return Inertia::render('Contract/Contracts/Show', [
                'contract' => $contract,
            ]);
        } else {
            return redirect()->route('contract.index')->with('error', __('Permission denied'));
        }
    }

    public function preview($id)
    {
        if (Auth::user()->can('preview-contracts')) {
            $contract = Contract::visible()->with(['user:id,name,avatar', 'contractType', 'signatures.user:id,name,avatar'])->find($id);

            if (!$contract) {
                return redirect()->route('contract.index')->with('error', __('The contract not found.'));
            }

            return Inertia::render('Contract/Contracts/Preview', [
                'contract' => $contract,
            ]);
        } else {
            return redirect()->route('contract.index')->with('error', __('Permission denied'));
        }
    }

    public function duplicate(DuplicateContractRequest $request, $id)
    {
        if (Auth::user()->can('duplicate-contracts')) {
            $originalContract = Contract::visible()->find($id);

            if (!$originalContract) {
                return redirect()->route('contract.index')->with('error', __('The contract not found.'));
            }

            $validated = $request->validated();

            $duplicateContract = new Contract();
            $this->fillContract($duplicateContract, $validated);
            $duplicateContract->scope_of_work = $originalContract->scope_of_work;
            $duplicateContract->source_type = 'contract';
            $duplicateContract->creator_id = Auth::id();
            $duplicateContract->created_by = creatorId();
            $duplicateContract->save();

            return redirect()->route('contract.index')->with('success', __('The contract has been duplicated successfully.'));
        } else {
            return redirect()->route('contract.index')->with('error', __('Permission denied'));
        }
    }
}
