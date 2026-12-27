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
use Workdo\DoubleEntry\Models\FxRevaluationRate;
use Workdo\DoubleEntry\Models\FxRevaluationReview;
use Workdo\DoubleEntry\Services\FxRevaluation;
use Workdo\DoubleEntry\Services\FxRevaluationPosting;
use Workdo\Account\Exceptions\PeriodClosedException;

/**
 * Shakir Step 5 stage S3 (PROVISIONAL): closing rates and the unrealised gain/loss accounts for the FX
 * revaluation preview. Posting (D3a) is a separate switch and permission: see FxRevaluationPosting.
 */
class FxRevaluationController extends Controller
{
    public function index(FxRevaluation $revaluation, FxRevaluationPosting $posting)
    {
        $this->authorizeManage();
        $company = creatorId();
        $default = (string) (company_setting('defaultCurrency', $company) ?: 'QAR');
        $accounts = $revaluation->accounts($company);

        return Inertia::render('DoubleEntry/FxRevaluation/Index', [
            'enabled' => FxRevaluation::enabled($company),
            'baseCurrency' => $default,
            'rates' => FxRevaluationRate::where('created_by', $company)->orderByDesc('rate_date')->orderBy('currency_code')->get(),
            'currencies' => collect($revaluation->openDocuments($company, now()->toDateString()))->pluck('currency')->unique()->values(),
            'gainAccountId' => $accounts['gain'],
            'lossAccountId' => $accounts['loss'],
            'flagged' => $revaluation->flaggedDocuments($company),
            'posting' => [
                'enabled' => ProvisionalFeatures::on(FxRevaluationPosting::ENABLED, $company),
                'can_post' => Auth::user()->can(FxRevaluationPosting::POST_PERMISSION),
                'can_cancel' => Auth::user()->can(FxRevaluationPosting::CANCEL_PERMISSION),
                'runs' => $posting->runs($company),
            ],
            'accounts' => DB::table('chart_of_accounts as coa')
                ->leftJoin('account_types as t', 't.id', '=', 'coa.account_type_id')
                ->leftJoin('account_categories as c', 'c.id', '=', 't.category_id')
                ->where('coa.created_by', $company)->where('coa.is_active', 1)
                ->whereIn('c.type', ['revenue', 'expenses'])
                ->orderBy('coa.account_code')->get(['coa.id', 'coa.account_code as code', 'coa.account_name as name', 'c.type as category']),
        ]);
    }

