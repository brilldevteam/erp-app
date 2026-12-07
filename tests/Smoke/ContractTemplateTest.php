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
use Workdo\Contract\Models\ContractType;

/** Contract Template 5.2: templates keep our scope of work, and people reach only the templates they may see. */
class ContractTemplateTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const OTHER_COMPANY = 664;
    private const STAFF = ['manage-contract-templates', 'manage-own-contract-templates', 'view-contract-templates', 'create-contract-templates', 'edit-contract-templates',
        'delete-contract-templates', 'duplicate-contract-templates', 'preview-contract-templates', 'change-status-contract-templates', 'convert-template-to-contract', 'convert-contract-to-template'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function staff(array $permissions): User
    {
        $user = User::forceCreate(['name' => 'Template Staff', 'email' => 'template-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $user->givePermissionTo(Permission::whereIn('name', $permissions)->get());

        return $user;
    }

    private function type(int $company = self::COMPANY): ContractType
    {
        return ContractType::forceCreate(['name' => 'Type Test', 'is_active' => true, 'creator_id' => $company, 'created_by' => $company]);
    }

    private function template(array $extra = []): Contract
    {
        return Contract::forceCreate($extra + ['subject' => 'Template Test ' . uniqid(), 'scope_of_work' => 'Paint the wall', 'value' => 500, 'type_id' => $this->type()->id, 'source_type' => 'template',
            'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'draft', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
    }

    private function form(array $extra = []): array
    {
        return $extra + ['subject' => 'Form ' . uniqid(), 'value' => '1000', 'type_id' => $this->type()->id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'draft'];
    }

    private function comment(Contract $contract, int $user, string $text): ContractComment
    {
        return ContractComment::forceCreate(['contract_id' => $contract->id, 'comment' => $text, 'user_id' => $user, 'creator_id' => $user, 'created_by' => self::COMPANY]);
    }

    public function test_create_edit_status_pages_and_delete_work(): void
    {
        $form = $this->form(['value' => '', 'start_date' => '', 'end_date' => '']);
        $this->post(route('contract-templates.store'), $form)->assertSessionHasNoErrors()->assertSessionHas('success');
        $template = Contract::where('subject', $form['subject'])->firstOrFail();
        $this->assertSame('template', $template->source_type);

        $this->put(route('contract-templates.update', $template->id), $edit = $this->form())->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertDatabaseHas('contracts', ['id' => $template->id, 'subject' => $edit['subject'], 'start_date' => '2026-01-01']);
        $this->patch(route('contract-templates.update-status', $template->id), ['status' => 'active'])->assertSessionHas('success');
        $this->assertSame('active', $template->refresh()->status);

        $this->get(route('contract-templates.index', ['sort' => 'password', 'subject' => $edit['subject']]))->assertOk()
            ->assertInertia(fn ($page) => $page->where('templates.data.0.id', $template->id));
        $this->get(route('contract-templates.show', $template->id))->assertOk();
        $this->get(route('contract-templates.preview', $template->id))->assertOk();
        $this->get('/contract-templates/create')->assertNotFound();

        $this->delete(route('contract-templates.destroy', $template->id))->assertSessionHas('success');
        $this->assertDatabaseMissing('contracts', ['id' => $template->id]);
    }

    public function test_duplicate_and_both_converts_keep_the_scope_of_work(): void
    {
        $template = $this->template(['description' => 'Terms']);
        $this->comment($template, self::COMPANY, 'Keep me');

        $this->post(route('contract-templates.duplicate', $template->id), $copy = $this->form(['comments_duplicate' => true]))->assertSessionHasNoErrors();
        $copied = Contract::where('subject', $copy['subject'])->firstOrFail();
        $this->assertSame(['template', 'Paint the wall', 'Terms'], [$copied->source_type, $copied->scope_of_work, $copied->description]);
        $this->assertSame(['Keep me'], $copied->comments()->pluck('comment')->all());

        $this->post(route('contract-templates.convert-to-contract', $template->id), $made = $this->form(['status' => 'pending', 'user_id' => self::COMPANY]))->assertSessionHasNoErrors();
        $contract = Contract::where('subject', $made['subject'])->firstOrFail();
        $this->assertSame(['contract', 'Paint the wall'], [$contract->source_type, $contract->scope_of_work]);
        $this->assertNotEmpty($contract->contract_number);

        $this->post(route('contract-templates.convert-to-template', $contract->id), $back = $this->form())->assertSessionHasNoErrors();
        $this->assertDatabaseHas('contracts', ['subject' => $back['subject'], 'source_type' => 'template', 'scope_of_work' => 'Paint the wall']);
    }

    public function test_staff_reach_only_their_own_templates_and_the_owner_reaches_all(): void
    {
        $theirs = $this->template();
        $realContract = $this->template(['source_type' => 'contract', 'status' => 'pending']);
        $this->signIn($staff = $this->staff(self::STAFF));
        $own = $this->template(['creator_id' => $staff->id]);

        foreach ([$theirs, $realContract] as $hidden) {
            $this->get(route('contract-templates.show', $hidden->id))->assertRedirect();
            $this->get(route('contract-templates.preview', $hidden->id))->assertRedirect();
            $this->put(route('contract-templates.update', $hidden->id), $this->form(['subject' => 'Hacked']))->assertSessionHas('error');
            $this->patch(route('contract-templates.update-status', $hidden->id), ['status' => 'archived'])->assertSessionHas('error');
            $this->delete(route('contract-templates.destroy', $hidden->id))->assertSessionHas('error');
            $this->post(route('contract-templates.duplicate', $hidden->id), $this->form(['subject' => 'Hacked']))->assertSessionHas('error');
            $this->post(route('contract-templates.convert-to-contract', $hidden->id), $this->form(['subject' => 'Hacked', 'status' => 'pending', 'user_id' => $staff->id]))->assertSessionHas('error');
            $this->post(route('contract-templates.convert-to-template', $hidden->id), $this->form(['subject' => 'Hacked']))->assertSessionHas('error');
            $this->assertSame($hidden->status, $hidden->fresh()->status);
        }
        $this->assertDatabaseMissing('contracts', ['subject' => 'Hacked']);
        $this->get(route('contract-templates.show', $own->id))->assertOk();

        // The owner opens what staff made, but cannot change a real contract through the template page.
        $this->signIn(User::findOrFail(self::COMPANY));
        $this->get(route('contract-templates.show', $own->id))->assertOk();
        $this->put(route('contract-templates.update', $realContract->id), $this->form(['subject' => 'Hacked']))->assertSessionHas('error');
    }

    public function test_comments_notes_and_files_are_protected(): void
    {
        $template = $this->template();
        $realContract = $this->template(['source_type' => 'contract', 'status' => 'pending']);
        $ownerComment = $this->comment($template, self::COMPANY, 'Owner secret');
        $realComment = $this->comment($realContract, self::COMPANY, 'Real contract');

        $staff = $this->staff([...self::STAFF, 'manage-own-contract-template-comments', 'create-contract-template-comments', 'edit-contract-template-comments', 'delete-contract-template-comments',
            'create-contract-template-notes', 'create-contract-template-attachments']);
        $this->signIn($staff);
        $this->post(route('contract-template-comments.store', $template->id), ['comment' => 'No'])->assertSessionHas('error');
        $this->post(route('contract-template-notes.store', $template->id), ['note' => 'No'])->assertSessionHas('error');
        $this->put(route('contract-template-comments.update', $ownerComment->id), ['comment' => 'No'])->assertSessionHas('error');

        $template->update(['user_id' => $staff->id]);
        $this->put(route('contract-template-comments.update', $ownerComment->id), ['comment' => 'No'])->assertSessionHas('error');
        $this->delete(route('contract-template-comments.destroy', $ownerComment->id))->assertSessionHas('error');
        $this->post(route('contract-template-comments.store', $template->id), ['comment' => 'Mine'])->assertSessionHas('success');
        $this->post(route('contract-template-notes.store', $template->id), ['note' => 'Mine'])->assertSessionHas('success');
        $mine = ContractComment::where('contract_id', $template->id)->where('user_id', $staff->id)->firstOrFail();
        $this->put(route('contract-template-comments.update', $mine->id), ['comment' => 'Mine too'])->assertSessionHas('success');
        $this->post(route('contract-template-attachments.store', $template->id), ['media_paths' => ['not-our-file.pdf']])->assertSessionHas('error');
        $this->assertSame(0, ContractAttachment::where('contract_id', $template->id)->count());

        // A copy takes only the comments this person can see.
        $this->post(route('contract-templates.duplicate', $template->id), $copy = $this->form(['comments_duplicate' => true]))->assertSessionHasNoErrors();
        $this->assertSame(['Mine too'], Contract::where('subject', $copy['subject'])->firstOrFail()->comments()->pluck('comment')->all());

        $this->signIn(User::findOrFail(self::COMPANY));
        $this->put(route('contract-template-comments.update', $realComment->id), ['comment' => 'No'])->assertSessionHas('error');
        $this->put(route('contract-template-comments.update', $ownerComment->id), ['comment' => str_repeat('x', 1001)])->assertSessionHasErrors('comment');
        $shown = $this->get(route('contract-templates.show', $template->id))->assertOk()->inertiaProps('template');
        $this->assertSame(['id', 'name', 'avatar'], array_keys($shown['comments'][0]['user']));
    }

    public function test_other_companies_data_is_refused(): void
    {
        $type = $this->type(self::OTHER_COMPANY);
        $foreign = $this->template(['creator_id' => self::OTHER_COMPANY, 'created_by' => self::OTHER_COMPANY, 'type_id' => $type->id]);
        $this->get(route('contract-templates.show', $foreign->id))->assertNotFound();
        $this->put(route('contract-templates.update', $foreign->id), $this->form())->assertNotFound();
        $this->post(route('contract-templates.store'), $this->form(['type_id' => $type->id]))->assertSessionHasErrors('type_id');
        $this->post(route('contract-templates.store'), $this->form(['value' => '999999999999']))->assertSessionHasErrors('value');
        $this->post(route('contract-templates.convert-to-contract', $this->template()->id), $this->form(['status' => 'pending', 'user_id' => self::OTHER_COMPANY]))->assertSessionHasErrors('user_id');
    }
}
