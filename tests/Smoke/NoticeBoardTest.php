<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\NoticeBoard\Events\CriticalNoticePublished;
use Workdo\NoticeBoard\Models\Notice;
use Workdo\NoticeBoard\Models\NoticeComment;
use Workdo\NoticeBoard\Models\NoticeRead;

/** Notice Board: a notice reaches only its audience inside the company, and only its managers can change it. */
class NoticeBoardTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const OTHER_COMPANY = 664;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Module_is_active('NoticeBoard', self::COMPANY)) {
            $this->markTestSkipped('Needs NoticeBoard active for company 4.');
        }
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function user(array $permissions, string $type = 'staff'): User
    {
        $user = User::forceCreate(['name' => 'Notice ' . $type, 'email' => 'notice-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => $type,
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $user->givePermissionTo(Permission::whereIn('name', $permissions)->get());

        return $user;
    }

    private function form(array $extra = []): array
    {
        return $extra + ['title' => 'N ' . uniqid(), 'description' => '<p>Text</p>', 'attachments' => [], 'start_date' => today()->toDateString(), 'expiry_date' => '', 'priority' => 'critical',
            'require_acknowledgment' => true, 'target_type' => 'all', 'target_ids' => [], 'allow_comments' => true];
    }

    private function notice(array $extra = []): Notice
    {
        $this->post(route('notice-board.notices.store'), $form = $this->form($extra))->assertSessionHasNoErrors()->assertSessionHas('success');

        return Notice::where('title', $form['title'])->firstOrFail();
    }

    private function published(array $extra = []): Notice
    {
        $notice = $this->notice($extra);
        $this->patch(route('notice-board.notices.publish', $notice->id))->assertSessionHas('success');

        return $notice->fresh();
    }

    public function test_a_notice_is_made_published_read_and_acknowledged(): void
    {
        $notice = $this->notice();
        $staff = $this->user(['manage-notice-board']);
        $this->put(route('notice-board.notices.update', $notice->id), $this->form(['title' => 'Changed']))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->get(route('notice-board.board'))->assertOk()->assertInertia(fn ($page) => $page->where('draftNotices.0.start_date', today()->toDateString()));

        $this->signIn($staff);
        $this->get(route('notice-board.notices.show', $notice->id))->assertRedirect();
        $this->assertSame([], $this->getJson(route('notice-board.critical-alerts'))->assertOk()->json());

        $this->signIn(User::findOrFail(self::COMPANY));
        $this->patch(route('notice-board.notices.publish', $notice->id))->assertSessionHas('success');
        // A published notice: the text can be corrected, the audience and priority stay as published.
        $priority = $notice->fresh()->priority;
        $this->put(route('notice-board.notices.update', $notice->id), $this->form(['title' => 'Typo fixed', 'priority' => $priority === 'normal' ? 'urgent' : 'normal']))->assertSessionHas('success');
        $this->assertSame('Typo fixed', $notice->fresh()->title);
        $this->assertSame($priority, $notice->fresh()->priority);
        $this->assertSame('published', $notice->fresh()->status);

        $this->signIn($staff);
        $alerts = $this->getJson(route('notice-board.critical-alerts'))->json();
        $this->assertSame([$notice->id], array_column($alerts, 'id'));
        $this->get(route('notice-board.notices.show', $notice->id))->assertOk()->assertInertia(fn ($page) => $page->where('readStats', null)->missing('notice.target_ids')->missing('notice.creator.email'));
        $this->patchJson(route('notice-board.acknowledge', $notice->id))->assertOk();
        $this->assertNotNull(NoticeRead::where(['notice_id' => $notice->id, 'user_id' => $staff->id])->value('acknowledged_at'));

        $this->signIn(User::findOrFail(self::COMPANY));
        $this->get(route('notice-board.notices.show', $notice->id))->assertOk()->assertInertia(fn ($page) => $page->where('readStats.read.0.user.id', $staff->id));

        // Editing the text keeps the acknowledgement; a published notice cannot be deleted.
        $this->put(route('notice-board.notices.update', $notice->id), $this->form(['title' => 'Typo fixed again']))->assertSessionHas('success');
        $this->assertNotNull(NoticeRead::where(['notice_id' => $notice->id, 'user_id' => $staff->id])->value('acknowledged_at'));
        $this->delete(route('notice-board.notices.destroy', $notice->id))->assertSessionHas('error');
        $this->assertNotNull($notice->fresh());

        $this->patch(route('notice-board.notices.deactivate', $notice->id))->assertSessionHas('success');
        $this->put(route('notice-board.notices.update', $notice->id), $this->form(['title' => 'Too late']))->assertSessionHas('error');
        $this->assertSame('Typo fixed again', $notice->fresh()->title);
        $this->assertSame(1, NoticeRead::where('notice_id', $notice->id)->whereNotNull('acknowledged_at')->count());
        $this->signIn($staff);
        $this->get(route('notice-board.notices.show', $notice->id))->assertRedirect();
    }

    public function test_only_the_audience_sees_a_notice(): void
    {
        $chosen = $this->user(['manage-notice-board']);
        $other = $this->user(['manage-notice-board']);
        $client = $this->user([], 'client');
        $forAll = $this->published();
        $forOne = $this->published(['target_type' => 'specific_users', 'target_ids' => [$chosen->id]]);

        $this->signIn($chosen);
        $this->get(route('notice-board.notices.show', $forOne->id))->assertOk();

        $this->signIn($other);
        $this->get(route('notice-board.notices.show', $forAll->id))->assertOk();
        $this->get(route('notice-board.notices.show', $forOne->id))->assertRedirect();
        $this->patchJson(route('notice-board.acknowledge', $forOne->id))->assertNotFound();
        $this->patchJson(route('notice-board.mark-read', $forOne->id))->assertNotFound();
        $this->post(route('notice-board.notices.comments.store', $forOne->id), ['comment' => 'x'])->assertNotFound();

        // A client gets no staff notices, not even those for "all".
        $this->signIn($client);
        $this->assertSame([], $this->getJson(route('notice-board.critical-alerts'))->json());
        $this->get(route('notice-board.notices.show', $forAll->id))->assertRedirect();
        $this->patchJson(route('notice-board.mark-read', $forAll->id))->assertNotFound();
    }

    public function test_audience_and_files_must_belong_to_the_company(): void
    {
        $store = route('notice-board.notices.store');
        $foreign = User::where('created_by', self::OTHER_COMPANY)->value('id');
        $client = $this->user([], 'client');
        foreach ([$foreign, $client->id] as $id) {
            $this->post($store, $this->form(['target_type' => 'specific_users', 'target_ids' => [$id]]))->assertSessionHasErrors('target_ids.0');
        }
        $this->post($store, $this->form(['target_type' => 'role', 'target_ids' => [\DB::table('roles')->where('created_by', self::OTHER_COMPANY)->value('id')]]))->assertSessionHasErrors('target_ids.0');
        $this->post($store, $this->form(['target_type' => 'department', 'target_ids' => [0]]))->assertSessionHasErrors('target_ids.0');
        $this->post($store, $this->form(['target_type' => 'role']))->assertSessionHasErrors('target_ids');
        $this->post($store, $this->form(['attachments' => ['https://example.test/evil.png']]))->assertSessionHasErrors('attachments.0');
        $files = \DB::table('media');
        if ($own = (clone $files)->where('created_by', self::COMPANY)->value('file_name')) {
            $this->notice(['attachments' => [$own]]);
        }
        if ($other = (clone $files)->where('created_by', self::OTHER_COMPANY)->value('file_name')) {
            $this->post($store, $this->form(['attachments' => [$other]]))->assertSessionHasErrors('attachments.0');
        }
        $this->notice(['target_type' => 'role', 'target_ids' => [\DB::table('roles')->where('created_by', self::COMPANY)->value('id')]]);

        $notice = Notice::forceCreate(['title' => 'Other', 'start_date' => today(), 'status' => 'published', 'priority' => 'critical', 'creator_id' => self::OTHER_COMPANY, 'created_by' => self::OTHER_COMPANY]);
        $this->get(route('notice-board.notices.show', $notice->id))->assertNotFound();
        $this->delete(route('notice-board.notices.destroy', $notice->id))->assertNotFound();
        $this->assertNotContains($notice->id, array_column($this->getJson(route('notice-board.critical-alerts'))->json(), 'id'));
    }

    public function test_own_permissions_cover_only_own_notices(): void
    {
        $notice = $this->notice();
        $this->signIn($staff = $this->user(['manage-notice-board', 'manage-notices', 'manage-own-notices', 'create-notices', 'edit-notices', 'delete-notices', 'pin-unpin-notices', 'manage-notice-status']));
        $this->put(route('notice-board.notices.update', $notice->id), $this->form(['title' => 'Taken']))->assertSessionHas('error');
        $this->patch(route('notice-board.notices.publish', $notice->id))->assertSessionHas('error');
        $this->patch(route('notice-board.notices.toggle-pin', $notice->id))->assertSessionHas('error');
        $this->delete(route('notice-board.notices.destroy', $notice->id))->assertSessionHas('error');
        $this->assertSame(['draft', false], [$notice->fresh()->status, $notice->fresh()->is_pinned]);

        $own = $this->published();
        $this->assertSame($staff->id, (int) $own->creator_id);
        $this->get(route('notice-board.notices.index', ['sort' => 'no_such_column', 'direction' => 'sideways']))->assertOk()->assertInertia(fn ($page) => $page->has('notices.data', 1));
    }

    public function test_comments_stay_with_their_notice_and_writer(): void
    {
        $notice = $this->published();
        $second = $this->published();
        $writer = $this->user(['manage-notice-board', 'delete-own-notices-comments']);
        $reader = $this->user(['manage-notice-board', 'delete-own-notices-comments', 'reply-notices-comments']);

        $this->signIn($writer);
        $this->post(route('notice-board.notices.comments.store', $notice->id), ['comment' => 'Hello'])->assertSessionHas('success');
        $comment = NoticeComment::where('notice_id', $notice->id)->firstOrFail();

        $this->signIn($reader);
        $this->post(route('notice-board.notices.comments.reply', [$notice->id, $comment->id]), ['comment' => 'x'])->assertNotFound();
        $this->delete(route('notice-board.notices.comments.destroy', [$notice->id, $comment->id]))->assertNotFound();

        $this->signIn(User::findOrFail(self::COMPANY));
        $this->post(route('notice-board.notices.comments.reply', [$second->id, $comment->id]), ['comment' => 'x'])->assertNotFound();
        $this->post(route('notice-board.notices.comments.reply', [$notice->id, $comment->id]), ['comment' => 'Reply'])->assertSessionHas('success');

        $this->signIn($writer);
        $this->get(route('notice-board.notices.show', $notice->id))->assertInertia(fn ($page) => $page->has('comments', 1)->has('comments.0.replies', 1));
        $this->delete(route('notice-board.notices.comments.destroy', [$notice->id, $comment->id]))->assertSessionHas('success');
        $this->assertSame(0, NoticeComment::where('notice_id', $notice->id)->count());
    }

    public function test_the_public_realtime_channel_carries_no_content(): void
    {
        $this->assertSame(['id'], array_keys((new CriticalNoticePublished($this->notice(), [1]))->broadcastWith()));
    }
}
