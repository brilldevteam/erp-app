<?php

namespace Workdo\PettyCashManagement\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Workdo\PettyCashManagement\Events\CreatePettyCashExpense;
use Workdo\PettyCashManagement\Events\UpdateStatusPettyCashRequest;
use Workdo\PettyCashManagement\Http\Requests\SaveBulkPettyCashRequestRequest;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashAttachment;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use Workdo\PettyCashManagement\Models\PettyCashExpense;
use Workdo\PettyCashManagement\Models\PettyCashRequest;
use Workdo\PettyCashManagement\Models\PettyCashRequestLine;
use Workdo\PettyCashManagement\Services\PettyCashAttachmentService;
use Workdo\PettyCashManagement\Services\PettyCashLedger;

/**
 * Bulk petty cash requests (Sithari's review #5).
 *
 * Draft -> Submitted (pending) -> Approved / Rejected / Returned for amendment -> edited and submitted again.
 * The requester can only change a draft or a returned request. Accounts approve the whole request at once;
 * each line then posts its own journal (category expense account / petty cash) with its own transaction
 * number, through the same expense event the single requests use, exactly once per line.
 */
class BulkPettyCashRequestController extends Controller
{
    private const INDEX = 'petty-cash-management.petty-cash-requests.index';

    public function create()
    {
        if (!Auth::user()->can('create-petty-cash-requests')) {
            return redirect()->route(self::INDEX)->with('error', __('Permission denied'));
        }

        return Inertia::render('PettyCashManagement/PettyCashRequests/Bulk', $this->formData(null));
    }

    public function show(PettyCashRequest $pettycashrequest)
    {
        if (!Auth::user()->can('manage-petty-cash-requests') || !$pettycashrequest->is_bulk || !$pettycashrequest->isOpenTo(Auth::user())) {
            return redirect()->route(self::INDEX)->with('error', __('Permission denied'));
        }

        return Inertia::render('PettyCashManagement/PettyCashRequests/Bulk', $this->formData($pettycashrequest));
    }

    public function store(SaveBulkPettyCashRequestRequest $request)
    {
        if (!Auth::user()->can('create-petty-cash-requests')) {
            return redirect()->route(self::INDEX)->with('error', __('Permission denied'));
        }

        $pettycashrequest = new PettyCashRequest();
        $this->save($request, $pettycashrequest, true);

        return redirect()->route('petty-cash-management.petty-cash-requests.bulk.show', $pettycashrequest->id)
            ->with('success', $request->boolean('submit')
                ? __('The petty cash request has been sent to accounts for approval.')
                : __('The petty cash request has been saved as a draft.'));
    }

    public function update(SaveBulkPettyCashRequestRequest $request, PettyCashRequest $pettycashrequest)
    {
        if (!Auth::user()->can('edit-petty-cash-requests') || !$pettycashrequest->is_bulk || !$pettycashrequest->isOpenTo(Auth::user())) {
            return redirect()->route(self::INDEX)->with('error', __('Permission denied'));
        }
        if (!in_array((string) $pettycashrequest->status, [PettyCashRequest::DRAFT, PettyCashRequest::RETURNED], true)) {
            return back()->with('error', __('Only draft or returned petty cash requests can be changed.'));
        }

        $this->save($request, $pettycashrequest, false);

        return redirect()->route('petty-cash-management.petty-cash-requests.bulk.show', $pettycashrequest->id)
            ->with('success', $request->boolean('submit')
                ? __('The petty cash request has been sent to accounts for approval.')
                : __('The petty cash request has been saved.'));
    }

