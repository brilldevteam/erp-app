<?php

namespace Workdo\Hrm\Http\Controllers;

use Workdo\Hrm\Models\Holiday;
use Workdo\Hrm\Models\HolidayType;
use Workdo\Hrm\Http\Requests\StoreHolidayRequest;
use Workdo\Hrm\Http\Requests\UpdateHolidayRequest;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Hrm\Events\CreateHoliday;
use Workdo\Hrm\Events\DestroyHoliday;
use Workdo\Hrm\Events\UpdateHoliday;


class HolidayController extends Controller
{
    public function index()
    {
        if(Auth::user()->can('manage-holidays')){
            $holidays = Holiday::with('holidayType')

                ->where(function($q) {
                    if(Auth::user()->can('manage-any-holidays')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-holidays')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('name'), function($q) {
                    $q->where(function($query) {
                        $query->where('name', 'like', '%' . request('name') . '%')
                              ->orWhereHas('holidayType', function($typeQuery) {
                                  $typeQuery->where('holiday_type', 'like', '%' . request('name') . '%');
                              });
                    });
                })
                ->when(request('holiday_type_id') && request('holiday_type_id') !== 'all', fn($q) => $q->where('holiday_type_id', request('holiday_type_id')))
                ->when(request('start_date'), fn($q) => $q->whereDate('start_date', '>=', request('start_date')))
                ->when(request('end_date'), fn($q) => $q->whereDate('end_date', '<=', request('end_date')))
                ->when(request('is_paid') !== null && request('is_paid') !== '' && request('is_paid') !== 'all', fn($q) => $q->where('is_paid', (bool) request('is_paid')))
                ->when(request('sort'), fn($q) => $q->orderBy(request('sort'), request('direction', 'asc')), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            // Company-wide totals for the summary cards, limited exactly like the list above.
            $holidayScope = Holiday::query()->where(function ($q) {
                if (Auth::user()->can('manage-any-holidays')) {
                    $q->where('created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-holidays')) {
                    $q->where('creator_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            });
            $today = now()->startOfDay();
            $yearStart = now()->startOfYear();
            $yearEnd = now()->endOfYear()->startOfDay();
            // Days off this year: each holiday's days that fall inside the current year.
            $daysOffThisYear = (clone $holidayScope)
                ->whereDate('start_date', '<=', $yearEnd)
                ->whereDate('end_date', '>=', $yearStart)
                ->get(['start_date', 'end_date'])
                ->sum(function ($holiday) use ($yearStart, $yearEnd) {
                    $from = $holiday->start_date->copy()->max($yearStart);
                    $to = ($holiday->end_date ?? $holiday->start_date)->copy()->min($yearEnd);
                    return $to->lt($from) ? 0 : $from->diffInDays($to) + 1;
                });
            $summary = [
                'total' => (clone $holidayScope)->count(),
                'today' => (clone $holidayScope)->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)->count(),
                'upcoming' => (clone $holidayScope)->whereDate('start_date', '>', $today)->count(),
                'days_off_this_year' => (int) $daysOffThisYear,
            ];

            return Inertia::render('Hrm/Holidays/Index', [
                'holidays' => $holidays,
                'summary' => $summary,
                'holidayTypes' => HolidayType::where('created_by', creatorId())->select('id', 'holiday_type')->get(),
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreHolidayRequest $request)
    {
        if(Auth::user()->can('create-holidays')){
            $validated = $request->validated();

            $validated['is_paid'] = $request->boolean('is_paid', false);

            $holiday = new Holiday();
            $holiday->name = $validated['name'];
            $holiday->start_date = $validated['start_date'];
            $holiday->end_date = $validated['end_date'];
            $holiday->holiday_type_id = $validated['holiday_type_id'];
            $holiday->description = $validated['description'];
            $holiday->is_paid = $validated['is_paid']; 

            $holiday->creator_id = Auth::id();
            $holiday->created_by = creatorId();
            $holiday->save();

            CreateHoliday::dispatch($request, $holiday);

            return back()->with('success', __('The holiday has been created successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateHolidayRequest $request, Holiday $holiday)
    {
        if(Auth::user()->can('edit-holidays')){
            $validated = $request->validated();

            $validated['is_paid'] = $request->boolean('is_paid', false); 

            $holiday->name = $validated['name'];
            $holiday->start_date = $validated['start_date'];
            $holiday->end_date = $validated['end_date'];
            $holiday->holiday_type_id = $validated['holiday_type_id'];
            $holiday->description = $validated['description'];
            $holiday->is_paid = $validated['is_paid']; 

            $holiday->save();

            UpdateHoliday::dispatch($request, $holiday);

            return back()->with('success', __('The holiday details are updated successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(Holiday $holiday)
    {
        if(Auth::user()->can('delete-holidays')){
            DestroyHoliday::dispatch($holiday);
            $holiday->delete();

            return back()->with('success', __('The holiday has been deleted.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function calendar()
    {
        if (Auth::user()->can('manage-holidays')) {
            $query = Holiday::query()->with('holidayType');

            if (Auth::user()->can('manage-any-holidays')) {
                $query->where('created_by', creatorId());
            } elseif (Auth::user()->can('manage-own-holidays')) {
                $query->where('creator_id', Auth::id());
            } else {
                $query->whereRaw('1 = 0');
            }

            $holidays = $query->orderBy('id', 'desc')
                ->get()
                ->map(function ($holiday) {
                    return [
                        'id' => $holiday->id,
                        'title' => $holiday->name,
                        'startDate' => $holiday->start_date,
                        'endDate' => $holiday->end_date,
                        'description' => $holiday->description ?? '',
                        'type' => $holiday->holidayType->holiday_type ?? 'holiday',
                        'color' => $holiday->color ?? '#ef4444',
                        'is_paid' => $holiday->is_paid,
                        'holidayTypeId' => $holiday->holiday_type_id,
                    ];
                });

            return Inertia::render('Hrm/Holidays/Calendar', [
                'holidays' => $holidays->toArray(),
                'holidayTypes' => HolidayType::where('created_by', creatorId())->select('id', 'holiday_type')->get(),
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }
}