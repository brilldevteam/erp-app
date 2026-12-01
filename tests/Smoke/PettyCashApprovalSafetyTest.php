<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use Workdo\PettyCashManagement\Models\PettyCashExpense;
use Workdo\PettyCashManagement\Models\PettyCashReimbursement;
use Workdo\PettyCashManagement\Models\PettyCashRequest;

/**
 * Petty cash approvals: the fund needs one of the company's own bank accounts,
 * nothing can be approved twice, and the approver is always the signed-in person.
 */
class PettyCashApprovalSafetyTest extends TestCase
{
    use DatabaseTransactions;

    private User $company;
    private object $bank;
    private ChartOfAccount $expenseAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = User::findOrFail(950);
        $this->actingAs($this->company)->withSession([
            AuthSessionService::SESSION_KEY => max(1, (int) ($this->company->security_version ?? 1)),
        ]);

        $this->bank = DB::table('bank_accounts')->where('created_by', 950)->whereNotNull('gl_account_id')->first();
        $this->expenseAccount = ChartOfAccount::billAccountOptions(950)->first(fn ($account) => str_starts_with($account->account_code, '5'));

        PettyCash::where('created_by', 950)->delete();
    }

    private function fund(array $values = []): PettyCash
    {
        return PettyCash::create(array_merge([
            'pettycash_number' => 'PC-TEST-' . uniqid(), 'date' => '2026-11-10', 'opening_balance' => 0, 'added_amount' => 500,
            'total_balance' => 500, 'total_expense' => 0, 'closing_balance' => 500, 'status' => 1,
            'creator_id' => 950, 'created_by' => 950,
        ], $values));
    }

    private function bankBalance(): float
    {
        return (float) DB::table('bank_accounts')->where('id', $this->bank->id)->value('current_balance');
    }

    private function approveFund(PettyCash $fund)
    {
        return $this->from('/petty-cash-management/petty-cashes')
            ->post(route('petty-cash-management.petty-cashes.approve', $fund->id));
    }

    private function category(): PettyCashCategory
    {
        return PettyCashCategory::create(['name' => 'Taxi ' . uniqid(), 'account_id' => $this->expenseAccount->id, 'creator_id' => 950, 'created_by' => 950]);
    }

    public function test_a_new_fund_needs_one_of_the_companys_own_bank_accounts(): void
    {
        $route = route('petty-cash-management.petty-cashes.store');
        $form = ['date' => '2026-11-20', 'added_amount' => 300, 'remarks' => 'Top-up'];

        $this->from('/petty-cash-management/petty-cashes')->post($route, $form)
            ->assertSessionHasErrors('bank_account_id');

        $otherBank = DB::table('bank_accounts')->where('created_by', '!=', 950)->value('id');
        $this->from('/petty-cash-management/petty-cashes')->post($route, $form + ['bank_account_id' => $otherBank])
            ->assertSessionHasErrors('bank_account_id');

        $this->assertSame(0, PettyCash::where('created_by', 950)->count());

        $this->from('/petty-cash-management/petty-cashes')->post($route, $form + ['bank_account_id' => $this->bank->id])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->bank->id, (int) PettyCash::where('created_by', 950)->value('bank_account_id'));
    }

    public function test_editing_a_fund_cannot_point_it_at_another_companys_bank(): void
    {
        $fund = $this->fund(['status' => 0, 'bank_account_id' => $this->bank->id]);
        $otherBank = DB::table('bank_accounts')->where('created_by', '!=', 950)->value('id');

        $this->from('/petty-cash-management/petty-cashes')
            ->put(route('petty-cash-management.petty-cashes.update', $fund->id), [
                'date' => '2026-11-10', 'added_amount' => 500, 'remarks' => '', 'bank_account_id' => $otherBank,
            ])->assertSessionHasErrors('bank_account_id');

        $this->assertSame($this->bank->id, (int) $fund->fresh()->bank_account_id);
    }

    public function test_a_fund_is_approved_and_the_bank_debited_only_once(): void
    {
        $fund = $this->fund(['status' => 0, 'bank_account_id' => $this->bank->id]);
        $before = $this->bankBalance();

        $this->approveFund($fund)->assertSessionHas('success');
        $this->approveFund($fund)->assertSessionHas('error', 'This petty cash fund is already approved.');

        $this->assertSame('1', (string) $fund->fresh()->status);
        $this->assertSame(1, JournalEntry::where('reference_type', 'petty_cash')->where('reference_id', $fund->id)->count());
        $this->assertEqualsWithDelta($before - 500, $this->bankBalance(), 0.001);
    }

    public function test_a_fund_without_a_bank_account_stays_draft_with_a_clear_message(): void
    {
        $fund = $this->fund(['status' => 0, 'bank_account_id' => null]);
        $before = $this->bankBalance();

        $this->approveFund($fund)->assertSessionHas('error', 'Choose the bank account the petty cash money comes from (Edit this fund), then approve it.');

        $this->assertSame('0', (string) $fund->fresh()->status);
        $this->assertSame(0, JournalEntry::where('reference_type', 'petty_cash')->where('reference_id', $fund->id)->count());
        $this->assertEqualsWithDelta($before, $this->bankBalance(), 0.001);
    }

    public function test_another_companys_fund_cannot_be_approved(): void
    {
        $other = PettyCash::where('created_by', '!=', 950)->where('status', 0)->first()
            ?? $this->fund(['status' => 0, 'created_by' => 1, 'creator_id' => 1]);

        $this->approveFund($other)->assertSessionHas('error', 'Permission denied');

        $this->assertSame('0', (string) $other->fresh()->status);
    }

    public function test_a_request_is_approved_once_and_the_approver_is_the_signed_in_person(): void
    {
        $fund = $this->fund();
        $request = PettyCashRequest::create([
            'user_id' => 950, 'categorie_id' => $this->category()->id, 'requested_amount' => 40, 'status' => 0,
            'remarks' => 'Taxi', 'creator_id' => 950, 'created_by' => 950,
        ]);
        $approve = fn () => $this->from('/petty-cash-management/petty-cash-requests')->put(
            route('petty-cash-management.petty-cash-requests.update-status', $request->id),
            ['status' => 1, 'approved_amount' => 40, 'approved_by' => 1]
        );

        $approve()->assertSessionHas('success');
        $approve()->assertSessionHas('error', 'This petty cash request has already been decided.');

        $this->assertSame(950, (int) $request->fresh()->approved_by);
        $this->assertSame(1, PettyCashExpense::where('request_id', $request->id)->count());
        $this->assertEqualsWithDelta(460, (float) $fund->fresh()->closing_balance, 0.001);
    }

    public function test_a_rejected_request_cannot_be_approved_later(): void
    {
        $this->fund();
        $request = PettyCashRequest::create([
            'user_id' => 950, 'categorie_id' => $this->category()->id, 'requested_amount' => 40, 'status' => 2,
            'remarks' => 'Taxi', 'creator_id' => 950, 'created_by' => 950,
        ]);

        $this->from('/petty-cash-management/petty-cash-requests')->put(
            route('petty-cash-management.petty-cash-requests.update-status', $request->id),
            ['status' => 1, 'approved_amount' => 40]
        )->assertSessionHas('error');

        $this->assertSame(0, PettyCashExpense::where('request_id', $request->id)->count());
    }

    public function test_a_request_needs_an_amount_to_be_approved(): void
    {
        $this->fund();
        $request = PettyCashRequest::create([
            'user_id' => 950, 'categorie_id' => $this->category()->id, 'requested_amount' => 40, 'status' => 0,
            'remarks' => 'Taxi', 'creator_id' => 950, 'created_by' => 950,
        ]);

        $this->from('/petty-cash-management/petty-cash-requests')->put(
            route('petty-cash-management.petty-cash-requests.update-status', $request->id),
            ['status' => 1]
        )->assertSessionHasErrors('approved_amount');

        $this->assertSame('0', (string) $request->fresh()->status);
    }

    public function test_a_reimbursement_is_approved_once_and_the_approver_is_the_signed_in_person(): void
    {
        $fund = $this->fund();
        $reimbursement = PettyCashReimbursement::create([
            'user_id' => 950, 'category_id' => $this->category()->id, 'amount' => 25, 'status' => 0,
            'description' => 'Office water', 'creator_id' => 950, 'created_by' => 950,
        ]);
        $approve = fn () => $this->from('/petty-cash-management/reimbursements')->put(
            route('petty-cash-management.reimbursements.update-status', $reimbursement->id),
            ['status' => 1, 'approved_amount' => 25, 'approved_by' => 1]
        );

        $approve()->assertSessionHas('success');
        $approve()->assertSessionHas('error', 'This reimbursement has already been decided.');

        $this->assertSame(950, (int) $reimbursement->fresh()->approved_by);
        $this->assertSame(1, PettyCashExpense::where('reimbursement_id', $reimbursement->id)->count());
        $this->assertEqualsWithDelta(475, (float) $fund->fresh()->closing_balance, 0.001);
    }
}
