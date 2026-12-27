<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\PettyCashManagement\Http\Controllers\BulkPettyCashRequestController;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashAttachment;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use Workdo\PettyCashManagement\Models\PettyCashExpense;
use Workdo\PettyCashManagement\Models\PettyCashRequest;
use Workdo\PettyCashManagement\Models\PettyCashRequestLine;

/**
 * Codex review: petty cash changes racing with an approval. The "other session" is simulated by running its
 * change right after the first unlocked read, i.e. between the early checks and the locked transaction.
 */
class PettyCashRaceTest extends TestCase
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

    /** Runs $change once, right after the first SELECT on $table that does not lock. */
    private function afterFirstUnlockedRead(string $table, callable $change): void
    {
        $fired = false;
        DB::listen(function (QueryExecuted $query) use (&$fired, $table, $change) {
            $sql = strtolower($query->sql);
            if ($fired || !str_starts_with($sql, 'select') || !str_contains($sql, "from `{$table}`") || str_contains($sql, 'for update')) {
                return;
            }
            $fired = true;
            $change();
        });
    }

    private function bulkRequest(bool $submit, array $attachments = []): PettyCashRequest
    {
        PettyCash::create([
            'pettycash_number' => 'PC-RACE-'.uniqid(), 'date' => '2026-11-10', 'opening_balance' => 0, 'added_amount' => 500,
            'total_balance' => 500, 'total_expense' => 0, 'closing_balance' => 500, 'status' => 1,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
        ]);
        $category = PettyCashCategory::create(['name' => 'Race '.uniqid(), 'account_id' => $this->expenseAccount->id,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);

        $this->post(route('petty-cash-management.petty-cash-requests.bulk.store'), [
            'user_id' => self::COMPANY, 'request_date' => '2026-12-14', 'submit' => $submit ? 1 : 0,
            'lines' => [
                ['date' => '2026-12-10', 'category_id' => $category->id, 'amount' => 20, 'attachments' => $attachments],
                ['date' => '2026-12-11', 'category_id' => $category->id, 'amount' => 30],
            ],
        ])->assertSessionHasNoErrors();

        return PettyCashRequest::where('created_by', self::COMPANY)->where('is_bulk', true)->latest('id')->firstOrFail();
    }

    /** What the approver's session does: the real bulk approval, as the company owner. */
    private function approveAsOwner(PettyCashRequest $request): void
    {
        $current = Auth::user();
        Auth::setUser($this->company);
        app(BulkPettyCashRequestController::class)->decide(Request::create('/', 'POST', ['action' => 'approve']), PettyCashRequest::findOrFail($request->id));
        Auth::setUser($current);
    }

    private function journalCount(PettyCashRequest $request): int
    {
        $expenseIds = PettyCashExpense::where('request_id', $request->id)->pluck('id');

        return JournalEntry::where('reference_type', 'petty_cash_expense')->whereIn('reference_id', $expenseIds)->count();
    }

    public function test_a_line_document_cannot_be_removed_once_the_request_was_approved_in_between(): void
    {
        $request = $this->bulkRequest(false, [UploadedFile::fake()->create('taxi.pdf', 20, 'application/pdf')]);
        $line = PettyCashRequestLine::where('request_id', $request->id)->where('line_no', 1)->firstOrFail();
        $attachment = PettyCashAttachment::where('attachable_type', PettyCashAttachment::LINE)->where('attachable_id', $line->id)->firstOrFail();

        // The early check sees a draft; the approval lands before the delete runs.
        $this->afterFirstUnlockedRead('petty_cash_requests', fn () => DB::table('petty_cash_requests')->where('id', $request->id)->update(['status' => PettyCashRequest::APPROVED]));

        $this->delete(route('petty-cash-management.attachments.destroy', $attachment->id))->assertForbidden();
        $this->assertNotNull(PettyCashAttachment::find($attachment->id), 'The document of an approved request stays.');
    }

    public function test_deleting_a_request_that_was_approved_in_between_reverses_every_posted_line(): void
    {
        $request = $this->bulkRequest(true);
        $fund = PettyCash::where('created_by', self::COMPANY)->latest('id')->firstOrFail();

        // The delete page loaded a pending request; the approval posts both lines before the delete runs.
        $postedInBetween = null;
        $this->afterFirstUnlockedRead('petty_cash_requests', function () use ($request, &$postedInBetween) {
            $this->approveAsOwner($request);
            $postedInBetween = $this->journalCount($request);
        });

        $this->from('/petty-cash-management/petty-cash-requests')
            ->delete(route('petty-cash-management.petty-cash-requests.destroy', $request->id))
            ->assertSessionHas('success');

        $this->assertSame(2, $postedInBetween, 'The approval really posted both lines before the delete.');
        $this->assertNull(PettyCashRequest::find($request->id));
        $this->assertSame(0, PettyCashExpense::where('request_id', $request->id)->count());
        $this->assertSame(0, PettyCashRequestLine::where('request_id', $request->id)->count());
        $this->assertSame(0, JournalEntry::where('reference_type', 'petty_cash_expense')->where('created_by', self::COMPANY)
            ->where('created_at', '>=', now()->subMinute())->count(), 'Both journals are removed again.');
        $this->assertEqualsWithDelta(500, (float) $fund->refresh()->closing_balance, 0.001, 'The fund gets the full amount back.');
    }

    public function test_staff_without_approval_rights_cannot_delete_a_request_approved_in_between(): void
    {
        $request = $this->bulkRequest(true);
        $fund = PettyCash::where('created_by', self::COMPANY)->latest('id')->firstOrFail();

        $staff = User::forceCreate(['name' => 'Race staff', 'email' => 'race-staff-'.uniqid().'@example.test', 'password' => bcrypt(str()->random(32)),
            'type' => 'staff', 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'email_verified_at' => now()]);
        foreach (['manage-petty-cash-requests', 'manage-any-petty-cash-requests', 'delete-petty-cash-requests'] as $permission) {
            $staff->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertFalse($staff->can('approve-petty-cash-requests'));
        $this->signIn($staff);

        // The early check sees a pending request (staff may delete it); it is approved before the delete runs.
        $this->afterFirstUnlockedRead('petty_cash_requests', fn () => $this->approveAsOwner($request));

        $this->from('/petty-cash-management/petty-cash-requests')
            ->delete(route('petty-cash-management.petty-cash-requests.destroy', $request->id))
            ->assertSessionHas('error');

        $request->refresh();
        $this->assertSame(PettyCashRequest::APPROVED, (string) $request->status);
        $this->assertSame(2, PettyCashExpense::where('request_id', $request->id)->count());
        $this->assertSame(2, $this->journalCount($request), 'Approved spending stays posted.');
        $this->assertEqualsWithDelta(450, (float) $fund->refresh()->closing_balance, 0.001);
    }
}
