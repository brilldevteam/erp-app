<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\Contract\Models\Contract;
use Workdo\Contract\Models\ContractAttachment;
use Workdo\Contract\Models\ContractComment;
use Workdo\Contract\Models\ContractRenewal;
use Workdo\Contract\Models\ContractSignature;
use Workdo\Contract\Models\ContractType;

/** Contract 5.3: our extra fields (scope of work, amount paid) are kept, and people reach only their own contracts. */
class ContractTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const OTHER_COMPANY = 664;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function staff(array $permissions, int $company = self::COMPANY): User
    {
        $user = User::forceCreate(['name' => 'Contract Staff', 'email' => 'contract-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => $company, 'creator_id' => $company, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $user->givePermissionTo(Permission::whereIn('name', $permissions)->get());

        return $user;
    }

    private function type(int $company = self::COMPANY): ContractType
    {
        return ContractType::forceCreate(['name' => 'Type Test', 'is_active' => true, 'creator_id' => $company, 'created_by' => $company]);
    }

    private function contract(int $company = self::COMPANY, array $extra = []): Contract
    {
        return Contract::forceCreate($extra + ['subject' => 'Contract Test ' . uniqid(), 'scope_of_work' => 'Paint the wall', 'user_id' => $company, 'value' => 500, 'amount_paid' => 100,
            'type_id' => $this->type($company)->id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'pending', 'creator_id' => $company, 'created_by' => $company]);
    }

    private function form(array $extra = []): array
    {
        return $extra + ['subject' => 'Form ' . uniqid(), 'scope_of_work' => 'Build the house', 'user_id' => self::COMPANY, 'value' => '1000', 'amount_paid' => '250',
            'type_id' => $this->type()->id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'description' => 'x', 'status' => 'pending'];
    }

    public function test_scope_of_work_and_amount_paid_are_saved_updated_and_shown(): void
    {
        $this->post(route('contract.store'), $form = $this->form())->assertSessionHasNoErrors();
        $contract = Contract::where('subject', $form['subject'])->firstOrFail();
        $this->assertSame('Build the house', $contract->scope_of_work);
        $this->assertSame(750.0, $contract->remaining_balance);

        // Saving only the description (contract page) keeps the amount paid; an emptied amount becomes 0.
        $edit = $form; unset($edit['amount_paid']);
        $this->put(route('contract.update', $contract->id), ['scope_of_work' => 'New scope'] + $edit)->assertSessionHasNoErrors();
        $this->assertSame('New scope', $contract->refresh()->scope_of_work);
        $this->assertSame('250.00', $contract->amount_paid);
        $this->put(route('contract.update', $contract->id), ['amount_paid' => ''] + $form)->assertSessionHasNoErrors();
        $this->assertSame('0.00', $contract->refresh()->amount_paid);

        $this->post(route('contract.store'), $empty = $this->form(['amount_paid' => '']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('contracts', ['subject' => $empty['subject'], 'amount_paid' => 0]);

        $shown = $this->get(route('contract.show', $contract->id))->assertOk()->inertiaProps('contract');
        $this->assertSame('2026-01-01', $shown['start_date'], 'The page sends the dates back as it got them, so a time zone would move them a day.');
        $this->put(route('contract.update', $contract->id), ['start_date' => $shown['start_date'], 'end_date' => $shown['end_date']] + $form)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('contracts', ['id' => $contract->id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        $this->assertEquals(1000, $shown['remaining_balance']);
        $this->assertSame(['id', 'name', 'avatar'], array_keys($shown['user']));
        $this->get(route('contract.preview', $contract->id))->assertOk();

        $this->post(route('contract.duplicate', $contract->id), $copy = $this->form())->assertSessionHasNoErrors();
        $this->assertDatabaseHas('contracts', ['subject' => $copy['subject'], 'scope_of_work' => $contract->scope_of_work]);
    }

    public function test_lists_open_filter_and_old_addresses_work(): void
    {
        $soon = $this->contract(self::COMPANY, ['end_date' => now()->addDays(5)->toDateString()]);
        $late = $this->contract(self::COMPANY, ['end_date' => now()->addYear()->toDateString()]);
        foreach ([[], ['sort' => 'nothing', 'direction' => 'sideways'], ['date_from' => 'rubbish'], ['date_from' => '2026-01-01', 'date_to' => '2026-01-02'], ['subject' => '500']] as $query) {
            $this->get(route('contract.index', $query))->assertOk();
            $this->get(route('contract-types.index', $query))->assertOk();
        }
        $ids = collect($this->get('/contract?expiring_soon=1&per_page=500')->assertOk()->inertiaProps('contracts.data'))->pluck('id');
        $this->assertContains($soon->id, $ids);
        $this->assertNotContains($late->id, $ids);

        $this->assertSame(1, collect($this->get(route('contract-types.index', ['per_page' => 500]))->inertiaProps('contracttypes.data'))->firstWhere('id', $late->type_id)['contracts_count']);
        $this->delete(route('contract.destroy', 99999999))->assertRedirect(route('contract.index'));
    }

    public function test_another_companys_contracts_types_and_users_are_out_of_reach(): void
    {
        $other = $this->contract(self::OTHER_COMPANY);
        $ids = collect($this->get(route('contract.index', ['per_page' => 500]))->inertiaProps('contracts.data'))->pluck('id');
        $this->assertNotContains($other->id, $ids);
        $this->get(route('contract.show', $other->id))->assertRedirect(route('contract.index'));
        $this->put(route('contract.update', $other->id), $this->form());
        $this->patch(route('contract.update-status', $other->id), ['status' => 'closed']);
        $this->delete(route('contract.destroy', $other->id));
        $this->assertSame('pending', $other->refresh()->status);
        $this->post(route('contract-comments.store', $other->id), ['comment' => 'x'])->assertNotFound();

        $foreign = $this->staff([], self::OTHER_COMPANY);
        $this->post(route('contract.store'), $this->form(['user_id' => $foreign->id]))->assertSessionHasErrors('user_id');
        $this->post(route('contract.store'), $this->form(['type_id' => $other->type_id]))->assertSessionHasErrors('type_id');
    }

    public function test_limited_staff_reach_only_their_own_contracts_and_entries(): void
    {
        $staff = $this->staff(['manage-contracts', 'manage-own-contracts', 'view-contracts', 'edit-contracts', 'delete-contracts', 'signatures-contracts', 'manage-any-contract-comments',
            'create-contract-comments', 'edit-contract-comments', 'delete-contract-comments', 'create-contract-renewals', 'edit-contract-renewals', 'delete-contract-renewals']);
        $hidden = $this->contract();
        $mine = $this->contract(self::COMPANY, ['user_id' => $staff->id]);
        $bossComment = ContractComment::create(['contract_id' => $mine->id, 'comment' => 'Boss', 'user_id' => self::COMPANY, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $bossRenewal = ContractRenewal::create(['contract_id' => $mine->id, 'start_date' => '2027-01-01', 'end_date' => '2028-01-01', 'value' => 1, 'status' => 'pending', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $png = 'data:image/png;base64,' . base64_encode('picture-data');
        $this->signIn($staff);

        $this->get(route('contract.show', $mine->id))->assertOk();
        $this->get(route('contract.show', $hidden->id))->assertRedirect(route('contract.index'));
        $this->delete(route('contract.destroy', $hidden->id));
        $this->assertModelExists($hidden);
        $this->post(route('contract-comments.store', $hidden->id), ['comment' => 'x'])->assertNotFound();
        $this->post(route('contract-signatures.store', $hidden->id), ['signature_data' => $png, 'signature_type' => 'drawn'])->assertNotFound();

        $this->put(route('contract-comments.update', $bossComment->id), ['comment' => 'Changed']);
        $this->delete(route('contract-comments.destroy', $bossComment->id));
        $this->assertSame('Boss', $bossComment->refresh()->comment);
        $this->delete(route('contract-renewals.destroy', $bossRenewal->id));
        $this->assertModelExists($bossRenewal);

        // Own entries still work, and the owner may change everyone's.
        $this->post(route('contract-comments.store', $mine->id), ['comment' => 'Mine'])->assertSessionHas('success');
        $own = ContractComment::where('contract_id', $mine->id)->where('user_id', $staff->id)->firstOrFail();
        $this->put(route('contract-comments.update', $own->id), ['comment' => 'Mine 2'])->assertSessionHas('success');
        $this->signIn(User::findOrFail(self::COMPANY));
        $this->delete(route('contract-comments.destroy', $own->id))->assertSessionHas('success');
    }

    public function test_signature_must_be_a_picture_and_renewals_and_notes_work(): void
    {
        $contract = $this->contract();
        $this->post(route('contract-signatures.store', $contract->id), ['signature_type' => 'drawn', 'signature_data' => 'x" onerror="alert(1)'])->assertSessionHasErrors('signature_data');
        $this->post(route('contract-signatures.store', $contract->id), ['signature_type' => 'drawn', 'signature_data' => 'data:image/png;base64,' . base64_encode('picture-data')])->assertSessionHas('success');
        $this->assertSame(1, ContractSignature::where('contract_id', $contract->id)->count());

        $renewal = ['start_date' => '2027-01-01', 'end_date' => '2028-01-01', 'value' => 600, 'status' => 'pending', 'notes' => 'n'];
        $this->post(route('contract-renewals.store', $contract->id), $renewal)->assertSessionHas('success');
        $row = ContractRenewal::where('contract_id', $contract->id)->firstOrFail();
        $this->put(route('contract-renewals.update', $row->id), ['value' => 700] + $renewal)->assertSessionHas('success');
        $this->assertSame('700.00', $row->refresh()->value);
        $this->post(route('contract-notes.store', $contract->id), ['note' => 'Remember'])->assertSessionHas('success');
        $this->delete(route('contract-renewals.destroy', $row->id))->assertSessionHas('success');
    }

    public function test_attachments_come_from_own_media_and_settings_save_only_the_prefix(): void
    {
        $contract = $this->contract();
        $media = fn (int $company) => tap(uniqid('contract') . '.pdf', fn ($file) => \DB::table('media')->insert(['model_type' => User::class, 'model_id' => $company, 'uuid' => \Str::uuid(),
            'collection_name' => 'files', 'name' => 'Secret name', 'file_name' => $file, 'mime_type' => 'application/pdf', 'disk' => 'public', 'size' => 1, 'manipulations' => '[]',
            'custom_properties' => '[]', 'generated_conversions' => '[]', 'responsive_images' => '[]', 'creator_id' => $company, 'created_by' => $company]));
        $this->post(route('contract-attachments.store', $contract->id), ['media_paths' => [$media(self::OTHER_COMPANY)]])->assertSessionHas('error');
        $this->assertSame(0, ContractAttachment::where('contract_id', $contract->id)->count());
        $this->post(route('contract-attachments.store', $contract->id), ['media_paths' => ['/storage/media/' . $media(self::COMPANY)]])->assertSessionHas('success');
        $this->assertSame(1, ContractAttachment::where('contract_id', $contract->id)->count());

        $this->post(route('contract-settings.store'), ['settings' => ['contract_prefix' => 'CTX', 'contract_test_other' => 'x']])->assertSessionHas('success');
        $this->assertSame('CTX', company_setting('contract_prefix', self::COMPANY));
        $this->assertNull(\App\Models\Setting::where('key', 'contract_test_other')->first());
        \Workdo\Contract\Models\ContractUtility::defaultdata(self::COMPANY);
        $this->assertSame('CTX', company_setting('contract_prefix', self::COMPANY));
    }
}
