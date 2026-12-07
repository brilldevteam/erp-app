<?php

namespace Workdo\Contract\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Workdo\Contract\Models\Contract;
use Workdo\Contract\Models\ContractComment;

class ContractCommentController extends Controller
{
    public function store(Request $request, Contract $contract)
    {
        if (Auth::user()->can('create-contract-comments')) {
            Contract::visible()->findOrFail($contract->id);

            $request->validate([
                'comment' => 'required|string|max:1000',
            ]);

            $comment = new ContractComment();
            $comment->contract_id = $contract->id;
            $comment->comment = $request->comment;
            $comment->user_id = Auth::id();
            $comment->creator_id = Auth::id();
            $comment->created_by = creatorId();
            $comment->save();

            return back()->with('success', __('The comment has been created successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function update(Request $request, ContractComment $comment)
    {
        if (Auth::user()->can('edit-contract-comments') && $this->ownsEntry($comment)) {
            $request->validate([
                'comment' => 'required|string|max:1000',
            ]);

            $comment->comment = $request->comment;
            $comment->is_edited = true;
            $comment->save();

            return back()->with('success', __('The comment details are updated successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(ContractComment $comment)
    {
        if (Auth::user()->can('delete-contract-comments') && $this->ownsEntry($comment)) {
            $comment->delete();
            return back()->with('success', __('The comment has been deleted.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    /** Same rule as the screen: people change only their own entries, the company owner changes all. */
    private function ownsEntry(ContractComment $comment): bool
    {
        return in_array(Auth::id(), [(int) $comment->user_id, (int) $comment->created_by], true);
    }
}
