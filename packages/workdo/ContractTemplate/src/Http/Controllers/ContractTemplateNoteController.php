<?php

namespace Workdo\ContractTemplate\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Workdo\Contract\Models\Contract;
use Workdo\Contract\Models\ContractNote;

class ContractTemplateNoteController extends Controller
{
    public function store(Request $request, Contract $contractTemplate)
    {
        if (Auth::user()->can('create-contract-template-notes') && Contract::visibleTemplates()->whereKey($contractTemplate->id)->exists()) {
            $request->validate([
                'note' => 'required|string|max:1000'
            ]);

            $contractTemplate->notes()->create([
                'note' => $request->note,
                'user_id' => Auth::id(),
                'creator_id' => Auth::id(),
                'created_by' => creatorId(),

            ]);

            return back()->with('success', __('The note has been added successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function update(Request $request, ContractNote $note)
    {
        if (Auth::user()->can('edit-contract-template-notes') && $this->ownsEntry($note)) {
            $request->validate([
                'note' => 'required|string|max:1000'
            ]);

            $note->update([
                'note' => $request->note,
                'is_edited' => true,
            ]);

            return back()->with('success', __('The note has been updated successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(ContractNote $note)
    {
        if (Auth::user()->can('delete-contract-template-notes') && $this->ownsEntry($note)) {
            $note->delete();
            return back()->with('success', __('The note has been deleted.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    /** Entries of a template this user can open: their own, or any for the company owner. */
    private function ownsEntry(ContractNote $note): bool
    {
        return Contract::visibleTemplates()->whereKey($note->contract_id)->exists()
            && in_array(Auth::id(), [(int) $note->user_id, (int) $note->created_by], true);
    }
}
