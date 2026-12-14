<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashAttachment;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use Workdo\PettyCashManagement\Models\PettyCashExpense;
use Workdo\PettyCashManagement\Models\PettyCashRequest;
use Workdo\PettyCashManagement\Models\PettyCashRequestLine;

/**
 * Sithari's review #5: bulk petty cash requests. Draft -> submitted -> approved / rejected / returned;
 * approval posts one journal per line, exactly once, with its own transaction number.
 */
class PettyCashBulkRequestTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 950;

    private User $company;
    private ChartOfAccount $expenseAccount;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->company = User::findOrFail(self::COMPANY);
        $this->signIn($this->company);
        $this->expenseAccount = ChartOfAccount::billAccountOptions(self::COMPANY)->first(fn ($account) => str_starts_with($account->account_code, '5'));

        PettyCash::where('created_by', self::COMPANY)->delete();
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function fund(float $balance = 500): PettyCash
    {
        return PettyCash::create([
            'pettycash_number' => 'PC-BULK-'.uniqid(), 'date' => '2026-11-10', 'opening_balance' => 0, 'added_amount' => $balance,
            'total_balance' => $balance, 'total_expense' => 0, 'closing_balance' => $balance, 'status' => 1,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
        ]);
    }

    private function category(?int $accountId = null): PettyCashCategory
    {
        return PettyCashCategory::create(['name' => 'Bulk '.uniqid(), 'account_id' => $accountId === 0 ? null : ($accountId ?? $this->expenseAccount->id),
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
    }

    private function form(array $lines, bool $submit = false, array $extra = []): array
    {
        return array_merge(['user_id' => self::COMPANY, 'request_date' => '2026-12-14', 'remarks' => 'Week 50', 'submit' => $submit ? 1 : 0, 'lines' => $lines], $extra);
    }

    private function create(array $lines, bool $submit = false): PettyCashRequest
    {
        $this->post(route('petty-cash-management.petty-cash-requests.bulk.store'), $this->form($lines, $submit))->assertSessionHasNoErrors();

        return PettyCashRequest::where('created_by', self::COMPANY)->where('is_bulk', true)->latest('id')->firstOrFail();
    }

    private function decide(PettyCashRequest $request, string $action, ?string $reason = null)
    {
        return $this->from('/petty-cash-management/petty-cash-requests')
            ->post(route('petty-cash-management.petty-cash-requests.bulk.decide', $request->id), ['action' => $action, 'reason' => $reason]);
    }

    private function journalsFor(PettyCashRequest $request)
    {
        $expenseIds = PettyCashExpense::where('request_id', $request->id)->pluck('id');

        return JournalEntry::where('reference_type', 'petty_cash_expense')->whereIn('reference_id', $expenseIds)->with('items')->get();
    }

    public function test_draft_then_submit_then_approve_posts_one_journal_per_line_exactly_once(): void
    {
        $fund = $this->fund(500);
        $taxi = $this->category();
        $food = $this->category();

        $request = $this->create([
            ['date' => '2026-12-10', 'category_id' => $taxi->id, 'amount' => 40, 'description' => 'Taxi to client',
                'attachments' => [UploadedFile::fake()->create('taxi.pdf', 20, 'application/pdf')]],
            ['date' => '2026-12-11', 'category_id' => $food->id, 'amount' => 25.5, 'description' => 'Lunch meeting'],
        ]);
        $this->assertSame(PettyCashRequest::DRAFT, (string) $request->status);
        $this->assertEqualsWithDelta(65.5, (float) $request->requested_amount, 0.001);
        $this->assertSame(0, PettyCashExpense::where('request_id', $request->id)->count(), 'A draft posts nothing.');
        $firstLine = PettyCashRequestLine::where('request_id', $request->id)->where('line_no', 1)->firstOrFail();
        $this->assertSame(1, PettyCashAttachment::where('attachable_type', PettyCashAttachment::LINE)->where('attachable_id', $firstLine->id)->count());

        // Accounts cannot decide on a draft.
        $this->decide($request, 'approve')->assertSessionHas('error');

        $lines = PettyCashRequestLine::where('request_id', $request->id)->orderBy('line_no')->get();
        $this->post(route('petty-cash-management.petty-cash-requests.bulk.update', $request->id), $this->form([
            ['id' => $lines[0]->id, 'date' => '2026-12-10', 'category_id' => $taxi->id, 'amount' => 40, 'description' => 'Taxi to client'],
            ['id' => $lines[1]->id, 'date' => '2026-12-11', 'category_id' => $food->id, 'amount' => 25.5, 'description' => 'Lunch meeting'],
        ], true))->assertSessionHasNoErrors();
        $this->assertSame(PettyCashRequest::PENDING, (string) $request->fresh()->status);

        // Once submitted the requester cannot change it.
        $this->post(route('petty-cash-management.petty-cash-requests.bulk.update', $request->id), $this->form([
            ['date' => '2026-12-10', 'category_id' => $taxi->id, 'amount' => 999],
        ]))->assertSessionHas('error');

        $this->decide($request, 'approve')->assertSessionHas('success');
        $this->decide($request, 'approve')->assertSessionHas('error');

        $request->refresh();
        $this->assertSame(PettyCashRequest::APPROVED, (string) $request->status);
        $this->assertEqualsWithDelta(65.5, (float) $request->approved_amount, 0.001);
        $this->assertEqualsWithDelta(434.5, (float) $fund->fresh()->closing_balance, 0.001);

        $expenses = PettyCashExpense::where('request_id', $request->id)->get();
        $this->assertCount(2, $expenses);
        $this->assertEqualsCanonicalizing($lines->pluck('id')->all(), $expenses->pluck('request_line_id')->map(fn ($id) => (int) $id)->all());

        $journals = $this->journalsFor($request);
        $this->assertCount(2, $journals);
        foreach ($journals as $journal) {
            $this->assertEqualsWithDelta((float) $journal->total_debit, (float) $journal->total_credit, 0.001);
            $this->assertSame($this->expenseAccount->id, (int) $journal->items->firstWhere('debit_amount', '>', 0)->account_id);
        }
        $this->assertSame('2026-12-10', JournalEntry::find($journals->pluck('id')->min())->journal_date->format('Y-m-d'));

        $numbers = PettyCashRequestLine::where('request_id', $request->id)->orderBy('line_no')->pluck('transaction_number')->all();
        $this->assertSame([$request->request_number.'-01', $request->request_number.'-02'], $numbers);
    }

    public function test_a_line_whose_category_has_no_account_rolls_everything_back(): void
    {
        $fund = $this->fund(500);
        $request = $this->create([
            ['date' => '2026-12-10', 'category_id' => $this->category()->id, 'amount' => 10],
            ['date' => '2026-12-10', 'category_id' => $this->category(0)->id, 'amount' => 20],
        ], true);

        $this->decide($request, 'approve')->assertSessionHas('error');

        $this->assertSame(PettyCashRequest::PENDING, (string) $request->fresh()->status);
        $this->assertSame(0, PettyCashExpense::where('request_id', $request->id)->count());
        $this->assertEqualsWithDelta(500, (float) $fund->fresh()->closing_balance, 0.001);
        $this->assertSame(0, PettyCashRequestLine::where('request_id', $request->id)->whereNotNull('transaction_number')->count());
    }

    public function test_not_enough_money_in_the_fund_is_refused(): void
    {
        $fund = $this->fund(30);
        $request = $this->create([
            ['date' => '2026-12-10', 'category_id' => $this->category()->id, 'amount' => 20],
            ['date' => '2026-12-10', 'category_id' => $this->category()->id, 'amount' => 20],
        ], true);

        $this->decide($request, 'approve')->assertSessionHas('error');
        $this->assertSame(0, PettyCashExpense::where('request_id', $request->id)->count());
        $this->assertEqualsWithDelta(30, (float) $fund->fresh()->closing_balance, 0.001);
    }

    public function test_return_for_changes_then_edit_and_submit_again(): void
    {
        $this->fund(500);
        $category = $this->category();
        $request = $this->create([
            ['date' => '2026-12-10', 'category_id' => $category->id, 'amount' => 10],
            ['date' => '2026-12-10', 'category_id' => $category->id, 'amount' => 999],
        ], true);

        $this->decide($request, 'return')->assertSessionHasErrors('reason');
        $this->decide($request, 'return', 'Line 2 has no receipt')->assertSessionHas('success');
        $request->refresh();
        $this->assertSame(PettyCashRequest::RETURNED, (string) $request->status);
        $this->assertSame('Line 2 has no receipt', $request->return_reason);

        $keep = PettyCashRequestLine::where('request_id', $request->id)->where('line_no', 1)->firstOrFail();
        $this->post(route('petty-cash-management.petty-cash-requests.bulk.update', $request->id), $this->form([
            ['id' => $keep->id, 'date' => '2026-12-10', 'category_id' => $category->id, 'amount' => 10],
        ], true))->assertSessionHasNoErrors();

        $request->refresh();
        $this->assertSame(PettyCashRequest::PENDING, (string) $request->status);
        $this->assertSame(1, PettyCashRequestLine::where('request_id', $request->id)->count());
        $this->assertEqualsWithDelta(10, (float) $request->requested_amount, 0.001);

        $this->decide($request, 'approve')->assertSessionHas('success');
        $this->assertSame(1, PettyCashExpense::where('request_id', $request->id)->count());
    }

    public function test_lines_can_be_added_on_top_removed_and_reordered_in_one_save(): void
    {
        $category = $this->category();
        $request = $this->create([
            ['date' => '2026-12-10', 'category_id' => $category->id, 'amount' => 1, 'description' => 'one'],
            ['date' => '2026-12-10', 'category_id' => $category->id, 'amount' => 2, 'description' => 'two'],
            ['date' => '2026-12-10', 'category_id' => $category->id, 'amount' => 3, 'description' => 'three'],
        ]);
        $lines = PettyCashRequestLine::where('request_id', $request->id)->orderBy('line_no')->get();

        // New line first, line "two" removed, lines "three" and "one" swapped.
        $this->post(route('petty-cash-management.petty-cash-requests.bulk.update', $request->id), $this->form([
            ['date' => '2026-12-11', 'category_id' => $category->id, 'amount' => 4, 'description' => 'new'],
            ['id' => $lines[2]->id, 'date' => '2026-12-10', 'category_id' => $category->id, 'amount' => 3, 'description' => 'three'],
            ['id' => $lines[0]->id, 'date' => '2026-12-10', 'category_id' => $category->id, 'amount' => 1, 'description' => 'one',
                'attachments' => [UploadedFile::fake()->create('one.pdf', 20, 'application/pdf')]],
        ]))->assertSessionHasNoErrors();

        // The file goes to the line it was sent with, even though a new line was added above it.
        $this->assertSame([$lines[0]->id], PettyCashAttachment::where('attachable_type', PettyCashAttachment::LINE)
            ->whereIn('attachable_id', PettyCashRequestLine::where('request_id', $request->id)->pluck('id'))->pluck('attachable_id')->map(fn ($id) => (int) $id)->all());

        $this->assertSame(['new', 'three', 'one'], PettyCashRequestLine::where('request_id', $request->id)->orderBy('line_no')->pluck('description')->all());
        $this->assertSame([1, 2, 3], PettyCashRequestLine::where('request_id', $request->id)->orderBy('line_no')->pluck('line_no')->map(fn ($n) => (int) $n)->all());
        $this->assertEqualsWithDelta(8, (float) $request->refresh()->requested_amount, 0.001);

        // Documents of a bulk request belong on its lines, not on the request itself.
        $this->post(route('petty-cash-management.attachments.store', ['type' => 'request', 'id' => $request->id]), [
            'attachments' => [UploadedFile::fake()->create('loose.pdf', 20, 'application/pdf')],
        ])->assertForbidden();
    }

    public function test_staff_cannot_approve_their_own_bulk_request_and_the_old_approve_route_does_not_post_it(): void
    {
        $this->fund(500);
        $staff = User::where('created_by', self::COMPANY)->where('type', '!=', 'company')->emp()->first()
            ?? User::forceCreate(['name' => 'Bulk staff', 'email' => 'bulk-staff-'.uniqid().'@example.test', 'password' => bcrypt(str()->random(32)),
                'type' => 'staff', 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'email_verified_at' => now()]);
        foreach (['manage-petty-cash-requests', 'manage-any-petty-cash-requests', 'create-petty-cash-requests', 'approve-petty-cash-requests'] as $permission) {
            $staff->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->signIn($staff);
        $this->post(route('petty-cash-management.petty-cash-requests.bulk.store'), $this->form([
            ['date' => '2026-12-10', 'category_id' => $this->category()->id, 'amount' => 15],
        ], true, ['user_id' => $staff->id]))->assertSessionHasNoErrors();
        $request = PettyCashRequest::where('created_by', self::COMPANY)->where('is_bulk', true)->latest('id')->firstOrFail();

        $this->decide($request, 'approve')->assertSessionHas('error', 'You cannot approve your own request. Ask another approver.');

        $this->signIn($this->company);
        $this->from('/petty-cash-management/petty-cash-requests')
            ->put(route('petty-cash-management.petty-cash-requests.update-status', $request->id), ['status' => 1, 'approved_amount' => 15])
            ->assertRedirect(route('petty-cash-management.petty-cash-requests.bulk.show', $request->id));
        $this->assertSame(0, PettyCashExpense::where('request_id', $request->id)->count());
    }

    public function test_another_companys_category_is_refused_and_deleting_an_approved_request_reverses_every_line(): void
    {
        $fund = $this->fund(500);
        $foreign = PettyCashCategory::where('created_by', '!=', self::COMPANY)->value('id')
            ?? PettyCashCategory::create(['name' => 'Foreign', 'creator_id' => 4, 'created_by' => 4])->id;
        $this->post(route('petty-cash-management.petty-cash-requests.bulk.store'), $this->form([
            ['date' => '2026-12-10', 'category_id' => $foreign, 'amount' => 15],
        ]))->assertSessionHasErrors('lines.0.category_id');

        $request = $this->create([
            ['date' => '2026-12-10', 'category_id' => $this->category()->id, 'amount' => 30],
            ['date' => '2026-12-10', 'category_id' => $this->category()->id, 'amount' => 20],
        ], true);
        $this->decide($request, 'approve')->assertSessionHas('success');
        $journalIds = $this->journalsFor($request)->pluck('id');
        $this->assertCount(2, $journalIds);

        $this->from('/petty-cash-management/petty-cash-requests')
            ->delete(route('petty-cash-management.petty-cash-requests.destroy', $request->id))->assertSessionHas('success');

        $this->assertSame(0, JournalEntry::whereIn('id', $journalIds)->count());
        $this->assertEqualsWithDelta(500, (float) $fund->fresh()->closing_balance, 0.001);
        $this->assertSame(0, PettyCashRequestLine::where('request_id', $request->id)->count());
    }
}
