<?php

namespace Workdo\Contract\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Workdo\Contract\Models\Contract;
use Workdo\Contract\Models\ContractNote;

class ContractNoteController extends Controller
{
    public function store(Request $request, Contract $contract)
    {
        if (Auth::user()->can('create-contract-notes')) {
            Contract::visible()->findOrFail($contract->id);

            $request->validate([
                'note' => 'required|string|max:1000',
            ]);

            $note = new ContractNote();
            $note->contract_id = $contract->id;
            $note->note = $request->note;
            $note->user_id = Auth::id();
            $note->creator_id = Auth::id();
            $note->created_by = creatorId();
            $note->save();

            return back()->with('success', __('The note has been created successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function update(Request $request, ContractNote $note)
    {
        if (Auth::user()->can('edit-contract-notes') && $this->ownsEntry($note)) {
            $request->validate([
                'note' => 'required|string|max:1000',
            ]);

            $note->note = $request->note;
            $note->is_edited = true;
            $note->save();

            return back()->with('success', __('The note details are updated successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(ContractNote $note)
    {
        if (Auth::user()->can('delete-contract-notes') && $this->ownsEntry($note)) {
            $note->delete();
            return back()->with('success', __('The note has been deleted.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    /** Same rule as the screen: people change only their own entries, the company owner changes all. */
    private function ownsEntry(ContractNote $note): bool
    {
        return in_array(Auth::id(), [(int) $note->user_id, (int) $note->created_by], true);
    }
}
