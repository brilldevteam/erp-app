<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Support\ProvisionalFeatures;
use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\DoubleEntry\Services\ExpectedCreditLoss;

/**
 * Shakir Step 5 stage S4 (PROVISIONAL): the switch and loss rates of the expected credit loss preview.
 * There is no action that posts a journal.
 */
class ExpectedCreditLossController extends Controller
{
    public function index()
    {
        $this->authorizeManage();
        $company = creatorId();

        return Inertia::render('DoubleEntry/ExpectedCreditLoss/Index', [
            'enabled' => ExpectedCreditLoss::enabled($company),
            'buckets' => collect(ExpectedCreditLoss::bucketLabels())->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'rates' => ExpectedCreditLoss::rates($company),
            // Finance phase 2 D2b (provisional): provision drafts.
            'draft' => $this->draftInfo($company, request('draft_date') ?: now()->toDateString()),
            // Finance phase 2 D2b (provisional): bad-debt write-off settings.
            'writeOff' => [
                'enabled' => \Workdo\DoubleEntry\Services\InvoiceWriteOffs::enabled($company),
                'account_id' => \Workdo\DoubleEntry\Services\InvoiceWriteOffs::account($company)?->id,
                'accounts' => \Workdo\Account\Models\ChartOfAccount::where('chart_of_accounts.created_by', $company)
                    ->join('account_types', 'account_types.id', '=', 'chart_of_accounts.account_type_id')
                    ->join('account_categories', 'account_categories.id', '=', 'account_types.category_id')
                    ->where('account_categories.type', 'expenses')->orderBy('chart_of_accounts.account_code')
                    ->get(['chart_of_accounts.id', 'chart_of_accounts.account_code', 'chart_of_accounts.account_name'])
                    ->map(fn ($a) => ['id' => $a->id, 'label' => $a->account_code.' '.$a->account_name])->values(),
            ],
        ]);
    }

    public function toggle(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $old = ExpectedCreditLoss::enabled($company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(ExpectedCreditLoss::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Expected credit loss preview', 'changed', [ExpectedCreditLoss::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('The expected credit loss preview is switched on.') : __('The expected credit loss preview is switched off.'));
    }

    /** Loss rates in percent, 0 to 100; an empty value means "not set" (Unknown in the preview), never 0. */
    public function saveRates(Request $request)
    {
        $this->authorizeManage(true);
        $company = creatorId();
        $rules = [];
        foreach (ExpectedCreditLoss::BUCKETS as $bucket) {
            $rules["rates.{$bucket}"] = 'nullable|numeric|min:0|max:100|decimal:0,4';
        }
        $data = $request->validate($rules, [], collect(ExpectedCreditLoss::bucketLabels())->mapWithKeys(fn ($label, $key) => ["rates.{$key}" => $label])->all());
        $old = ExpectedCreditLoss::rates($company);
        $values = [];
        foreach (ExpectedCreditLoss::BUCKETS as $bucket) {
            $value = $data['rates'][$bucket] ?? null;
            $values[ExpectedCreditLoss::RATE_PREFIX.$bucket] = $value === null || $value === '' ? '' : rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.');
        }
        DB::transaction(function () use ($values, $company, $old) {
            foreach ($values as $key => $value) {
                setSetting($key, $value, $company);
            }
            $before = collect($old)->mapWithKeys(fn ($v, $b) => [ExpectedCreditLoss::RATE_PREFIX.$b => $v === null ? '' : rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.')])->all();
            if ($before !== $values) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Expected credit loss rates', 'changed', $values);
            }
        });

        return back()->with('success', __('Loss rates saved. Nothing is posted.'));
    }

    /** Changes also need the switch on, so nothing is edited by accident while the feature is off. */
    public function draftSettings(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate(['enabled' => 'required|boolean', 'expense_account_id' => 'nullable|integer', 'allowance_account_id' => 'nullable|integer']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $values = [\Workdo\DoubleEntry\Services\EclProvisionDrafts::ENABLED => $data['enabled'] ? 'on' : 'off'];
        foreach (['expense_account_id' => [\Workdo\DoubleEntry\Services\EclProvisionDrafts::EXPENSE, 'expenses'], 'allowance_account_id' => [\Workdo\DoubleEntry\Services\EclProvisionDrafts::ALLOWANCE, 'assets']] as $field => [$key, $category]) {
            $id = $data[$field] ?? null;
            if ($id) {
                $account = \Workdo\Account\Models\ChartOfAccount::where('created_by', $company)->find($id);
                if (!$account || \Workdo\DoubleEntry\Services\EclProvisionDrafts::category($account) !== $category) {
                    return back()->withErrors([$field => $category === 'assets'
                        ? __('The allowance account must be an asset account of this company.') : __('The expense account must be an expense account of this company.')]);
                }
            }
            $values[$key] = (string) ($id ?: '');
        }
        DB::transaction(function () use ($values, $company) {
            foreach ($values as $key => $value) {
                setSetting($key, $value, $company);
            }
            app(AuditTrail::class)->summary('setting', $company, 0, 'Expected credit loss provision drafts', 'changed', $values);
        });

        return back()->with('success', __('Provision draft settings saved.'));
    }

    public function createDraft(Request $request, \Workdo\DoubleEntry\Services\EclProvisionDrafts $drafts)
    {
        $data = $request->validate(['draft_date' => 'required|date']);
        try {
            $entry = $drafts->create($data['draft_date']);
        } catch (\Workdo\Account\Exceptions\PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Provision draft :number created. Post it from Journal Entries.', ['number' => $entry->journal_number]));
    }

    private function draftInfo(int $company, string $date): array
    {
        $drafts = \Workdo\DoubleEntry\Services\EclProvisionDrafts::class;
        $list = fn (string $category) => \Workdo\Account\Models\ChartOfAccount::where('chart_of_accounts.created_by', $company)
            ->join('account_types', 'account_types.id', '=', 'chart_of_accounts.account_type_id')
            ->join('account_categories', 'account_categories.id', '=', 'account_types.category_id')
            ->where('account_categories.type', $category)->orderBy('chart_of_accounts.account_code')
            ->get(['chart_of_accounts.id', 'chart_of_accounts.account_code', 'chart_of_accounts.account_name'])
            ->map(fn ($a) => ['id' => $a->id, 'label' => $a->account_code.' '.$a->account_name])->values();
        $enabled = $drafts::enabled($company);

        return [
            'enabled' => $enabled,
            'can_create' => Auth::user()->can($drafts::PERMISSION),
            'expense_account_id' => $drafts::account($company, $drafts::EXPENSE, 'expenses')?->id,
            'allowance_account_id' => $drafts::account($company, $drafts::ALLOWANCE, 'assets')?->id,
            'expense_accounts' => $list('expenses'),
            'asset_accounts' => $list('assets'),
            'date' => $date,
            'figures' => $enabled ? app($drafts)->figures($company, $date) : null,
        ];
    }

    private function authorizeManage(bool $change = false): void
    {
        abort_unless(Auth::user()->can('manage-ecl-preview'), 403);
        if ($change && !ExpectedCreditLoss::enabled()) {
            abort(403, __('The expected credit loss preview is switched off for this company.'));
        }
    }
}
