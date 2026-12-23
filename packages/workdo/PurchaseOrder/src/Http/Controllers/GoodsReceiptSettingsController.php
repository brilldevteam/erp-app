<?php

namespace Workdo\PurchaseOrder\Http\Controllers;

use App\Support\ProvisionalFeatures;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\PurchaseOrder\Services\GoodsReceiptPolicy;
use Workdo\PurchaseOrder\Services\GrniPosting;
use Workdo\PurchaseOrder\Services\ThreeWayMatch;

/**
 * Goods receipt switches and GRNI accounts (Shakir Part C, PROVISIONAL). Both switches stay off until a
 * company owner sets them; the accounts are chosen by the company, never fixed ids.
 */
class GoodsReceiptSettingsController extends Controller
{
    public function edit()
    {
        $this->authorizeSettings();
        $company = creatorId();

        return Inertia::render('PurchaseOrder/GoodsReceipts/Settings', [
            'settings' => [
                'enabled' => GoodsReceiptPolicy::enabled($company),
                'posting' => ProvisionalFeatures::on(GrniPosting::POSTING, $company),
                'grni_account_id' => (string) (company_setting(GrniPosting::GRNI_ACCOUNT, $company) ?: ''),
                'inventory_account_id' => (string) (company_setting(GrniPosting::INVENTORY_ACCOUNT, $company) ?: ''),
                'variance_account_id' => (string) (company_setting(GrniPosting::VARIANCE_ACCOUNT, $company) ?: ''),
                'accept_inventory_difference' => false,
                'qty_tolerance' => (string) (company_setting(ThreeWayMatch::QTY_TOLERANCE, $company) ?: '0'),
                'price_tolerance' => (string) (company_setting(ThreeWayMatch::PRICE_TOLERANCE, $company) ?: '0'),
                'block' => ProvisionalFeatures::on(ThreeWayMatch::BLOCK, $company),
            ],
            // Bills post stock lines without an account to this account; GRNI should use the same one.
            'billInventoryAccountId' => (string) (GrniPosting::billInventoryAccountId($company) ?? ''),
            'accounts' => ChartOfAccount::where('created_by', $company)->where('is_active', true)->orderBy('account_code')
                ->get(['id', 'account_code', 'account_name', 'normal_balance']),
        ]);
    }

    public function update(Request $request)
    {
        $this->authorizeSettings();
        $ids = ChartOfAccount::where('created_by', creatorId())->where('is_active', true)->pluck('id')->all();
        $posting = $request->boolean('posting');
        $data = $request->validate([
            'enabled' => ['boolean'],
            'posting' => ['boolean'],
            // Posting needs all three accounts, each a different one; switched off they may stay empty.
            'grni_account_id' => [Rule::requiredIf($posting), 'nullable', 'integer', Rule::in($ids)],
            'inventory_account_id' => [Rule::requiredIf($posting), 'nullable', 'integer', Rule::in($ids), 'different:grni_account_id'],
            'variance_account_id' => [Rule::requiredIf($posting), 'nullable', 'integer', Rule::in($ids), 'different:grni_account_id', 'different:inventory_account_id'],
            'accept_inventory_difference' => ['boolean'],
            'qty_tolerance' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'price_tolerance' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'block' => ['boolean'],
        ]);
        if ($request->boolean('block') && !$request->boolean('enabled')) {
            return back()->withErrors(['block' => __('Switch goods receipts on before blocking bills that do not match.')]);
        }
        if ($posting && !$request->boolean('enabled')) {
            return back()->withErrors(['posting' => __('Switch goods receipts on before GRNI posting.')]);
        }
        if ($posting && ChartOfAccount::whereKey($data['grni_account_id'])->value('normal_balance') !== 'credit') {
            return back()->withErrors(['grni_account_id' => __('The GRNI account must be a liability (credit) account.')]);
        }
        if ($posting && ChartOfAccount::whereKey($data['inventory_account_id'])->value('normal_balance') !== 'debit') {
            return back()->withErrors(['inventory_account_id' => __('The inventory account must be an asset (debit) account.')]);
        }

        // Checked last, so a wrong account type gets its own message first.
        $billInventory = GrniPosting::billInventoryAccountId(creatorId());
        if ($posting && $billInventory && (int) $data['inventory_account_id'] !== $billInventory && !$request->boolean('accept_inventory_difference')) {
            return back()->withErrors(['inventory_account_id' => __('Bills post stock lines to a different inventory account. Receiving and billing would split inventory across two accounts. Choose the same account, or tick the box to accept the difference.')]);
        }

        ProvisionalFeatures::refuseSwitchOn($request->boolean('enabled'), $request->boolean('posting'), $request->boolean('block'));
        DB::transaction(function () use ($request, $data) {
            setSetting(GoodsReceiptPolicy::ENABLED, $request->boolean('enabled') ? 'on' : 'off');
            setSetting(GrniPosting::POSTING, $request->boolean('posting') ? 'on' : 'off');
            setSetting(GrniPosting::GRNI_ACCOUNT, (string) ($data['grni_account_id'] ?? ''));
            setSetting(GrniPosting::INVENTORY_ACCOUNT, (string) ($data['inventory_account_id'] ?? ''));
            setSetting(GrniPosting::VARIANCE_ACCOUNT, (string) ($data['variance_account_id'] ?? ''));
            setSetting(ThreeWayMatch::QTY_TOLERANCE, (string) round((float) ($data['qty_tolerance'] ?? 0), 4));
            setSetting(ThreeWayMatch::PRICE_TOLERANCE, (string) round((float) ($data['price_tolerance'] ?? 0), 4));
            setSetting(ThreeWayMatch::BLOCK, $request->boolean('block') ? 'on' : 'off');
        });

        return back()->with('success', __('Goods receipt settings saved.'));
    }

    private function authorizeSettings(): void
    {
        // Accounting settings: the company owner, or staff who manage the chart of accounts.
        abort_unless(Auth::user()->type === 'company' || Auth::user()->can('manage-chart-of-accounts'), 403);
    }
}
