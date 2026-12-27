<?php

namespace Workdo\Pos\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\Pos\Models\PosKitchenOrder;
use Workdo\Pos\Models\PosTable;

/** Dining tables of the company (restaurant part of POS). */
class PosTableController extends Controller
{
    public function index()
    {
        abort_unless(Auth::user()->can('manage-pos-tables'), 403);

        return Inertia::render('Pos/Restaurant/Tables', [
            'tables' => PosTable::where('created_by', creatorId())->orderBy('name')->get(['id', 'name', 'seats', 'is_active']),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(Auth::user()->can('manage-pos-tables'), 403);
        $data = $this->validated($request);
        PosTable::create($data + ['creator_id' => Auth::id(), 'created_by' => creatorId()]);

        return back()->with('success', __('The table has been created.'));
    }

    public function update(Request $request, PosTable $table)
    {
        abort_unless(Auth::user()->can('manage-pos-tables') && $table->created_by == creatorId(), 403);
        $data = $this->validated($request, $table->id);
        if (! $data['is_active'] && $this->hasOpenOrder($table)) {
            return back()->with('error', __('This table has an open order. Bill or cancel it first.'));
        }
        $table->update($data);

        return back()->with('success', __('The table has been updated.'));
    }

    public function destroy(PosTable $table)
    {
        abort_unless(Auth::user()->can('manage-pos-tables') && $table->created_by == creatorId(), 403);
        if ($this->hasOpenOrder($table)) {
            return back()->with('error', __('This table has an open order. Bill or cancel it first.'));
        }
        $table->delete();

        return back()->with('success', __('The table has been deleted.'));
    }

    private function hasOpenOrder(PosTable $table): bool
    {
        return PosKitchenOrder::where('created_by', creatorId())->where('pos_table_id', $table->id)->where('status', PosKitchenOrder::OPEN)->exists();
    }

    private function validated(Request $request, ?int $ignore = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('pos_tables', 'name')->where('created_by', creatorId())->ignore($ignore)],
            'seats' => ['required', 'integer', 'min:1', 'max:100'],
            'is_active' => ['required', 'boolean'],
        ]);
    }
}
