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
        if (Auth::user()->can('edit-contract-notes')) {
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
        if (Auth::user()->can('delete-contract-notes')) {
            $note->delete();
            return back()->with('success', __('The note has been deleted.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }
}
