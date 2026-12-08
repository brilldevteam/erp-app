<?php

namespace Workdo\SuggestionBox\Http\Controllers;

use Workdo\SuggestionBox\Models\Suggestion;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\SuggestionBox\Models\SuggestionCategory;
use Workdo\SuggestionBox\Models\SuggestionView;
use Workdo\SuggestionBox\Events\CreateSuggestion;
use Workdo\SuggestionBox\Events\DestroySuggestion;
use Workdo\SuggestionBox\Http\Requests\StoreSuggestionRequest;
use Workdo\SuggestionBox\Http\Requests\UpdateSuggestionRequest;
use Workdo\SuggestionBox\Events\UpdateSuggestion;

class SuggestionController extends Controller
{
    public function index()
    {
        if (Auth::user()->can('manage-suggestions')) {
            $suggestions = Suggestion::query()
                ->with(['category:id,name,color', 'user:id,name', 'respondedBy:id,name'])
                ->withExists(['votes as has_voted' => function ($query) {
                    $query->where('user_id', Auth::id());
                }])
                ->visibleToMe()
                ->when(request('name'), function ($q) {
                    $q->where(function ($query) {
                        $query->where('title', 'like', '%' . request('name') . '%');
                        $query->orWhere('description', 'like', '%' . request('name') . '%');
                    });
                })
                ->when(request('status') !== null && request('status') !== '' && request('status') !== 'all', fn($q) => $q->where('status', request('status')))
                ->when(request('category_id') !== null && request('category_id') !== '' && request('category_id') !== 'all', fn($q) => $q->where('category_id', request('category_id')))
                ->when(in_array(request('sort'), ['title', 'votes_count', 'views_count', 'created_at', 'status'], true), fn($q) => $q->orderBy(request('sort'), request('direction') === 'desc' ? 'desc' : 'asc'), fn($q) => $q->latest())
                ->paginate(min(100, max(1, (int) request('per_page', 10))))
                ->withQueryString()
                ->through(fn($suggestion) => $suggestion->hideAuthor());

            $categories = SuggestionCategory::where('created_by', creatorId())->where('is_active', true)->orderBy('display_order')->select('id', 'name', 'color')->get();

            return Inertia::render('SuggestionBox/Suggestions/Index', [
                'suggestions' => $suggestions,
                'categories'  => $categories,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreSuggestionRequest $request)
    {
        if (Auth::user()->can('create-suggestions')) {
            $validated = $request->validated();

            $exists = Suggestion::where('user_id', Auth::id())
                ->where('title', $validated['title'])
                ->exists();

            if ($exists) {
                return redirect()->route('suggestions.index')->with('error', __('You have already submitted a suggestion with this title.'));
            }

            $suggestion               = new Suggestion();
            $suggestion->title        = $validated['title'];
            $suggestion->category_id  = $validated['category_id'];
            $suggestion->description  = $validated['description'];
            $suggestion->is_anonymous = $validated['is_anonymous'] ?? false;
            $suggestion->user_id      = Auth::id();
            $suggestion->creator_id   = Auth::id();
            $suggestion->created_by   = creatorId();
            $suggestion->save();

            CreateSuggestion::dispatch($request, $suggestion);

            return redirect()->route('suggestions.index')->with('success', __('The suggestion has been created successfully.'));
        } else {
            return redirect()->route('suggestions.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateSuggestionRequest $request, Suggestion $suggestion)
    {
        if (Auth::user()->can('edit-suggestions') && $suggestion->status === 'new' && $suggestion->user_id == Auth::id()) {
            $validated = $request->validated();

            $suggestion->update([
                'title'        => $validated['title'],
                'category_id'  => $validated['category_id'],
                'description'  => $validated['description'],
                'is_anonymous' => $validated['is_anonymous'] ?? false,
            ]);

            UpdateSuggestion::dispatch($request, $suggestion);

            return redirect()->route('suggestions.my-suggestions')->with('success', __('The suggestion has been updated successfully.'));
        } else {
            return redirect()->route('suggestions.index')->with('error', __('Permission denied'));
        }
    }

    public function show(Suggestion $suggestion)
    {
        if (Auth::user()->can('view-suggestions')) {
            if (!$suggestion->isVisibleToMe()) {
                return redirect()->route('suggestions.index')->with('error', __('Permission denied'));
            }

            // The author's own view is not listed: it would give away who wrote an anonymous suggestion.
            $hasViewed = $suggestion->user_id == Auth::id() || SuggestionView::where('suggestion_id', $suggestion->id)
                ->where('user_id', Auth::id())
                ->exists();

            if (!$hasViewed) {
                SuggestionView::create([
                    'suggestion_id' => $suggestion->id,
                    'user_id' => Auth::id(),
                ]);

                $suggestion->increment('views_count');
            }

            $suggestion->load(['category:id,name,color', 'user:id,name', 'respondedBy:id,name', 'votes.user:id,name', 'views.user:id,name']);

            $voters = $suggestion->votes->pluck('user.name')->filter()->values();
            $suggestion->voters = $voters;

            $viewers = $suggestion->views->where('user_id', '!=', $suggestion->user_id)->pluck('user.name')->filter()->values();
            $suggestion->viewers = $viewers;
            $suggestion->unsetRelation('votes')->unsetRelation('views')->hideAuthor();

            return Inertia::render('SuggestionBox/Suggestions/View', [
                'suggestion' => $suggestion,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(Suggestion $suggestion)
    {
        // Without "manage any" only the own suggestion, and only while nobody has handled it yet.
        $mayDelete = Auth::user()->can('manage-any-suggestions')
            || ($suggestion->user_id == Auth::id() && $suggestion->status === 'new');

        if (Auth::user()->can('delete-suggestions') && $suggestion->created_by == creatorId() && $mayDelete) {
            DestroySuggestion::dispatch($suggestion);
            $suggestion->delete();

            return redirect()->back()->with('success', __('The suggestion has been deleted.'));
        } else {
            return redirect()->route('suggestions.index')->with('error', __('Permission denied'));
        }
    }

    public function mySuggestions()
    {
        if (Auth::user()->can('manage-own-suggestions')) {
            $suggestions = Suggestion::query()
                ->with(['category:id,name,color', 'respondedBy:id,name'])
                ->where('user_id', Auth::id())
                ->where('created_by', creatorId())
                ->when(request('search'), function ($q, $search) {
                    $q->where(function ($query) use ($search) {
                        $query->where('title', 'like', '%' . $search . '%')
                            ->orWhere('description', 'like', '%' . $search . '%');
                    });
                })
                ->when(request('category_id') && request('category_id') !== 'all', fn($q) => $q->where('category_id', request('category_id')))
                ->when(request('status') && request('status') !== 'all', fn($q) => $q->where('status', request('status')))
                ->orderBy('created_at', 'desc')
                ->paginate(min(100, max(1, (int) request('per_page', 10))))
                ->withQueryString()
                ->through(fn($suggestion) => $suggestion->hideAuthor());

            $categories = SuggestionCategory::where('created_by', creatorId())
                ->where('is_active', true)
                ->orderBy('display_order')
                ->select('id', 'name', 'color')
                ->get();

            return Inertia::render('SuggestionBox/Suggestions/MySuggestions', [
                'suggestions' => $suggestions,
                'categories'  => $categories,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }
}