    /** Accounts decide on a submitted request: approve (posts every line), reject, or return it for changes. */
    public function decide(Request $request, PettyCashRequest $pettycashrequest)
    {
        if (!Auth::user()->can('approve-petty-cash-requests') || !$pettycashrequest->is_bulk || !$pettycashrequest->isOpenTo(Auth::user())) {
            return redirect()->route(self::INDEX)->with('error', __('Permission denied'));
        }

        $validated = $request->validate([
            'action' => 'required|in:approve,reject,return',
            'reason' => 'required_if:action,return|nullable|string|max:1000',
        ], [
            'reason.required_if' => __('Say what needs to be changed.'),
        ]);

        if ((string) $pettycashrequest->status !== PettyCashRequest::PENDING) {
            return back()->with('error', __('This petty cash request has already been decided.'));
        }

        try {
            $action = ['approve' => 'approved', 'reject' => 'rejected', 'return' => 'returned'][$validated['action']];
            app(AuditTrail::class)->record($pettycashrequest, $action, function () use ($validated, $pettycashrequest) {
                // Lock the request so a double click or retry cannot decide it twice.
                $locked = PettyCashRequest::whereKey($pettycashrequest->id)->lockForUpdate()->first();
                if (!$locked || (string) $locked->status !== PettyCashRequest::PENDING) {
                    throw new \RuntimeException(__('This petty cash request has already been decided.'));
                }

                if ($validated['action'] === 'return') {
                    $locked->status = PettyCashRequest::RETURNED;
                    $locked->return_reason = $validated['reason'];
                    $locked->save();

                    return;
                }

                if ($validated['action'] === 'reject') {
                    $locked->status = PettyCashRequest::REJECTED;
                    $locked->rejection_reason = $validated['reason'] ?? null;
                    $locked->approved_at = null;
                    $locked->approved_by = null;
                    $locked->approved_amount = null;
                    $locked->save();

                    return;
                }

                $this->approve($locked);
            });
        } catch (\Throwable $exception) {
            if ($exception instanceof ValidationException) {
                throw $exception;
            }
            report($exception);

            return back()->with('error', !$exception instanceof \Illuminate\Database\QueryException
                ? $exception->getMessage()
                : __('The petty cash request could not be approved. Please try again.'));
        }

        $pettycashrequest->refresh();
        if ($validated['action'] !== 'return') {
            UpdateStatusPettyCashRequest::dispatch($pettycashrequest);
        }

        return back()->with('success', match ($validated['action']) {
            'approve' => __('The petty cash request has been approved and posted.'),
            'reject'  => __('The petty cash request has been rejected.'),
            default   => __('The petty cash request has been returned for changes.'),
        });
    }

    /** Runs inside the decide() transaction with the request locked. */
    private function approve(PettyCashRequest $pettycashrequest): void
    {
        $lines = PettyCashRequestLine::with('category')
            ->where('request_id', $pettycashrequest->id)
            ->orderBy('line_no')
            ->lockForUpdate()
            ->get();
        if ($lines->isEmpty()) {
            throw new \RuntimeException(__('Add at least one spending line.'));
        }

        // Accounts approve the whole request; the amount is always the total of its lines.
        $total = round((float) $lines->sum('amount'), 2);
        if ($message = PettyCashLedger::approvalProblem($pettycashrequest->user_id, $total, $total)) {
            throw new \RuntimeException($message);
        }
        foreach ($lines as $line) {
            if ($message = PettyCashLedger::missingAccountMessage($line->category)) {
                throw new \RuntimeException($message);
            }
        }

        $current = PettyCashLedger::currentFund();
        $fund = $current ? PettyCash::whereKey($current->id)->lockForUpdate()->first() : null;
        if (!$fund) {
            throw new \RuntimeException(__('No petty cash record found!'));
        }
        if ((int) $fund->status !== 1) {
            throw new \RuntimeException(__('Please approve petty cash first before processing request.'));
        }
        if ($fund->closing_balance - $total < 0) {
            throw new \RuntimeException(__('Insufficient petty cash balance! Available balance: :balance, Requested amount: :amount', [
                'balance' => number_format($fund->closing_balance, 2),
                'amount'  => number_format($total, 2),
            ]));
        }

        $pettycashrequest->status = PettyCashRequest::APPROVED;
        $pettycashrequest->approved_at = now();
        $pettycashrequest->approved_by = Auth::id();
        $pettycashrequest->approved_amount = $total;
        $pettycashrequest->requested_amount = $total;
        $pettycashrequest->rejection_reason = null;
        $pettycashrequest->return_reason = null;
        $pettycashrequest->save();

        $fund->closing_balance = $fund->closing_balance - $total;
        $fund->total_expense += $total;
        app(AuditTrail::class)->record($fund, 'spending_added', fn () => $fund->save());

        foreach ($lines as $line) {
            $line->transaction_number = $pettycashrequest->request_number.'-'.str_pad((string) $line->line_no, 2, '0', STR_PAD_LEFT);
            $line->save();

            // request_line_id is unique, so a line can never be posted twice.
            $expense = new PettyCashExpense();
            $expense->request_id = $pettycashrequest->id;
            $expense->request_line_id = $line->id;
            $expense->pettycash_id = $fund->id;
            $expense->type = 'pettycash';
            $expense->amount = $line->amount;
            $expense->remarks = $line->description ?: $pettycashrequest->remarks;
            $expense->status = 1;
            $expense->approved_at = now();
            $expense->approved_by = Auth::id();
            $expense->creator_id = Auth::id();
            $expense->created_by = creatorId();
            app(AuditTrail::class)->created(fn () => tap($expense)->save());

            CreatePettyCashExpense::dispatch($expense);
        }
    }

