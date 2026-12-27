<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Support\ProvisionalFeatures;
use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Workdo\DoubleEntry\Models\FinanceLoan;
use Workdo\DoubleEntry\Models\FinanceLoanPayment;
use Workdo\DoubleEntry\Services\FinanceLoans;
use Workdo\DoubleEntry\Services\FinanceLoanPosting;
use Workdo\Account\Exceptions\PeriodClosedException;

/**
 * Shakir Step 5 stage S9 (PROVISIONAL): loan register. D3b adds posting behind its own switch and permissions
 * (FinanceLoanPosting); once a loan has a posting its terms and linked repayments are frozen.
 */
class FinanceLoanController extends Controller
{
    public function __construct(private FinanceLoans $loans)
    {
    }

    public function index()
    {
        $this->authorizeManage();
        $company = creatorId();
        $today = now()->toDateString();

        return Inertia::render('DoubleEntry/Loans/Index', [
            'enabled' => FinanceLoans::enabled($company),
            'loans' => FinanceLoan::where('created_by', $company)->with('payments')->orderByDesc('id')->get()->map(function (FinanceLoan $loan) use ($today) {
                $d = $this->loans->detail($loan, $today);

                return ['id' => $loan->id, 'number' => $loan->number, 'lender' => $loan->lender, 'reference' => $loan->reference, 'principal' => (float) $loan->principal,
                    'annual_rate' => $loan->annual_rate === null ? null : (float) $loan->annual_rate, 'start_date' => $loan->start_date->toDateString(),
                    'instalments' => $loan->instalments, 'status' => $loan->status, 'balance' => $d['totals']['scheduled_balance'], 'paid' => $d['totals']['paid'],
                    'flags' => collect($d['flags'])->pluck(1)->values()];
            })->values(),
            'options' => $this->options($company),
        ]);
    }

    public function show(Request $request, FinanceLoan $loan)
    {
        $this->authorizeManage();
        $this->own($loan);
        $company = creatorId();
        $asOf = $request->date('as_of')?->toDateString() ?? now()->toDateString();

        return Inertia::render('DoubleEntry/Loans/Show', [
            'enabled' => FinanceLoans::enabled($company),
            'asOf' => $asOf,
            'loan' => $loan->toArray() + [
                'frequency_label' => __(FinanceLoan::FREQUENCIES[$loan->frequency] ?? $loan->frequency),
                'method_label' => __(FinanceLoan::METHODS[$loan->method] ?? $loan->method),
                'liability_account' => $this->loans->accountLabel($company, $loan->liability_account_id),
                'interest_account' => $this->loans->accountLabel($company, $loan->interest_account_id),
                'bank_account' => $this->loans->accountLabel($company, $loan->bank_account_id),
                'short_term_account' => $this->loans->accountLabel($company, $loan->short_term_account_id),
            ],
            'posting' => [
                'enabled' => ProvisionalFeatures::on(FinanceLoanPosting::ENABLED, $company),
                'can_post' => Auth::user()->can(FinanceLoanPosting::POST_PERMISSION),
                'can_cancel' => Auth::user()->can(FinanceLoanPosting::CANCEL_PERMISSION),
                'postings' => app(FinanceLoanPosting::class)->postings($loan),
            ],
            'detail' => $this->loans->detail($loan, $asOf),
            'options' => $this->options($company),
        ]);
    }

