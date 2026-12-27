<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Workdo\Account\Services\Intercompany;
use Workdo\DoubleEntry\Services\GroupReporting;
use Workdo\DoubleEntry\Services\IntercompanyBalances;

/**
 * Finance phase 2 E2a (PROVISIONAL, Shakir #9): group-company tags on customers and vendors, the intercompany
 * account flag, and confirmed document links. Every action needs the group reporting right and the group switch
 * (which honours the server lock). Nothing is posted and no other company's data is written.
 */
class IntercompanyController extends Controller
{
    public function __construct(private IntercompanyBalances $balances)
    {
    }

    private function authorize(): int
    {
        abort_unless(Auth::user()->can('manage-group-reporting'), 403);
        abort_unless(IntercompanyBalances::ready(), 404);
        if (!GroupReporting::enabled()) {
            throw ValidationException::withMessages(['enabled' => __('Group reporting is switched off. Switch it on first.')]);
        }

        return (int) creatorId();
    }

    /** Mark (or clear) the group company a customer or vendor stands for. */
    public function tagContact(Request $request)
    {
        $company = $this->authorize();
        $data = $request->validate(['side' => 'required|in:customer,vendor', 'user_id' => 'required|integer', 'group_company_id' => 'nullable|integer']);
        $table = $data['side'] === 'customer' ? 'customers' : 'vendors';
        $contact = DB::table($table)->where('user_id', $data['user_id'])->where('created_by', $company)->first(['id', 'group_company_id']);
        if (!$contact) {
            throw ValidationException::withMessages(['user_id' => __('The selected contact is not available.')]);
        }
        $tag = $data['group_company_id'] ? (int) $data['group_company_id'] : null;
        if ($tag !== null && !isset(Intercompany::taggable($company)[$tag])) {
            throw ValidationException::withMessages(['group_company_id' => __('The selected group company is not linked to this company.')]);
        }
        if ((int) ($contact->group_company_id ?? 0) !== (int) ($tag ?? 0)) {
            DB::transaction(function () use ($table, $contact, $tag, $company, $data) {
                DB::table($table)->where('id', $contact->id)->update(['group_company_id' => $tag, 'updated_at' => now()]);
                app(AuditTrail::class)->summary($data['side'], $company, (int) $contact->id, 'Group company', 'changed', ['group_company_id' => $tag]);
            });
        }

        return back()->with('success', __('Group company saved. Documents already posted keep the mark they had.'));
    }

    /** Flag (or unflag) a balance-sheet account as an intercompany account. */
    public function flagAccount(Request $request)
    {
        $company = $this->authorize();
        $data = $request->validate(['account_id' => 'required|integer', 'flag' => 'required|boolean']);
        $account = DB::table('chart_of_accounts as a')->leftJoin('account_types as t', 't.id', '=', 'a.account_type_id')->leftJoin('account_categories as c', 'c.id', '=', 't.category_id')
            ->where('a.id', $data['account_id'])->where('a.created_by', $company)->first(['a.id', 'a.account_code', 'a.is_intercompany', 'c.type as category']);
        if (!$account) {
            throw ValidationException::withMessages(['account_id' => __('The selected account is not available.')]);
        }
        if ($data['flag'] && !in_array($account->category, ['assets', 'liabilities'], true)) {
            throw ValidationException::withMessages(['account_id' => __('Only an asset or liability account can be an intercompany account.')]);
        }
        if ($data['flag'] && in_array((string) $account->account_code, ['1100', '2000'], true)) {
            throw ValidationException::withMessages(['account_id' => __('The receivable and payable control accounts cannot be intercompany accounts. Use a separate intercompany account.')]);
        }
        if (!$data['flag'] && DB::table('journal_entry_items')->where('account_id', $account->id)->whereNotNull('counterparty_company_id')->exists()) {
            throw ValidationException::withMessages(['account_id' => __('Lines on this account name a group company, so it must stay an intercompany account.')]);
        }
        if ((bool) $account->is_intercompany !== (bool) $data['flag']) {
            DB::transaction(function () use ($account, $data, $company) {
                DB::table('chart_of_accounts')->where('id', $account->id)->update(['is_intercompany' => (bool) $data['flag'], 'updated_at' => now()]);
                app(AuditTrail::class)->summary('chart_of_account', $company, (int) $account->id, (string) $account->account_code, 'changed', ['is_intercompany' => (bool) $data['flag']]);
            });
        }

        return back()->with('success', __('Intercompany account saved.'));
    }

    /** The group drill-down: both companies' documents for one group company, with links. */
    public function documents(int $member)
    {
        $this->authorize();

        return Inertia::render('DoubleEntry/GroupReporting/Intercompany', $this->balances->documents($member));
    }

    public function confirm(Request $request, int $member)
    {
        $this->authorize();
        $types = implode(',', array_keys(IntercompanyBalances::PAIRS));
        $data = $request->validate(['home_type' => "required|in:$types", 'home_id' => 'required|integer', 'member_type' => "required|in:$types", 'member_id' => 'required|integer']);
        $this->balances->confirm($member, $data['home_type'], (int) $data['home_id'], $data['member_type'], (int) $data['member_id']);

        return back()->with('success', __('Documents linked. Nothing is posted.'));
    }

    public function cancel(Request $request, int $member, int $link)
    {
        $this->authorize();
        $data = $request->validate(['reason' => 'required|string|max:500']);
        $this->balances->cancel($member, $link, $data['reason']);

        return back()->with('success', __('Link cancelled.'));
    }
}
