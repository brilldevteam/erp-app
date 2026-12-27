<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\SalesInvoice;
use App\Services\Audit\AuditTrail;
use App\Support\ProvisionalFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Exceptions\PeriodClosedException;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\DoubleEntry\Models\InvoiceWriteOff;
use Workdo\DoubleEntry\Services\InvoiceWriteOffs;

/** Finance phase 2 D2b (PROVISIONAL): bad-debt write-off of a sales invoice, its cancellation and its settings. */
class InvoiceWriteOffController extends Controller
{
    public function store(Request $request, SalesInvoice $salesInvoice, InvoiceWriteOffs $writeOffs)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'write_off_date' => 'required|date',
            'reason' => 'required|string|max:500',
            'request_token' => 'nullable|string|max:64',
        ]);
        try {
            $writeOffs->post($salesInvoice, (float) $data['amount'], $data['write_off_date'], $data['reason'], $data['request_token'] ?? null);
        } catch (PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Invoice written off as bad debt.'));
    }

    public function cancel(Request $request, InvoiceWriteOff $writeOff, InvoiceWriteOffs $writeOffs)
    {
        $data = $request->validate(['reason' => 'required|string|max:500']);
        try {
            $writeOffs->cancel($writeOff, $data['reason']);
        } catch (PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Write-off cancelled.'));
    }

    public function settings(Request $request)
    {
        abort_unless(Auth::user()->can('manage-ecl-preview'), 403);
        $data = $request->validate(['enabled' => 'required|boolean', 'account_id' => 'nullable|integer']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $accountId = null;
        if (!empty($data['account_id'])) {
            $account = ChartOfAccount::where('created_by', $company)->find($data['account_id']);
            if (!$account || !InvoiceWriteOffs::isExpense($account)) {
                return back()->withErrors(['account_id' => __('The bad debt account must be an expense account of this company.')]);
            }
            $accountId = $account->id;
        }
        if ($data['enabled'] && $accountId === null) {
            return back()->withErrors(['account_id' => __('Set the bad debt account (an expense account) before writing off an invoice.')]);
        }
        $values = [InvoiceWriteOffs::ENABLED => $data['enabled'] ? 'on' : 'off', InvoiceWriteOffs::ACCOUNT => (string) ($accountId ?? '')];
        DB::transaction(function () use ($values, $company) {
            foreach ($values as $key => $value) {
                setSetting($key, $value, $company);
            }
            app(AuditTrail::class)->summary('setting', $company, 0, 'Bad-debt write-off', 'changed', $values);
        });

        return back()->with('success', __('Bad-debt write-off settings saved.'));
    }
}
