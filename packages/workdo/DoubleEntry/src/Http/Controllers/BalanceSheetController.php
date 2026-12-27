<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\DoubleEntry\Models\BalanceSheet;
use Workdo\DoubleEntry\Models\BalanceSheetNote;
use Workdo\DoubleEntry\Models\ComparativeBalanceSheet;
use Workdo\DoubleEntry\Services\BalanceSheetService;
use Workdo\DoubleEntry\Services\AccountingReportExcelExportService;
use Workdo\DoubleEntry\Events\CreateBalanceSheet;
use Workdo\DoubleEntry\Events\FinalizeBalanceSheet;
use Workdo\DoubleEntry\Events\DestroyBalanceSheet;
use Workdo\DoubleEntry\Events\CreateBalanceSheetNote;
use Workdo\DoubleEntry\Events\DestroyBalanceSheetNote;
use Workdo\DoubleEntry\Events\YearEndClose;
use Workdo\DoubleEntry\Http\Requests\StoreBalanceSheetRequest;
use Workdo\DoubleEntry\Http\Requests\YearEndCloseRequest;
use Workdo\DoubleEntry\Http\Requests\CompareBalanceSheetRequest;
use Workdo\DoubleEntry\Http\Requests\StoreBalanceSheetNoteRequest;

class BalanceSheetController extends Controller
{
    private const YEAR_END_CLOSE_ENABLED = false;

    protected $balanceSheetService;

    public function __construct(BalanceSheetService $balanceSheetService)
    {
        $this->balanceSheetService = $balanceSheetService;
    }

