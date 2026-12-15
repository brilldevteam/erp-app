<?php

namespace Workdo\Account\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Account\Models\BankReconciliation;
use Workdo\Account\Services\BankReconciliationService;

/** Reconcile a bank statement with the books, look at completed ones, and undo the newest. */
class BankReconciliationController extends Controller
{
    public function __construct(private readonly BankReconciliationService $service)
    {
    }

    public function index(Request $request)
    {
        if (!Auth::user()->can('manage-bank-transactions')) {
            return back()->with('error', __('Permission denied'));
        }

        $today = now()->toDateString();
        $latestIds = [];
        $accounts = [];
        foreach ($this->service->accounts() as $account) {
            $latest = $this->service->latest($account['id']);
            $latestIds[] = $latest?->id;
            $accounts[] = $account + [
                'book_balance' => $this->service->bookBalance($account['id'], $today),
                'last_statement_date' => $latest?->statement_date->toDateString(),
                'last_difference' => $latest ? (float) $latest->difference : null,
            ];
        }

        $history = BankReconciliation::where('created_by', creatorId())
            ->with(['glAccount:id,account_code,account_name', 'completedBy:id,name', 'undoneBy:id,name'])
            ->orderByDesc('statement_date')->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 10), 1), 100))
            ->withQueryString()
            ->through(fn (BankReconciliation $item) => $this->present($item) + ['can_undo' => in_array($item->id, $latestIds, true)]);

        return Inertia::render('Account/BankReconciliations/Index', [
            'accounts' => $accounts,
            'history' => $history,
        ]);
    }

    public function create(Request $request)
    {
        if (!$this->canReconcile()) {
            return redirect()->route('account.bank-reconciliations.index')->with('error', __('Permission denied'));
        }
        $account = $this->service->accounts()[$request->integer('account')] ?? null;
        if (!$account) {
            return redirect()->route('account.bank-reconciliations.index')->with('error', __('Choose a bank account that is linked to a cash account in the books.'));
        }
        $latest = $this->service->latest($account['id']);

        return Inertia::render('Account/BankReconciliations/Create', [
            'account' => $account,
            'last' => $latest ? $this->present($latest) : null,
        ]);
    }

    /** Lines to tick for a statement date (JSON). */
    public function items(Request $request)
    {
        abort_unless($this->canReconcile(), 403);
        $data = $request->validate([
            'gl_account_id' => ['required', 'integer'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'statement_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        return response()->json($this->service->prepare((int) $data['gl_account_id'], $data['start_date'] ?? null, $data['statement_date']));
    }

    public function store(Request $request)
    {
        abort_unless($this->canReconcile(), 403);
        $data = $request->validate([
            'gl_account_id' => ['required', 'integer'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'statement_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'statement_balance' => ['required', 'numeric', 'between:-9999999999999,9999999999999'],
            'item_ids' => ['present', 'array'],
            'item_ids.*' => ['integer'],
            'difference_reason' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $reconciliation = $this->service->complete($data);

        return redirect()->route('account.bank-reconciliations.show', $reconciliation->id)->with('success', __('The bank reconciliation is completed.'));
    }

    public function show(int $id)
    {
        if (!Auth::user()->can('manage-bank-transactions')) {
            return back()->with('error', __('Permission denied'));
        }
        $reconciliation = $this->find($id)->load(['lines' => fn ($q) => $q->orderBy('journal_date')->orderBy('id')]);
        $completed = $reconciliation->status === 'completed';
        $statementDate = $reconciliation->statement_date->toDateString();

        return Inertia::render('Account/BankReconciliations/Show', [
            'reconciliation' => $this->present($reconciliation) + [
                'can_undo' => $completed && $this->service->latest($reconciliation->gl_account_id)?->id === $reconciliation->id,
            ],
            'lines' => $reconciliation->lines->map(fn ($line) => [
                'id' => $line->id,
                'date' => $line->journal_date?->toDateString(),
                'number' => $line->journal_number,
                'amount' => (float) $line->amount,
            ]),
            'outstanding' => $completed
                ? $this->service->openItems($reconciliation->gl_account_id, $reconciliation->start_date->toDateString(), $statementDate, $statementDate)
                    ->map(fn ($item) => ['id' => $item->id, 'date' => $item->journal_date, 'number' => $item->journal_number, 'description' => $item->description, 'amount' => $item->amount])
                : [],
            // A journal dated in the period but posted, changed or reversed afterwards moves the book balance.
            'book_balance_now' => $completed ? $this->service->bookBalance($reconciliation->gl_account_id, $statementDate) : null,
        ]);
    }

    public function undo(int $id)
    {
        abort_unless(Auth::user()->can('manage-bank-transactions') && Auth::user()->can('undo-bank-reconciliation'), 403);
        $this->service->undo($this->find($id));

        return back()->with('success', __('The bank reconciliation is undone. Its lines can be reconciled again.'));
    }

    private function canReconcile(): bool
    {
        return Auth::user()->can('manage-bank-transactions') && Auth::user()->can('reconcile-bank-transactions');
    }

    private function find(int $id): BankReconciliation
    {
        return BankReconciliation::where('created_by', creatorId())
            ->with(['glAccount:id,account_code,account_name', 'completedBy:id,name', 'undoneBy:id,name'])
            ->findOrFail($id);
    }

    private function present(BankReconciliation $item): array
    {
        return [
            'id' => $item->id,
            'account' => trim($item->glAccount?->account_code.' - '.$item->glAccount?->account_name, ' -'),
            'start_date' => $item->start_date->toDateString(),
            'statement_date' => $item->statement_date->toDateString(),
            'statement_balance' => (float) $item->statement_balance,
            'book_balance' => (float) $item->book_balance,
            'outstanding_deposits' => (float) $item->outstanding_deposits,
            'outstanding_withdrawals' => (float) $item->outstanding_withdrawals,
            'difference' => (float) $item->difference,
            'difference_reason' => $item->difference_reason,
            'notes' => $item->notes,
            'status' => $item->status,
            'completed_by' => $item->completedBy?->name,
            'completed_at' => $item->created_at?->toDateTimeString(),
            'undone_by' => $item->undoneBy?->name,
            'undone_at' => $item->undone_at?->toDateTimeString(),
        ];
    }
}
