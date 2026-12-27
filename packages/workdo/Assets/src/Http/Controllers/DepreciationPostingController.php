<?php

namespace Workdo\Assets\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Support\ProvisionalFeatures;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Assets\Models\AssetsCategory;
use Workdo\Account\Exceptions\PeriodClosedException;
use Workdo\Assets\Services\DepreciationPosting;

/**
 * Finance phase 2, stage C5 (Shakir #38): monthly depreciation journals, PROVISIONAL and off by default.
 * G2: the switch can be unlocked on its own by the server allow-list; switching on and posting need the activation
 * checks to pass; a posted month can be reversed (reverse-asset-depreciation).
 */
class DepreciationPostingController extends Controller
{
    public function __construct(private DepreciationPosting $posting) {}

    public function index(Request $request)
    {
        abort_unless(Auth::user()->can('post-asset-depreciation'), 403);
        $company = (int) creatorId();
        $month = (string) $request->query('month', now()->subMonthNoOverflow()->format('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = now()->subMonthNoOverflow()->format('Y-m');
        }
        $rows = $this->posting->preview($month);

        return Inertia::render('Assets/DepreciationPosting/Index', [
            'month' => $month,
            'rows' => $rows,
            'total' => round(array_sum(array_column(array_filter($rows, fn ($r) => $r['status'] === 'ready'), 'amount')), 2),
            'enabled' => DepreciationPosting::enabled($company),
            'locked' => !DepreciationPosting::serverAllowed(),
            'canReverse' => Auth::user()->can('reverse-asset-depreciation'),
            'checks' => $this->posting->checks(),
            'startMonth' => DepreciationPosting::startMonth($company),
            'categories' => AssetsCategory::where('created_by', $company)->orderBy('name')->get(['id', 'name', 'expense_account_id', 'accumulated_account_id']),
            // Cash and bank accounts are left out: depreciation never posts to them, and their names can hold bank numbers.
            'accounts' => ChartOfAccount::where('created_by', $company)->where('is_active', 1)->whereNotIn('id', $this->cashAccountIds())->orderBy('account_code')
                ->get(['id', 'account_code', 'account_name'])->map(fn ($a) => ['id' => $a->id, 'label' => $a->account_code.' - '.$a->account_name]),
            'baseCurrency' => strtoupper((string) (company_setting('defaultCurrency', $company) ?: 'QAR')),
        ]);
    }

    public function toggle(Request $request)
    {
        abort_unless(Auth::user()->can('post-asset-depreciation'), 403);
        $on = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        ProvisionalFeatures::refuseKeySwitchOn(DepreciationPosting::SWITCH, $on);
        $company = (int) creatorId();
        $old = DepreciationPosting::enabled($company);
        $checks = $on ? $this->posting->checks() : null;
        if ($on && $checks['blockers']) {
            return back()->with('error', $checks['blockers'][0]);
        }
        DB::transaction(function () use ($on, $old, $company, $checks) {
            setSetting(DepreciationPosting::SWITCH, $on ? 'on' : 'off', $company);
            if ($old !== $on) {
                // Switching on keeps a snapshot of the approved start month and the tie-out it was approved on.
                $details = [DepreciationPosting::SWITCH => $on ? 'on' : 'off'];
                if ($on) {
                    $details['start_month'] = $checks['start'];
                    $details['tie_out'] = collect($checks['accounts'])->map(fn ($a) => $a['account'].': '.number_format((float) $a['register'], 2).' / '.number_format((float) $a['ledger'], 2))->implode('; ');
                }
                app(AuditTrail::class)->summary('setting', $company, 0, 'Depreciation posting', 'changed', $details);
            }
        });

        return back()->with('success', $on ? __('Depreciation posting is switched on.') : __('Depreciation posting is switched off.'));
    }

    /** The first month to post. Earlier months are never posted: their depreciation is already in the books. */
    public function start(Request $request)
    {
        abort_unless(Auth::user()->can('post-asset-depreciation'), 403);
        $company = (int) creatorId();
        $data = $request->validate(['start_month' => ['required', 'date_format:Y-m']], [], ['start_month' => __('First month to post')]);
        // Frozen once anything is posted (and not reversed): moving it could post a month twice or leave a gap.
        $posted = DB::table('asset_depreciation_postings')->where('created_by', $company)->whereNull('reversed_at')->min('month');
        if ($posted !== null && $data['start_month'] !== DepreciationPosting::startMonth($company)) {
            return back()->withErrors(['start_month' => __('Depreciation is already posted from :month. Reverse the posted months before changing the first month.', ['month' => $posted])]);
        }
        $old = DepreciationPosting::startMonth($company);
        if ($old !== $data['start_month']) {
            setSetting(DepreciationPosting::START, $data['start_month'], $company);
            app(AuditTrail::class)->summary('setting', $company, 0, 'Depreciation posting', 'changed', [DepreciationPosting::START => $data['start_month']]);
        }

        return back()->with('success', __('First month to post saved.'));
    }

    public function accounts(Request $request, AssetsCategory $category)
    {
        abort_unless(Auth::user()->can('post-asset-depreciation'), 403);
        $company = (int) creatorId();
        abort_unless((int) $category->created_by === $company, 404);
        $account = Rule::exists('chart_of_accounts', 'id')->where('created_by', $company)->where('is_active', 1)->whereNotIn('id', $this->cashAccountIds());
        $data = $request->validate([
            'expense_account_id' => ['nullable', 'integer', $account],
            'accumulated_account_id' => ['nullable', 'integer', $account, 'different:expense_account_id'],
        ], [], ['expense_account_id' => __('Depreciation expense account'), 'accumulated_account_id' => __('Accumulated depreciation account')]);
        $types = collect(app(\Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper::class)->accounts());
        if (!empty($data['expense_account_id']) && ($types[(int) $data['expense_account_id']]['category'] ?? null) !== 'expenses') {
            return back()->withErrors(['expense_account_id' => __('Choose an expense account for depreciation.')]);
        }
        if (!empty($data['accumulated_account_id']) && ($types[(int) $data['accumulated_account_id']]['category'] ?? null) !== 'assets') {
            return back()->withErrors(['accumulated_account_id' => __('Choose an asset (contra-asset) account for accumulated depreciation.')]);
        }
        $new = ['expense_account_id' => $data['expense_account_id'] ?? null, 'accumulated_account_id' => $data['accumulated_account_id'] ?? null];
        $old = ['expense_account_id' => $category->expense_account_id, 'accumulated_account_id' => $category->accumulated_account_id];
        if ($old != $new) {
            DB::transaction(function () use ($category, $new, $company) {
                $category->forceFill($new)->save();
                app(AuditTrail::class)->summary('asset_category', $company, (int) $category->id, $category->name, 'changed', $new);
            });
        }

        return back()->with('success', __('Category accounts saved.'));
    }

    private function cashAccountIds(): array
    {
        return collect(app(\Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper::class)->accounts())
            ->filter(fn ($account) => $account['is_cash'])->keys()->map(fn ($id) => (int) $id)->all();
    }

    public function post(Request $request)
    {
        abort_unless(Auth::user()->can('post-asset-depreciation'), 403);
        $month = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];
        try {
            [$count, $total] = $this->posting->post($month);
        } catch (DomainException|PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $count
            ? __('Posted depreciation for :count assets, :amount in total.', ['count' => $count, 'amount' => number_format($total, 2)])
            : __('Nothing was ready to post for this month.'));
    }