    private function save(SaveBulkPettyCashRequestRequest $request, PettyCashRequest $pettycashrequest, bool $creating): void
    {
        $validated = $request->validated();
        $service = app(PettyCashAttachmentService::class);
        $paths = [];
        $removedPaths = [];

        try {
            $work = function () use ($validated, $request, $pettycashrequest, $creating, $service, &$paths, &$removedPaths) {
                if (!$creating) {
                    $locked = PettyCashRequest::whereKey($pettycashrequest->id)->lockForUpdate()->first();
                    if (!$locked || !in_array((string) $locked->status, [PettyCashRequest::DRAFT, PettyCashRequest::RETURNED], true)) {
                        throw ValidationException::withMessages(['lines' => __('Only draft or returned petty cash requests can be changed.')]);
                    }
                }

                // Keep the order the user sent: validated() can list lines without an id last.
                $lines = $validated['lines'];
                ksort($lines);
                $inputKeys = array_keys($lines);
                $lines = array_values($lines);
                $total = round(array_sum(array_map(fn ($line) => (float) $line['amount'], $lines)), 2);
                if ($total > 99999999.99) {
                    throw ValidationException::withMessages(['lines' => __('The total of the lines is too large.')]);
                }

                $pettycashrequest->is_bulk = true;
                $pettycashrequest->user_id = $validated['user_id'];
                $pettycashrequest->request_date = $validated['request_date'];
                $pettycashrequest->remarks = $validated['remarks'] ?? null;
                $pettycashrequest->categorie_id = $lines[0]['category_id'];
                $pettycashrequest->requested_amount = $total;
                $pettycashrequest->status = !empty($validated['submit']) ? PettyCashRequest::PENDING : ($creating ? PettyCashRequest::DRAFT : $pettycashrequest->status);
                if ($creating) {
                    $pettycashrequest->creator_id = Auth::id();
                    $pettycashrequest->created_by = creatorId();
                }
                $pettycashrequest->save();

                $existing = $creating ? collect() : PettyCashRequestLine::where('request_id', $pettycashrequest->id)->lockForUpdate()->get()->keyBy('id');
                $keep = [];
                foreach ($lines as $index => $data) {
                    if (!empty($data['id'])) {
                        if (!$existing->has((int) $data['id'])) {
                            throw ValidationException::withMessages(["lines.{$inputKeys[$index]}.id" => __('This line does not belong to the request.')]);
                        }
                        $keep[] = (int) $data['id'];
                    }
                }

                // Remove dropped lines first, then park the kept line numbers, so renumbering never hits the unique (request_id, line_no) index.
                foreach ($existing->except($keep) as $removed) {
                    $attachments = PettyCashAttachment::where('attachable_type', PettyCashAttachment::LINE)->where('attachable_id', $removed->id)->get();
                    foreach ($attachments as $attachment) {
                        $attachment->update(['removed_by' => Auth::id()]);
                        $attachment->delete();
                        $removedPaths[] = $attachment->file_path;
                    }
                    $removed->delete();
                }
                if ($keep) {
                    PettyCashRequestLine::whereIn('id', $keep)->update(['line_no' => DB::raw('100000 + id')]);
                    $existing->only($keep)->each(fn ($line) => $line->forceFill(['line_no' => 100000 + $line->id])->syncOriginal());
                }

                foreach ($lines as $index => $data) {
                    $line = !empty($data['id']) ? $existing->get((int) $data['id']) : null;
                    $line ??= new PettyCashRequestLine(['request_id' => $pettycashrequest->id, 'creator_id' => Auth::id(), 'created_by' => creatorId()]);
                    $line->line_no = $index + 1;
                    $line->date = $data['date'];
                    $line->category_id = $data['category_id'];
                    $line->amount = round((float) $data['amount'], 2);
                    $line->description = $data['description'] ?? null;
                    $line->save();

                    $files = $request->file("lines.{$inputKeys[$index]}.attachments", []);
                    if ($files) {
                        $service->store(PettyCashAttachment::LINE, $line, $files, $paths);
                    }
                }

                return $pettycashrequest;
            };
            $creating
                ? app(AuditTrail::class)->created($work)
                : app(AuditTrail::class)->record($pettycashrequest, !empty($validated['submit']) ? 'submitted' : 'changed', $work);
        } catch (\Throwable $e) {
            $service->cleanup($paths);
            throw $e;
        }

        $service->cleanup($removedPaths);
    }

