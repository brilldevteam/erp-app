<?php

namespace Workdo\Contract\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Workdo\Contract\Models\Contract;
use Workdo\Contract\Models\ContractRenewal;
use Workdo\Contract\Http\Requests\StoreContractRenewalRequest;
use Workdo\Contract\Http\Requests\UpdateContractRenewalRequest;
use Workdo\Contract\Events\CreateContractRenewal;
use Workdo\Contract\Events\UpdateContractRenewal;
use Workdo\Contract\Events\DestroyContractRenewal;

class ContractRenewalController extends Controller
{
    public function store(StoreContractRenewalRequest $request, Contract $contract)
    {
        if (Auth::user()->can('create-contract-renewals')) {
            Contract::visible()->findOrFail($contract->id);

            $renewal = new ContractRenewal();
            $renewal->contract_id = $contract->id;
            $renewal->start_date = $request->start_date;
            $renewal->end_date = $request->end_date;
            $renewal->value = $request->value;
            $renewal->status = $request->status;
            $renewal->notes = $request->notes;
            $renewal->creator_id = Auth::id();
            $renewal->created_by = creatorId();
            $renewal->save();

            CreateContractRenewal::dispatch($request, $renewal);

            return back()->with('success', __('The renewal has been created successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateContractRenewalRequest $request, ContractRenewal $renewal)
    {
        if (Auth::user()->can('edit-contract-renewals') && $this->ownsEntry($renewal)) {
            $renewal->start_date = $request->start_date;
            $renewal->end_date = $request->end_date;
            $renewal->value = $request->value;
            $renewal->status = $request->status;
            $renewal->notes = $request->notes;
            $renewal->save();

            UpdateContractRenewal::dispatch($request, $renewal);

            return back()->with('success', __('The renewal details are updated successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(ContractRenewal $renewal)
    {
        if (Auth::user()->can('delete-contract-renewals') && $this->ownsEntry($renewal)) {
            DestroyContractRenewal::dispatch($renewal);
            $renewal->delete();

            return back()->with('success', __('The renewal has been deleted.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    /** Same rule as the screen: people change only their own entries, the company owner changes all. */
    private function ownsEntry(ContractRenewal $renewal): bool
    {
        return in_array(Auth::id(), [(int) $renewal->creator_id, (int) $renewal->created_by], true);
    }
}
