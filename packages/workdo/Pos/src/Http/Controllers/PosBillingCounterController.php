<?php

namespace Workdo\Pos\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Pos\Models\PosBillingCounter;
use Workdo\Pos\Models\Pos;
use Workdo\Pos\Models\PosItem;
use Workdo\Pos\Models\PosPayment;
use Workdo\Pos\Models\PosReturn;
use Workdo\Pos\Http\Requests\StorePosBillingCounterRequest;
use Workdo\Pos\Http\Requests\UpdatePosBillingCounterRequest;
use Workdo\Pos\Events\CreatePosBillingCounter;
use Workdo\Pos\Events\UpdatePosBillingCounter;
use Workdo\Pos\Events\DestroyPosBillingCounter;


class PosBillingCounterController extends Controller
{
    public function index(Request $request)
    {
        if (Auth::user()->can('manage-pos-billing-counters')) {
            $query = PosBillingCounter::where('created_by', creatorId());

            if ($request->filled('search')) {
                $search = $request->get('search');
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('code', 'like', "%{$search}%");
                });
            }

            if ($request->filled('status')) {
                $query->where('status', $request->get('status') === 'active' ? 1 : 0);
            }

            $sortField    = $request->get('sort', 'created_at');
            $sortDirection = $request->get('direction') === 'asc' ? 'asc' : 'desc';

            $allowedSorts = ['name', 'code', 'status', 'created_at'];
            if (in_array($sortField, $allowedSorts)) {
                $query->orderBy($sortField, $sortDirection);
            } else {
                $query->latest();
            }

            $perPage  = min(max((int) $request->get('per_page', 10), 1), 100);
            $counters = $query->paginate($perPage)->withQueryString();

            $today = now()->toDateString();

            $counters->getCollection()->transform(function ($counter) use ($today) {
                $allPosIds   = Pos::where('billing_counter_id', $counter->id)->pluck('id');
                $todayPosIds = Pos::where('billing_counter_id', $counter->id)
                    ->whereDate('created_at', $today)->pluck('id');

                $todayItems = PosItem::whereIn('pos_id', $todayPosIds);

                $counter->orders_count   = $allPosIds->count();
                $counter->total_sales    = PosPayment::whereIn('pos_id', $allPosIds)->sum('amount');
                $counter->total_discount = (clone $todayItems)->sum('item_discount_amount');
                $counter->total_tax      = (clone $todayItems)->sum('tax_amount');
                $counter->return_amount  = PosReturn::whereIn('original_pos_id', $todayPosIds)->sum('total_amount');
                $counter->today_sales    = PosPayment::whereIn('pos_id', $todayPosIds)->sum('amount');
                $counter->today_profit   = (clone $todayItems)->sum('subtotal')
                    - (clone $todayItems)->sum('item_discount_amount');
                $counter->opened_at      = Pos::where('billing_counter_id', $counter->id)->min('pos_date');

                return $counter;
            });

            return Inertia::render('Pos/PosCounter/Index', [
                'counters' => $counters,
            ]);
        }

        return redirect()->route('pos.index')->with('error', __('Permission denied'));
    }

    public function store(StorePosBillingCounterRequest $request)
    {
        if (Auth::user()->can('create-pos-billing-counters')) {
            $validated = $request->validated();

            $counter             = new PosBillingCounter();
            $counter->name        = $validated['name'];
            $counter->code        = $validated['code'];
            $counter->status      = $validated['status'] ?? true;
            $counter->description = $validated['description'] ?? null;
            $counter->creator_id  = Auth::id();
            $counter->created_by  = creatorId();
            app(AuditTrail::class)->created(function () use ($request, $counter) {
                $counter->save();
                // A listener saves the bank account on the counter.
                CreatePosBillingCounter::dispatch($request, $counter);

                return $counter;
            });

            return back()->with('success', __('The pos Billing Counter has been created successfully.'));
        }

        return redirect()->route('pos.counters')->with('error', __('Permission denied'));
    }

    public function update(UpdatePosBillingCounterRequest $request, PosBillingCounter $pos_billing_counter)
    {
        if (Auth::user()->can('edit-pos-billing-counters') && $pos_billing_counter->created_by == creatorId()) {
            $validated = $request->validated();

            $pos_billing_counter->name        = $validated['name'];
            $pos_billing_counter->code        = $validated['code'];
            $pos_billing_counter->status      = $validated['status'] ?? true;
            $pos_billing_counter->description = $validated['description'] ?? null;
            app(AuditTrail::class)->record($pos_billing_counter, 'changed', function () use ($request, $pos_billing_counter) {
                $pos_billing_counter->save();
                UpdatePosBillingCounter::dispatch($request, $pos_billing_counter);
            });

            return back()->with('success', __('The pos Billing Counter has been updated successfully.'));
        }

        return redirect()->route('pos.counters')->with('error', __('Permission denied'));
    }

    public function destroy(PosBillingCounter $pos_billing_counter)
    {
        if (Auth::user()->can('delete-pos-billing-counters') && $pos_billing_counter->created_by == creatorId()) {

            app(AuditTrail::class)->record($pos_billing_counter, 'deleted', function () use ($pos_billing_counter) {
                DestroyPosBillingCounter::dispatch($pos_billing_counter);
                $pos_billing_counter->delete();
            });

            return back()->with('success', __('The pos Billing Counter has been deleted.'));
        }

        return redirect()->route('pos.counters')->with('error', __('Permission denied'));
    }
}