    private function formData(?PettyCashRequest $pettycashrequest): array
    {
        if (Auth::user()->can('manage-any-petty-cash-requests')) {
            $users = User::where('created_by', creatorId())->emp()->select('id', 'name')->get();
        } else {
            $users = User::where('id', Auth::id())->select('id', 'name')->get();
        }
        // Keep the current requester in the list even if they are no longer an employee.
        if ($pettycashrequest?->user_id && !$users->contains('id', $pettycashrequest->user_id)) {
            $users->push(User::select('id', 'name')->find($pettycashrequest->user_id));
        }

        $request = null;
        if ($pettycashrequest) {
            $pettycashrequest->load(['user:id,name', 'approver:id,name', 'lines.category:id,name', 'lines.attachments.uploader:id,name']);
            $request = $pettycashrequest->only(['id', 'request_number', 'user_id', 'request_date', 'status', 'remarks', 'requested_amount',
                'approved_amount', 'approved_at', 'rejection_reason', 'return_reason', 'creator_id']);
            $request['request_date'] = $pettycashrequest->request_date?->format('Y-m-d');
            $request['user'] = $pettycashrequest->user;
            $request['approver'] = $pettycashrequest->approver;
            $request['lines'] = $pettycashrequest->lines->map(fn (PettyCashRequestLine $line) => [
                'id' => $line->id,
                'line_no' => $line->line_no,
                'date' => $line->date?->format('Y-m-d'),
                'category_id' => $line->category_id,
                'category' => $line->category?->name,
                'amount' => $line->amount,
                'description' => $line->description,
                'transaction_number' => $line->transaction_number,
                'attachments' => $line->attachments->map(fn ($a) => [
                    'id' => $a->id, 'file_name' => $a->file_name, 'file_size' => $a->file_size, 'uploader' => $a->uploader?->name,
                ])->values(),
            ])->values();
        }

        return [
            'pettycashrequest' => $request,
            'users' => $users->filter()->values(),
            'pettycashcategories' => PettyCashCategory::where('created_by', creatorId())->select('id', 'name')->orderBy('name')->get(),
        ];
    }
}