    public function toggle(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $old = FinanceLoans::enabled($company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(FinanceLoans::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Loan register', 'changed', [FinanceLoans::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('The loan register is switched on.') : __('The loan register is switched off.'));
    }

    public function store(Request $request)
    {
        $this->authorizeManage(true);
        $company = creatorId();
        $values = $this->checked($request->validate($this->rules()), $company);
        $loan = DB::transaction(function () use ($values, $company) {
            $year = substr($values['start_date'], 0, 4);
            $last = FinanceLoan::where('created_by', $company)->where('number', 'like', "LN-{$year}-%")->lockForUpdate()->pluck('number')
                ->map(fn ($n) => (int) substr($n, 8))->max() ?? 0;

            return app(AuditTrail::class)->created(fn () => FinanceLoan::create($values + [
                'number' => sprintf('LN-%s-%03d', $year, $last + 1), 'status' => 'active', 'creator_id' => Auth::id(), 'created_by' => $company,
            ]));
        });

        return redirect()->route('double-entry.loans.show', $loan->id)->with('success', __('Loan :number saved. Nothing is posted.', ['number' => $loan->number]));
    }

    public function update(Request $request, FinanceLoan $loan)
    {
        $this->authorizeManage(true);
        $this->own($loan);
        $this->active($loan);
        $this->notPosted($loan);
        $values = $this->checked($request->validate($this->rules()), (int) $loan->created_by);
        app(AuditTrail::class)->record($loan, 'changed', fn () => $loan->update($values));

        return back()->with('success', __('Loan saved. Nothing is posted.'));
    }

    public function cancel(Request $request, FinanceLoan $loan)
    {
        $this->authorizeManage(true);
        $this->own($loan);
        $this->active($loan);
        $this->notPosted($loan);
        $data = $request->validate(['reason' => 'required|string|max:500']);
        app(AuditTrail::class)->record($loan, 'cancelled', fn () => $loan->update(['status' => 'cancelled', 'cancel_reason' => $data['reason'], 'cancelled_at' => now()]));

        return back()->with('success', __('Loan cancelled. It stays in the list for the record.'));
    }

    public function storePayment(Request $request, FinanceLoan $loan)
    {
        $this->authorizeManage(true);
        $this->own($loan);
        $this->active($loan);
        $company = (int) $loan->created_by;
        $data = $request->validate([
            'payment_date' => 'required|date',
            'amount' => 'required|numeric|gt:0|max:9999999999999|decimal:0,2',
            'reference' => 'nullable|string|max:100',
            'journal_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
        ]);
        $journal = null;
        if (!empty($data['journal_number'])) {
            $journal = $this->loans->journal($company, null, $data['journal_number']);
            if (!$journal) {
                throw ValidationException::withMessages(['journal_number' => __('No journal :number was found in this company.', ['number' => $data['journal_number']])]);
            }
            if (FinanceLoanPayment::where('created_by', $company)->where('journal_id', $journal['id'])->exists()) {
                throw ValidationException::withMessages(['journal_number' => __('Journal :number is already linked to a repayment.', ['number' => $journal['number']])]);
            }
        }
        DB::transaction(fn () => app(AuditTrail::class)->created(fn () => FinanceLoanPayment::create([
            'loan_id' => $loan->id, 'payment_date' => $data['payment_date'], 'amount' => round((float) $data['amount'], 2), 'reference' => $data['reference'] ?? null,
            'journal_id' => $journal['id'] ?? null, 'notes' => $data['notes'] ?? null, 'creator_id' => Auth::id(), 'created_by' => $company,
        ])));

        return back()->with('success', __('Repayment recorded. Nothing is posted.'));
    }

    public function destroyPayment(FinanceLoanPayment $payment)
    {
        $this->authorizeManage(true);
        abort_unless((int) $payment->created_by === (int) creatorId(), 404);
        $this->active($payment->loan);
        if (FinanceLoanPosting::paymentPosted((int) $payment->id)) {
            throw ValidationException::withMessages(['payment' => __('This repayment is linked to a posted instalment. Cancel that posting first.')]);
        }
        app(AuditTrail::class)->record($payment, 'deleted', fn () => $payment->delete());

        return back()->with('success', __('Repayment removed.'));
    }

    private function rules(): array
    {
        return [
            'lender' => 'required|string|max:191',
            'reference' => 'nullable|string|max:100',
            'principal' => 'required|numeric|gt:0|max:9999999999999|decimal:0,2',
            'annual_rate' => 'nullable|numeric|min:0|max:100',
            'start_date' => 'required|date',
            'first_payment_date' => 'required|date|after:start_date',
            'instalments' => 'required|integer|min:1|max:600',
            'frequency' => ['required', Rule::in(array_keys(FinanceLoan::FREQUENCIES))],
            'method' => ['required', Rule::in(array_keys(FinanceLoan::METHODS))],
            'liability_account_id' => 'nullable|integer',
            'interest_account_id' => 'nullable|integer',
            'bank_account_id' => 'nullable|integer',
            'short_term_account_id' => 'nullable|integer',
            'drawdown_journal_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
        ];
    }

    /** Accounts may be left empty (the loan is flagged), but a chosen one must be the company's and of the right kind. */
    private function checked(array $data, int $company): array
    {
        $accounts = $this->loans->accounts($company);
        $errors = [];
        foreach (FinanceLoans::ACCOUNTS as $field => [$category]) {
            if (empty($data[$field])) {
                $data[$field] = null;
                continue;
            }
            $account = $accounts[(int) $data[$field]] ?? null;
            if (!$account || !$account['active']) {
                $errors[$field] = __('The selected account is not available.');
            } elseif ($account['category'] !== $category) {
                $errors[$field] = __('Choose an account of the kind :kind.', ['kind' => __(ucfirst($category))]);
            }
        }
        if (empty($data['short_term_account_id'])) {
            $data['short_term_account_id'] = null;
        } else {
            $account = $accounts[(int) $data['short_term_account_id']] ?? null;
            if (!$account || !$account['active']) {
                $errors['short_term_account_id'] = __('The selected account is not available.');
            } elseif ($account['category'] !== 'liabilities') {
                $errors['short_term_account_id'] = __('Choose an account of the kind :kind.', ['kind' => __('Liabilities')]);
            }
        }
        $journal = null;
        if (!empty($data['drawdown_journal_number'])) {
            $journal = $this->loans->journal($company, null, $data['drawdown_journal_number']);
            if (!$journal) {
                $errors['drawdown_journal_number'] = __('No journal :number was found in this company.', ['number' => $data['drawdown_journal_number']]);
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        unset($data['drawdown_journal_number']);
        $data['drawdown_journal_id'] = $journal['id'] ?? null;
        $data['principal'] = round((float) $data['principal'], 2);
        $data['annual_rate'] = ($data['annual_rate'] ?? '') === '' || $data['annual_rate'] === null ? null : round((float) $data['annual_rate'], 4);
        $data['reference'] = $data['reference'] ?? null;
        $data['notes'] = $data['notes'] ?? null;

        return $data;
    }

    private function options(int $company): array
    {
        return [
            'accounts' => array_values(array_filter($this->loans->accounts($company), fn ($a) => $a['active'])),
            'frequencies' => collect(FinanceLoan::FREQUENCIES)->map(fn ($label, $key) => ['value' => $key, 'label' => __($label)])->values(),
            'methods' => collect(FinanceLoan::METHODS)->map(fn ($label, $key) => ['value' => $key, 'label' => __($label)])->values(),
        ];
    }

    /** D3b: switch loan posting on or off. */
    public function postingSwitch(Request $request)
    {
        $this->authorizeManage(true);
        abort_unless(Auth::user()->can(FinanceLoanPosting::POST_PERMISSION), 403);
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $old = ProvisionalFeatures::on(FinanceLoanPosting::ENABLED, $company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(FinanceLoanPosting::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Loan posting', 'changed', [FinanceLoanPosting::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('Loan posting is switched on.') : __('Loan posting is switched off.'));
    }

    /** D3b: post the drawdown, an instalment or the month-end current portion. */
    public function post(Request $request, FinanceLoan $loan, FinanceLoanPosting $posting)
    {
        $this->authorizeManage();
        $this->own($loan);
        $data = $request->validate([
            'kind' => 'required|in:drawdown,instalment,reclass',
            'instalment_no' => 'required_if:kind,instalment|nullable|integer|min:1',
            'payment_id' => 'nullable|integer',
            'month_end' => 'required_if:kind,reclass|nullable|date',
        ]);
        try {
            $result = match ($data['kind']) {
                'drawdown' => $posting->postDrawdown($loan),
                'instalment' => $posting->postInstalment($loan, (int) $data['instalment_no'], isset($data['payment_id']) ? (int) $data['payment_id'] : null),
                'reclass' => $posting->postCurrentPortion($loan, $data['month_end']),
            };
        } catch (PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }
        app(AuditTrail::class)->summary('finance_loan', (int) $loan->created_by, (int) $loan->id, $loan->number, 'posted', ['kind' => $result->kind, 'date' => $result->posting_date, 'amount' => $result->amount, 'linked' => (bool) $result->linked]);

        return back()->with('success', $result->linked ? __('The repayment journal was checked and linked. No new journal was posted.') : __('Loan journal posted.'));
    }

    /** D3b: cancel a posting with a compensating journal on the same date(s). */
    public function cancelPosting(Request $request, FinanceLoan $loan, int $posting, FinanceLoanPosting $service)
    {
        $this->authorizeManage();
        $this->own($loan);
        $data = $request->validate(['cancel_reason' => 'required|string|max:500']);
        try {
            $result = $service->cancel($loan, $posting, $data['cancel_reason']);
        } catch (PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }
        app(AuditTrail::class)->summary('finance_loan', (int) $loan->created_by, (int) $loan->id, $loan->number, 'posting_cancelled', ['kind' => $result->kind, 'reason' => $result->cancel_reason]);

        return back()->with('success', __('Loan posting cancelled.'));
    }

    /** Terms are frozen once a journal is posted from the loan. */
    private function notPosted(FinanceLoan $loan): void
    {
        if (FinanceLoanPosting::hasPostings((int) $loan->id)) {
            throw ValidationException::withMessages(['loan' => __('This loan has posted journals: cancel them before changing or cancelling the loan.')]);
        }
    }

    private function own(FinanceLoan $loan): void
    {
        abort_unless((int) $loan->created_by === (int) creatorId(), 404);
    }

    private function active(FinanceLoan $loan): void
    {
        if ($loan->status !== 'active') {
            throw ValidationException::withMessages(['loan' => __('A cancelled loan cannot be changed.')]);
        }
    }

    /** Changes also need the switch on, so nothing is edited by accident while the feature is off. */
    private function authorizeManage(bool $change = false): void
    {
        abort_unless(Auth::user()->can('manage-loan-register'), 403);
        if ($change && !FinanceLoans::enabled()) {
            abort(403, __('The loan register is switched off for this company.'));
        }
    }
}
