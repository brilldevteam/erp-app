<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\SuggestionBox\Models\Suggestion;
use Workdo\SuggestionBox\Models\SuggestionCategory;
use Workdo\SuggestionBox\Models\SuggestionStatusHistory;

/** Suggestion Box: anonymous stays anonymous, and nobody touches suggestions they may not see. */
class SuggestionBoxTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const OTHER_COMPANY = 664;
    private const STAFF = ['manage-suggestion-box', 'manage-suggestions', 'manage-own-suggestions', 'view-suggestions', 'create-suggestions', 'edit-suggestions', 'delete-suggestions', 'vote-suggestions'];

    protected function setUp(): void
    {
        parent::setUp();
        if (!Module_is_active('SuggestionBox', self::COMPANY)) {
            $this->markTestSkipped('Needs SuggestionBox active for company 4.');
        }
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function staff(array $permissions = self::STAFF): User
    {
        $user = User::forceCreate(['name' => 'Secret' . uniqid(), 'email' => 'suggest-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $user->givePermissionTo(Permission::whereIn('name', $permissions)->get());

        return $user;
    }

    private function category(int $company = self::COMPANY): SuggestionCategory
    {
        return SuggestionCategory::create(['name' => 'Test', 'color' => '#112233', 'is_active' => true, 'display_order' => 1, 'creator_id' => $company, 'created_by' => $company]);
    }

    private function suggestion(int $author, array $more = [], int $company = self::COMPANY): Suggestion
    {
        return Suggestion::create($more + ['title' => 'T' . uniqid(), 'description' => 'd', 'status' => 'new', 'is_anonymous' => false, 'user_id' => $author, 'creator_id' => $author, 'created_by' => $company]);
    }

    public function test_pages_open_and_need_permission(): void
    {
        $pages = ['suggestion-admin.index', 'suggestions.index', 'suggestions.my-suggestions', 'status-histories.index', 'suggestion-categories.index'];
        foreach ($pages as $page) {
            $this->get(route($page, ['sort' => 'no_such_column', 'direction' => 'x', 'date_range' => 'a - b', 'per_page' => 'x']))->assertOk();
        }
        $this->signIn($this->staff([]));
        foreach ($pages as $page) {
            $this->from('/dashboard')->get(route($page))->assertRedirect();
        }
        $this->signIn($this->staff());
        $this->from('/dashboard')->get(route('suggestion-admin.index'))->assertRedirect();
    }

    public function test_anonymous_author_never_reaches_the_browser(): void
    {
        $author = $this->staff();
        $hidden = $this->suggestion($author->id, ['is_anonymous' => true, 'status' => 'accepted']);

        $this->signIn($author);
        $this->get(route('suggestions.show', $hidden))->assertOk();
        $this->assertSame(0, $hidden->refresh()->views_count);

        $this->signIn(User::findOrFail(self::COMPANY));
        foreach ([route('suggestions.index'), route('suggestion-admin.index'), route('suggestions.show', $hidden)] as $url) {
            $response = $this->get($url)->assertOk()->assertDontSee($author->name)->assertDontSee($author->email);
            $response->assertInertia(function (AssertableInertia $page) use ($hidden) {
                $props = $page->toArray()['props'];
                $row = $props['suggestion'] ?? collect($props['suggestions']['data'])->firstWhere('id', $hidden->id);
                $this->assertNotNull($row);
                foreach (['user', 'user_id', 'creator_id'] as $key) {
                    $this->assertArrayNotHasKey($key, $row);
                }
            });
        }

        $open = $this->suggestion($author->id, ['status' => 'accepted']);
        $this->get(route('suggestions.show', $open))->assertOk()->assertSee($author->name)->assertDontSee($author->email);
    }

    public function test_staff_see_and_delete_only_what_they_may(): void
    {
        $me = $this->staff();
        $new = $this->suggestion($this->staff()->id);
        $accepted = $this->suggestion($this->staff()->id, ['status' => 'accepted']);
        $mineNew = $this->suggestion($me->id);
        $mineDone = $this->suggestion($me->id, ['status' => 'accepted']);

        $this->signIn($me);
        $this->get(route('suggestions.show', $new))->assertRedirect();
        $this->get(route('suggestions.show', $accepted))->assertOk();
        $this->get(route('suggestions.index'))->assertOk()->assertDontSee($new->title)->assertSee($mineNew->title);

        foreach ([$new, $accepted, $mineDone, $mineNew] as $one) {
            $this->delete(route('suggestions.destroy', $one));
        }
        $this->assertSame([$new->id, $accepted->id, $mineDone->id], Suggestion::whereIn('id', [$new->id, $accepted->id, $mineDone->id, $mineNew->id])->orderBy('id')->pluck('id')->all());

        $this->put(route('suggestions.update', $new), ['title' => 'x', 'description' => 'x', 'category_id' => $this->category()->id]);
        $this->assertNotSame('x', $new->refresh()->title);
    }

    public function test_votes(): void
    {
        $me = $this->staff();
        $accepted = $this->suggestion($this->staff()->id, ['status' => 'accepted']);
        $hidden = $this->suggestion($this->staff()->id);
        $mine = $this->suggestion($me->id);
        $other = $this->suggestion(self::OTHER_COMPANY, ['status' => 'accepted'], self::OTHER_COMPANY);

        $this->signIn($me);
        $this->post(route('suggestions.vote', $accepted));
        $this->assertSame(1, $accepted->refresh()->votes_count);
        $this->post(route('suggestions.vote', $accepted));
        $this->assertSame(0, $accepted->refresh()->votes_count);

        $this->post(route('suggestions.vote', $hidden));
        $this->post(route('suggestions.vote', $mine));
        $this->post(route('suggestions.vote', $other))->assertNotFound();
        $this->assertSame(0, $hidden->refresh()->votes_count + $mine->refresh()->votes_count + $other->refresh()->votes_count);
    }

    public function test_admin_responds_up_to_complete(): void
    {
        $one = $this->suggestion($this->staff()->id);
        $this->post(route('suggestion-admin.respond', $one), ['status' => 'complete', 'admin_response' => 'Done'])->assertSessionHasNoErrors();
        $this->assertSame('complete', $one->refresh()->status);
        $this->post(route('suggestion-admin.respond', $one), ['status' => 'accepted'])->assertSessionHasNoErrors();
        $this->assertSame(2, SuggestionStatusHistory::where('suggestion_id', $one->id)->count());

        $this->signIn($this->staff());
        $this->post(route('suggestion-admin.respond', $one), ['status' => 'rejected']);
        $this->assertSame('accepted', $one->refresh()->status);
    }

    public function test_other_company_is_not_reachable(): void
    {
        $category = $this->category(self::OTHER_COMPANY);
        $one = $this->suggestion(self::OTHER_COMPANY, ['status' => 'accepted'], self::OTHER_COMPANY);
        $history = SuggestionStatusHistory::create(['suggestion_id' => $one->id, 'old_status' => 'new', 'new_status' => 'accepted', 'creator_id' => self::OTHER_COMPANY, 'created_by' => self::OTHER_COMPANY]);

        $this->get(route('suggestions.show', $one))->assertNotFound();
        $this->delete(route('suggestions.destroy', $one))->assertNotFound();
        $this->post(route('suggestion-admin.respond', $one), ['status' => 'rejected'])->assertNotFound();
        $this->delete(route('suggestion-categories.destroy', $category))->assertNotFound();
        $this->delete(route('status-histories.destroy', $history))->assertNotFound();
        $this->post(route('suggestions.store'), ['title' => 'x', 'description' => 'x', 'category_id' => $category->id])->assertSessionHasErrors('category_id');
    }

    public function test_categories_and_creating(): void
    {
        $category = $this->category();
        $this->post(route('suggestion-categories.store'), ['name' => 'x', 'color' => 'red;x:y', 'display_order' => 1])->assertSessionHasErrors('color');
        $this->post(route('suggestion-categories.store'), ['name' => 'No text', 'color' => '#aabbcc', 'display_order' => 1])->assertSessionHasNoErrors();

        // Only the own category without "manage any".
        $this->signIn($this->staff(['manage-suggestion-categories', 'manage-own-suggestion-categories', 'edit-suggestion-categories', 'delete-suggestion-categories']));
        $this->put(route('suggestion-categories.update', $category), ['name' => 'Changed', 'color' => '#aabbcc', 'display_order' => 1]);
        $this->delete(route('suggestion-categories.destroy', $category));
        $this->assertSame('Test', $category->refresh()->name);

        $me = $this->staff();
        $this->signIn($me);
        $this->post(route('suggestions.store'), ['title' => 'Mine', 'description' => 'x', 'category_id' => $category->id])->assertSessionHasNoErrors();
        $this->assertTrue(Suggestion::where('user_id', $me->id)->where('title', 'Mine')->exists());
        $this->get(route('suggestions.my-suggestions'))->assertOk()->assertSee('Mine');
    }
}