    /** Reverse a posted month: in the month itself while open, or by a correcting journal on an open date when it is closed. */
    public function reverse(Request $request)
    {
        abort_unless(Auth::user()->can('reverse-asset-depreciation'), 403);
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'reason' => ['required', 'string', 'max:255'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ], [], ['reason' => __('Reason'), 'date' => __('Correcting journal date')]);
        try {
            [$count, $total, $date] = $this->posting->reverse($data['month'], $data['reason'], $data['date'] ?? null);
        } catch (DomainException|PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Reversed depreciation for :count assets, :amount in total, dated :date.', ['count' => $count, 'amount' => number_format($total, 2), 'date' => $date]));
    }

    /** The activation checks as an Excel file (same numbers as the page). */
    public function exportChecks()
    {
        abort_unless(Auth::user()->can('post-asset-depreciation'), 403);
        $checks = $this->posting->checks();
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr(__('Activation checks'), 0, 31));
        $r = 1;
        $sheet->setCellValue("A{$r}", __('First month to post'));
        $sheet->setCellValue("B{$r}", $checks['start'] ?? '-');
        $r++;
        $sheet->setCellValue("A{$r}", __('Compared on'));
        $sheet->setCellValue("B{$r}", $checks['before_date'] ?? '-');
        $r++;
        $sheet->setCellValue("A{$r}", __('Last month with depreciation in the ledger'));
        $sheet->setCellValue("B{$r}", $checks['last_depreciation_month'] ?? '-');
        $r += 2;
        foreach ([__('Account'), __('Categories'), __('Assets'), __('Disposed before'), __('Register'), __('Ledger'), __('Difference'), __('Last depreciation month'), __('Other entries')] as $i => $head) {
            $sheet->setCellValue([$i + 1, $r], $head);
        }
        foreach ($checks['accounts'] as $account) {
            $r++;
            $values = [$account['account'], implode(', ', $account['categories']), $account['assets'], $account['disposed_before'],
                $account['register'], $account['ledger'], $account['difference'], $account['last_depreciation_month'] ?? '-', $account['other_entries']['count']];
            foreach ($values as $i => $value) {
                $sheet->setCellValue([$i + 1, $r], $value);
            }
        }
        $r += 2;
        $sheet->setCellValue("A{$r}", __('Month'));
        $sheet->setCellValue("B{$r}", __('State'));
        foreach ($checks['months'] as $month) {
            $r++;
            $sheet->setCellValue("A{$r}", $month['month']);
            $sheet->setCellValue("B{$r}", $month['state']);
        }
        $r += 2;
        $sheet->setCellValue("A{$r}", __('Blockers'));
        foreach ($checks['blockers'] ?: [__('None')] as $blocker) {
            $r++;
            $sheet->setCellValue("A{$r}", $blocker);
        }
        $path = tempnam(sys_get_temp_dir(), 'dep').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

        return response()->download($path, 'depreciation-activation-checks.xlsx')->deleteFileAfterSend();
    }
}