    public function index(Request $request)
    {
        if(Auth::user()->can('manage-balance-sheets')){
            if(Auth::user()->can('view-balance-sheets')){
                $latestBalanceSheet = BalanceSheet::where('created_by', creatorId())
                    ->latest()
                    ->first();

                if ($latestBalanceSheet) {
                    return redirect()->route('double-entry.balance-sheets.show', $latestBalanceSheet->id);
                }
            }
            return redirect()->route('double-entry.balance-sheets.list');
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function list(Request $request)
    {
        if(Auth::user()->can('manage-balance-sheets')){
            $balanceSheets = BalanceSheet::query()
                ->where('created_by', creatorId())
                ->when(request('financial_year'), fn($q) => $q->where('financial_year', request('financial_year')))
                ->when(request('status'), fn($q) => $q->where('status', request('status')))
                ->when(in_array(request('sort'), ['balance_sheet_date', 'financial_year', 'total_assets', 'total_liabilities', 'total_equity', 'is_balanced', 'status'], true), fn($q) => $q->orderBy(request('sort'), request('direction') === 'asc' ? 'asc' : 'desc'), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            return Inertia::render('DoubleEntry/BalanceSheets/Index', [
                'balanceSheets' => $balanceSheets,
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreBalanceSheetRequest $request)
    {
        if(Auth::user()->can('create-balance-sheets')){
            try {
                $validated = $request->validated();
                $balanceSheetId = $this->balanceSheetService->generateBalanceSheet(
                    $validated['balance_sheet_date'],
                    $validated['financial_year'],
                    $validated['period_start_date']
                );

                $balanceSheet = BalanceSheet::find($balanceSheetId);
                CreateBalanceSheet::dispatch($request, $balanceSheet);

                return redirect()->route('double-entry.balance-sheets.show', $balanceSheetId)
                    ->with('success', __('Balance sheet generated successfully.'));
            } catch (\Exception $e) {
                return back()->with('error', $e->getMessage());
            }
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function show($id)
    {
        if(Auth::user()->can('view-balance-sheets')){
            $balanceSheet = BalanceSheet::with(['items.account', 'notes'])
                ->where('id', $id)
                ->where('created_by', creatorId())
                ->firstOrFail();

            if(!empty($balanceSheet))
            {
                // Group items by section
                $groupedItems = $balanceSheet->items->groupBy(['section_type', 'sub_section']);

                // Get all balance sheets including current
                $allBalanceSheets = BalanceSheet::where('created_by', creatorId())
                    ->select('id', 'balance_sheet_date', 'period_start_date', 'financial_year')
                    ->orderBy('balance_sheet_date', 'desc')
                    ->get();

                // Get other balance sheets for comparison (finalized only)
                $otherBalanceSheets = BalanceSheet::where('created_by', creatorId())
                    ->where('id', '!=', $id)
                    ->where('status', 'finalized')
                    ->select('id', 'balance_sheet_date', 'period_start_date', 'financial_year')
                    ->get();

                return Inertia::render('DoubleEntry/BalanceSheets/View', [
                    'balanceSheet' => $balanceSheet,
                    'groupedItems' => $groupedItems,
                    'allBalanceSheets' => $allBalanceSheets,
                    'otherBalanceSheets' => $otherBalanceSheets,
                    'diagnostics' => [
                        'active_accounts' => ChartOfAccount::where('is_active', true)->where('created_by', creatorId())->count(),
                        'posted_journals' => JournalEntry::where('status', 'posted')
                            ->where('created_by', creatorId())
                            ->whereDate('journal_date', '<=', $balanceSheet->balance_sheet_date)
                            ->count(),
                        'has_items' => $balanceSheet->items->isNotEmpty(),
                    ],
                ]);
            }
            return back()->with('error', __('Balance sheet not found'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function finalize(Request $request, $id)
    {
        if(Auth::user()->can('finalize-balance-sheets')){
            BalanceSheet::where('created_by', creatorId())->findOrFail($id); // only this company's

            try {
                $balanceSheet = $this->balanceSheetService->finalizeBalanceSheet($id);
                FinalizeBalanceSheet::dispatch($balanceSheet);
                return back()->with('success', __('Balance sheet finalized successfully.'));
            } catch (\Exception $e) {
                return back()->with('error', $e->getMessage());
            }
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy($id)
    {
        if(Auth::user()->can('delete-balance-sheets')){
            $balanceSheet = BalanceSheet::where('id', $id)
                ->where('created_by', creatorId())
                ->where('status', 'draft')
                ->firstOrFail();

            DestroyBalanceSheet::dispatch($balanceSheet);
            $balanceSheet->delete();
            return back()->with('success', __('Balance sheet deleted successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function addNote(StoreBalanceSheetNoteRequest $request, $id)
    {
        if(Auth::user()->can('create-balance-sheet-notes')){
            BalanceSheet::where('created_by', creatorId())->findOrFail($id); // only this company's

            $validated = $request->validated();
            $nextNoteNumber = BalanceSheetNote::where('balance_sheet_id', $id)->max('note_number') + 1;

            $note                       = new BalanceSheetNote();
            $note->balance_sheet_id     = $id;
            $note->note_number          = $nextNoteNumber;
            $note->note_title           = $validated['note_title'];
            $note->note_content         = $validated['note_content'];
            $note->creator_id           = Auth::id();
            $note->created_by           = creatorId();
            $note->save();

            CreateBalanceSheetNote::dispatch($request, $note);

            return back()->with('success', __('Note added successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function deleteNote($balanceSheetId, $noteId)
    {
        if(Auth::user()->can('delete-balance-sheet-notes')){
            $note = BalanceSheetNote::where('id', $noteId)
                ->where('balance_sheet_id', $balanceSheetId)
                ->where('created_by', creatorId())
                ->firstOrFail();

            DestroyBalanceSheetNote::dispatch($note);
            $note->delete();
            return back()->with('success', __('Note deleted successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function compare(CompareBalanceSheetRequest $request)
    {
        if(Auth::user()->can('create-balance-sheet-comparisons')){
            $validated = $request->validated();

            $comparison = ComparativeBalanceSheet::create([
                'current_period_id' => $validated['current_period_id'],
                'previous_period_id' => $validated['previous_period_id'],
                'comparison_date' => now(),
                'creator_id' => Auth::id(),
                'created_by' => creatorId()
            ]);

            return redirect()->route('double-entry.balance-sheets.comparison', $comparison->id);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function comparisons()
    {
        if(Auth::user()->can('view-balance-sheet-comparisons')){
            $comparisons = ComparativeBalanceSheet::query()
                ->with([
                    'currentPeriod:id,balance_sheet_date,period_start_date,financial_year',
                    'previousPeriod:id,balance_sheet_date,period_start_date,financial_year'
                ])
                ->where('created_by', creatorId())
                ->orderBy('created_at', 'desc')
                ->paginate(request('per_page', 10))
                ->withQueryString();

            return Inertia::render('DoubleEntry/BalanceSheets/Comparisons', [
                'comparisons' => $comparisons
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function showComparison($id)
    {
        if(Auth::user()->can('view-balance-sheets')){
            $comparison = ComparativeBalanceSheet::with([
                'currentPeriod.items.account',
                'previousPeriod.items.account'
            ])->where('created_by', creatorId())->findOrFail($id);

            return Inertia::render('DoubleEntry/BalanceSheets/Comparison', [
                'comparison' => $comparison
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function yearEndClose(YearEndCloseRequest $request)
    {
        // Turned off on purpose: WorkDo's year-end close can double balances and can run twice.
        // Keep it off until the closing logic is fixed (CEO decision, 2026-12-13).
        if (!self::YEAR_END_CLOSE_ENABLED) {
            return back()->with('error', __('Year-End Close is turned off until it is fixed.'));
        }

        if(Auth::user()->can('year-end-close')){
            try {
                $validated = $request->validated();
                $this->balanceSheetService->performYearEndClose(
                    $validated['financial_year'],
                    $validated['closing_date']
                );

                YearEndClose::dispatch($request, $validated['financial_year'], $validated['closing_date']);

                return back()->with('success', __('Year-end closing completed successfully.'));
            } catch (\Exception $e) {
                return back()->with('error', $e->getMessage());
            }
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function print($id)
    {
        if(Auth::user()->can('print-balance-sheets')){
            $balanceSheet = BalanceSheet::with(['items.account'])
                ->where('id', $id)
                ->where('created_by', creatorId())
                ->firstOrFail();

            $groupedItems = $balanceSheet->items->groupBy(['section_type', 'sub_section']);

            return Inertia::render('DoubleEntry/BalanceSheets/Print', [
                'balanceSheet' => $balanceSheet,
                'groupedItems' => $groupedItems
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function excel($id, AccountingReportExcelExportService $exporter)
    {
        abort_unless(Auth::user()->can('print-balance-sheets'), 403);
        $balanceSheet = BalanceSheet::with(['items.account'])->where('created_by', creatorId())->findOrFail($id);
        $rows = $balanceSheet->items->map(fn ($item) => [$item->section_type, $item->sub_section,
            $item->account?->account_code, $item->account?->account_name ?? __($item->label), (float) $item->amount])->all();
        $rows[] = [__('Total Assets'), '', '', '', (float) $balanceSheet->total_assets];
        $rows[] = [__('Total Liabilities'), '', '', '', (float) $balanceSheet->total_liabilities];
        $rows[] = [__('Total Equity'), '', '', '', (float) $balanceSheet->total_equity];
        $period = $balanceSheet->period_start_date
            ? [__('From Date') => $balanceSheet->period_start_date->format('Y-m-d'), __('To Date') => $balanceSheet->balance_sheet_date->format('Y-m-d')]
            : [__('As of') => $balanceSheet->balance_sheet_date->format('Y-m-d')];
        $path = $exporter->create(__('Balance Sheet'), $period + [__('Financial Year') => $balanceSheet->financial_year],
            [__('Section'), __('Subsection'), __('Account Code'), __('Account Name'), __('Amount')], $rows, ['E']);
        return response()->download($path, 'BS-'.($balanceSheet->period_start_date ? $balanceSheet->period_start_date->format('Y-m-d').'-to-' : '').$balanceSheet->balance_sheet_date->format('Y-m-d').'.xlsx')->deleteFileAfterSend(true);
    }

    public function comparisonPrint(Request $request)
    {
        if(Auth::user()->can('print-balance-sheets')){
            $currentId = $request->get('current_id');
            $previousId = $request->get('previous_id');

            $currentPeriod = BalanceSheet::with(['items.account'])
                ->where('id', $currentId)
                ->where('created_by', creatorId())
                ->firstOrFail();

            $previousPeriod = BalanceSheet::with(['items.account'])
                ->where('id', $previousId)
                ->where('created_by', creatorId())
                ->firstOrFail();

            return Inertia::render('DoubleEntry/BalanceSheets/ComparisonPrint', [
                'comparison' => [
                    'currentPeriod' => $currentPeriod,
                    'previousPeriod' => $previousPeriod
                ]
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function comparisonExcel(Request $request, AccountingReportExcelExportService $exporter)
    {
        abort_unless(Auth::user()->can('print-balance-sheets'), 403);
        $ids = $request->validate(['current_id' => ['required', 'integer'], 'previous_id' => ['required', 'integer']]);
        $periods = BalanceSheet::with(['items.account'])->where('created_by', creatorId())->whereIn('id', array_values($ids))->get()->keyBy('id');
        abort_unless($periods->has($ids['current_id']) && $periods->has($ids['previous_id']), 404);
        $current = $periods[$ids['current_id']];
        $previous = $periods[$ids['previous_id']];
        $lineKey = fn ($item) => $item->account_id ?? 'label:'.$item->label;
        $previousAmounts = $previous->items->keyBy($lineKey);
        $rows = $current->items->map(function ($item) use ($previousAmounts, $lineKey) {
            $previous = (float) ($previousAmounts->get($lineKey($item))?->amount ?? 0);
            $current = (float) $item->amount;
            return [$item->section_type, $item->account?->account_code, $item->account?->account_name ?? __($item->label), $previous, $current, $current - $previous];
        })->all();
        $path = $exporter->create(__('Balance Sheet Comparison'), [__('Previous Period') => $previous->balance_sheet_date->format('Y-m-d'), __('Current Period') => $current->balance_sheet_date->format('Y-m-d')],
            [__('Section'), __('Account Code'), __('Account Name'), __('Previous'), __('Current'), __('Change')], $rows, ['D', 'E', 'F']);
        return response()->download($path, 'BSC-'.now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend(true);
    }
}