    public function toggle(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $old = FxRevaluation::enabled($company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(FxRevaluation::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'FX revaluation', 'changed', [FxRevaluation::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('FX revaluation is switched on.') : __('FX revaluation is switched off.'));
    }

    public function saveAccounts(Request $request)
    {
        $this->authorizeManage(true);
        $company = creatorId();
        $data = $request->validate(['gain_account_id' => 'nullable|integer', 'loss_account_id' => 'nullable|integer']);
        $errors = [];
        foreach (['gain_account_id' => 'revenue', 'loss_account_id' => 'expenses'] as $field => $category) {
            if (empty($data[$field])) {
                continue;
            }
            $ok = DB::table('chart_of_accounts as coa')->leftJoin('account_types as t', 't.id', '=', 'coa.account_type_id')
                ->leftJoin('account_categories as c', 'c.id', '=', 't.category_id')
                ->where('coa.id', $data[$field])->where('coa.created_by', $company)->where('coa.is_active', 1)->where('c.type', $category)->exists();
            if (!$ok) {
                $errors[$field] = $category === 'revenue' ? __('Choose an active income account of this company.') : __('Choose an active expense account of this company.');
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $values = [FxRevaluation::GAIN_ACCOUNT => (string) ($data['gain_account_id'] ?? ''), FxRevaluation::LOSS_ACCOUNT => (string) ($data['loss_account_id'] ?? '')];
        DB::transaction(function () use ($values, $company) {
            foreach ($values as $key => $value) {
                setSetting($key, $value, $company);
            }
            app(AuditTrail::class)->summary('setting', $company, 0, 'FX revaluation accounts', 'changed', $values);
        });

        return back()->with('success', __('Accounts saved.'));
    }

    public function storeRate(Request $request)
    {
        $this->authorizeManage(true);
        $company = creatorId();
        $default = (string) (company_setting('defaultCurrency', $company) ?: 'QAR');
        $data = $request->validate([
            'rate_date' => 'required|date',
            'currency_code' => ['required', 'string', 'size:3', 'alpha', Rule::notIn([$default, strtolower($default)])],
            'rate' => 'required|numeric|gt:0|max:99999999',
            'notes' => 'nullable|string|max:500',
        ], ['currency_code.not_in' => __('Enter a foreign currency: :base is the base currency.', ['base' => $default])]);
        $data['currency_code'] = strtoupper($data['currency_code']);
        if (FxRevaluationRate::where('created_by', $company)->whereDate('rate_date', $data['rate_date'])->where('currency_code', $data['currency_code'])->exists()) {
            throw ValidationException::withMessages(['currency_code' => __('A rate for this currency and date is already saved. Delete it first to change it.')]);
        }
        app(AuditTrail::class)->created(fn () => FxRevaluationRate::create($data + ['creator_id' => Auth::id(), 'created_by' => $company]));

        return back()->with('success', __('Closing rate saved. Nothing is posted.'));
    }

    public function destroyRate(FxRevaluationRate $rate)
    {
        $this->authorizeManage(true);
        abort_unless((int) $rate->created_by === (int) creatorId(), 404);
        app(AuditTrail::class)->affecting([$rate], fn () => $rate->delete());

        return back()->with('success', __('Closing rate deleted.'));
    }

    /**
     * Record an accountant's review of a flagged document so it can go into the proposed journal. The
     * document, its payments and its rate are not changed; the review stops applying if any reviewed value
     * changes.
     */
    public function storeReview(Request $request, FxRevaluation $revaluation)
    {
        $this->authorizeManage(true);
        $company = creatorId();
        $data = $request->validate([
            'document_type' => 'required|in:sales_invoice,purchase_invoice',
            'document_id' => 'required|integer',
            'reason' => 'required|string|min:5|max:1000',
        ]);
        // Any open document, whatever its date: the review covers the document, not one revaluation date.
        $document = collect($revaluation->openDocuments($company, '9999-12-31'))
            ->first(fn ($d) => $d['type'] === $data['document_type'] && $d['id'] === (int) $data['document_id']);
        if (!$document) {
            throw ValidationException::withMessages(['document_id' => __('This is not an open foreign-currency document of this company.')]);
        }
        if (!$revaluation->flags($document)) {
            throw ValidationException::withMessages(['document_id' => __('This document is not flagged: it is already in the proposed journal.')]);
        }
        if (FxRevaluationReview::where('created_by', $company)->where('document_type', $document['type'])->where('document_id', $document['id'])->exists()) {
            throw ValidationException::withMessages(['document_id' => __('This document already has a review. Remove it first to record a new one.')]);
        }
        app(AuditTrail::class)->created(fn () => FxRevaluationReview::create([
            'document_type' => $document['type'],
            'document_id' => $document['id'],
            'document_number' => $document['number'],
            'fingerprint' => FxRevaluation::fingerprint($document['snapshot']),
            'snapshot' => $document['snapshot'],
            'reason' => $data['reason'],
            'creator_id' => Auth::id(),
            'created_by' => $company,
        ]));

        return back()->with('success', __('Review saved. The document is unchanged.'));
    }

    public function destroyReview(FxRevaluationReview $review)
    {
        $this->authorizeManage(true);
        abort_unless((int) $review->created_by === (int) creatorId(), 404);
        app(AuditTrail::class)->affecting([$review], fn () => $review->delete());

        return back()->with('success', __('Review removed.'));
    }

    /** D3a: switch FX revaluation posting on or off. Needs the S3 manage right and the post right. */
    public function postingSwitch(Request $request)
    {
        $this->authorizeManage(true);
        abort_unless(Auth::user()->can(FxRevaluationPosting::POST_PERMISSION), 403);
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $old = ProvisionalFeatures::on(FxRevaluationPosting::ENABLED, $company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(FxRevaluationPosting::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'FX revaluation posting', 'changed', [FxRevaluationPosting::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('FX revaluation posting is switched on.') : __('FX revaluation posting is switched off.'));
    }

    /** D3a: post the month-end revaluation and its reversal on day 1 of the next month. */
    public function post(Request $request, FxRevaluationPosting $posting)
    {
        $data = $request->validate(['revaluation_date' => 'required|date']);
        try {
            $run = $posting->post(creatorId(), $data['revaluation_date']);
        } catch (PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }
        app(AuditTrail::class)->summary('fx_revaluation', creatorId(), (int) $run->id, $run->revaluation_date, 'posted', ['gain' => $run->gain, 'loss' => $run->loss]);

        return back()->with('success', __('FX revaluation for :date posted, with its reversal on :reversal.', ['date' => $run->revaluation_date, 'reversal' => $run->reversal_date]));
    }

    /** D3a: cancel a posted run with a compensating pair on the same two dates. */
    public function cancelRun(Request $request, int $run, FxRevaluationPosting $posting)
    {
        $data = $request->validate(['cancel_reason' => 'required|string|max:500']);
        try {
            $result = $posting->cancel(creatorId(), $run, $data['cancel_reason']);
        } catch (PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }
        app(AuditTrail::class)->summary('fx_revaluation', creatorId(), (int) $result->id, $result->revaluation_date, 'cancelled', ['reason' => $result->cancel_reason]);

        return back()->with('success', __('FX revaluation cancelled.'));
    }

    /** Changes also need the switch on, so nothing is edited by accident while the feature is off. */
    private function authorizeManage(bool $change = false): void
    {
        abort_unless(Auth::user()->can('manage-fx-revaluation'), 403);
        if ($change && !FxRevaluation::enabled()) {
            abort(403, __('FX revaluation is switched off for this company.'));
        }
    }
}
