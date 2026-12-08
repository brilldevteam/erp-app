<?php

namespace Workdo\SuggestionBox\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Workdo\SuggestionBox\Models\Suggestion;
use Workdo\SuggestionBox\Models\SuggestionVote;

class SuggestionVoteController extends Controller
{
    public function vote(Suggestion $suggestion)
    {
        if (!Auth::user()->can('vote-suggestions') || !$suggestion->isVisibleToMe()) {
            return redirect()->back()->with('error', __('Permission denied'));
        }

        if ($suggestion->user_id == Auth::id()) {
            return redirect()->back()->with('error', __('You cannot vote on your own suggestion'));
        }

        $added = DB::transaction(function () use ($suggestion) {
            // Locked, so two quick clicks cannot break the count.
            $suggestion = Suggestion::lockForUpdate()->findOrFail($suggestion->id);

            $removed = SuggestionVote::where('suggestion_id', $suggestion->id)->where('user_id', Auth::id())->delete();
            if (!$removed) {
                SuggestionVote::create(['suggestion_id' => $suggestion->id, 'user_id' => Auth::id()]);
            }

            $suggestion->votes_count = $suggestion->votes()->count();
            $suggestion->save();

            return !$removed;
        });

        return redirect()->back()->with('success', $added ? __('Vote added successfully') : __('Vote removed successfully'));
    }
}
