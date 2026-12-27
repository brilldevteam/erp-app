<?php

namespace Tests\Smoke;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\HrAdvanced\Models\HrPushSubscription;
use Workdo\HrAdvanced\Models\HrSetting;
use Workdo\HrAdvanced\Services\Notifications\EmailDelivery;
use Workdo\HrAdvanced\Services\Notifications\NotificationSettings;
use Workdo\HrAdvanced\Services\Notifications\PushDelivery;
use Workdo\HrAdvanced\Services\Notifications\PushKeys;

require_once __DIR__ . '/HrAdvancedExitTestHelpers.php';

/** HR Advanced: push notifications (off by default, per company keys, only known push services, per user devices, never breaks the alert). Scratch database only. */
class HrAdvancedPushTest extends TestCase
{
    use DatabaseTransactions;
    use HrAdvancedExitTestHelpers { setUp as private exitSetUp; }

    private array $sent = [];

    protected function setUp(): void
    {
        $this->exitSetUp();
        if (!\Illuminate\Support\Facades\Schema::hasTable('hra_push_subscriptions')) {
            $this->markTestSkipped('Run the HrAdvanced migration 2026_12_30_000001 first (scratch database).');
        }
        $this->sent = [];
        PushDelivery::$sender = function (HrPushSubscription $device, string $json) {
            $this->sent[] = ['device' => $device->id, 'user' => $device->user_id, 'payload' => json_decode($json, true)];

            return ['ok' => true];
        };
    }

    protected function tearDown(): void
    {
        PushDelivery::$sender = null;
        parent::tearDown();
    }

    private function pushOn(?\App\Models\User $company = null, array $off = []): void
    {
        $settings = [NotificationSettings::PUSH_MASTER => true];
        foreach ($off as $key) {
            $settings[$key] = false;
        }
        NotificationSettings::save(($company ?? $this->company)->id, $settings);
    }

    private function body(string $suffix = 'a'): array
    {
        return ['endpoint' => 'https://fcm.googleapis.com/fcm/send/device-' . $suffix . '-' . uniqid(), 'keys' => ['p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM', 'auth' => 'tBHItJI5svbpez7KI4CCXg']];
    }

    private function member(array $extra = []): \App\Models\User
    {
        $user = $this->staff($this->company, ['view-hra-documents']);
        if ($extra) {
            DB::table('users')->where('id', $user->id)->update($extra);
        }

        return $user->fresh();
    }

    public function test_push_is_off_by_default_and_the_key_pair_is_made_once_per_company_and_kept_secret(): void
    {
        $this->assertFalse(NotificationSettings::pushEnabled($this->company->id));
        $this->signIn($this->member());
        $this->getJson(route('hra.push.config'))->assertOk()->assertJson(['enabled' => false, 'public_key' => null, 'devices' => 0]);
        $this->assertNull(HrSetting::get($this->company->id, PushKeys::KEY), 'no key is made while push is off');

        $this->pushOn();
        $first = $this->getJson(route('hra.push.config'))->assertOk()->json();
        $this->assertTrue($first['enabled']);
        $this->assertGreaterThan(60, strlen((string) $first['public_key']));
        $this->assertSame($first['public_key'], $this->getJson(route('hra.push.config'))->json('public_key'), 'the pair is stable');
        $stored = (string) HrSetting::get($this->company->id, PushKeys::KEY);
        $this->assertStringContainsString($first['public_key'], $stored);
        $private = PushKeys::forCompany($this->company->id)['private'];
        $this->assertStringNotContainsString($private, $stored, 'the private key is encrypted in the database');
        $this->assertNotSame($first['public_key'], PushKeys::forCompany($this->other->id)['public'], 'each company has its own pair');
    }

    public function test_only_known_push_services_are_accepted(): void
    {
        foreach ([
            'https://fcm.googleapis.com/fcm/send/abc', 'https://updates.push.services.mozilla.com/wpush/v2/abc', 'https://web.push.apple.com/abc',
            'https://wns2-par02p.notify.windows.com/w/?token=abc', 'https://fcm.googleapis.com:443/fcm/send/abc',
        ] as $ok) {
            $this->assertTrue(PushDelivery::endpointAllowed($ok), $ok);
        }
        foreach ([
            'http://fcm.googleapis.com/fcm/send/abc', 'https://localhost/x', 'https://127.0.0.1/x', 'https://169.254.169.254/latest/meta-data', 'https://evil.example.com/x',
            'https://fcm.googleapis.com.evil.example.com/x', 'https://evilfcm.googleapis.com.example.org/x', 'https://notfcm.googleapis.com@evil.example.com/x',
            'https://user:pass@fcm.googleapis.com/x', 'https://fcm.googleapis.com:8443/x', 'ftp://fcm.googleapis.com/x', 'not a url', '',
            'https://fcm.googleapis.com/' . str_repeat('a', 1600),
        ] as $bad) {
            $this->assertFalse(PushDelivery::endpointAllowed($bad), $bad);
        }
    }

    public function test_subscribe_validates_stores_the_endpoint_encrypted_and_updates_the_same_browser(): void
    {
        $user = $this->member();
        $this->signIn($user);
        $this->postJson(route('hra.push.subscribe'), $this->body())->assertStatus(422);
        $this->pushOn();

        $this->postJson(route('hra.push.subscribe'), ['endpoint' => 'https://evil.example.com/x'] + $this->body())->assertStatus(422);
        $this->postJson(route('hra.push.subscribe'), ['keys' => ['p256dh' => 'bad key!', 'auth' => 'x']] + $this->body())->assertStatus(422);
        $this->postJson(route('hra.push.subscribe'), [])->assertStatus(422);
        $this->assertSame(0, HrPushSubscription::forCompany($this->company->id)->count());

        $body = $this->body();
        $this->postJson(route('hra.push.subscribe'), $body)->assertOk()->assertJson(['ok' => true, 'devices' => 1]);
        $this->postJson(route('hra.push.subscribe'), $body)->assertOk()->assertJson(['devices' => 1]);
        $row = HrPushSubscription::forCompany($this->company->id)->firstOrFail();
        $this->assertSame($user->id, $row->user_id);
        $this->assertSame($body['endpoint'], $row->endpoint);
        $this->assertStringNotContainsString('fcm.googleapis.com', (string) DB::table('hra_push_subscriptions')->where('id', $row->id)->value('endpoint'), 'the address is encrypted at rest');
        $this->assertSame(hash('sha256', $body['endpoint']), $row->endpoint_hash);

        // a different user signing in on the same browser takes the device over
        $second = $this->member();
        $this->signIn($second);
        $this->postJson(route('hra.push.subscribe'), $body)->assertOk();
        $this->assertSame(1, HrPushSubscription::forCompany($this->company->id)->count());
        $this->assertSame($second->id, HrPushSubscription::forCompany($this->company->id)->firstOrFail()->user_id);
    }

    public function test_a_user_keeps_at_most_ten_devices_and_can_only_remove_their_own(): void
    {
        $this->pushOn();
        $user = $this->member();
        $this->signIn($user);
        for ($i = 0; $i < 12; $i++) {
            $this->postJson(route('hra.push.subscribe'), $this->body((string) $i))->assertOk();
        }
        $this->assertSame(10, HrPushSubscription::forCompany($this->company->id)->where('user_id', $user->id)->count());

        $mine = HrPushSubscription::forCompany($this->company->id)->where('user_id', $user->id)->first();
        $other = $this->member();
        $this->signIn($other);
        $this->deleteJson(route('hra.push.unsubscribe'), ['endpoint' => $mine->endpoint])->assertOk();
        $this->assertTrue(HrPushSubscription::whereKey($mine->id)->exists(), 'another user cannot remove my device');
        $this->signIn($user);
        $this->deleteJson(route('hra.push.unsubscribe'), ['endpoint' => $mine->endpoint])->assertOk()->assertJson(['devices' => 9]);
        $this->assertFalse(HrPushSubscription::whereKey($mine->id)->exists());
    }

    public function test_an_alert_is_pushed_to_the_users_devices_in_their_language_only_when_push_and_the_kind_are_on(): void
    {
        $user = $this->member(['lang' => 'ar']);
        $english = $this->member(['lang' => 'en']);
        foreach ([$user, $english] as $u) {
            HrPushSubscription::createForCompany($this->company->id, ['user_id' => $u->id, 'endpoint_hash' => hash('sha256', 'e' . $u->id), 'endpoint' => 'https://fcm.googleapis.com/fcm/send/' . $u->id, 'p256dh' => 'p', 'auth' => 'a'], $this->company->id);
        }
        $emp = $this->emp();
        $facts = ['employee_id' => $emp->id, 'detail_en' => 'Residence permit - 2027-01-10', 'detail_ar' => 'رخصة الإقامة - 2027-01-10', 'link' => 'https://evil.example.org/steal?x=1'];

        EmailDelivery::notify($this->company->id, 'document_expiry', $user->id, $facts);
        $this->assertSame([], $this->sent, 'push is off until HR switches it on');

        $this->pushOn(null, ['email_document_expiry']);
        EmailDelivery::notify($this->company->id, 'document_expiry', $user->id, $facts);
        $this->assertSame([], $this->sent, 'the kind switch is off');

        $this->pushOn();
        NotificationSettings::save($this->company->id, ['email_document_expiry' => true]);
        $this->assertFalse(EmailDelivery::notify($this->company->id, 'document_expiry', $user->id, $facts), 'e-mail stays off: its own switch');
        $this->assertCount(1, $this->sent);
        $payload = $this->sent[0]['payload'];
        $this->assertSame($user->id, $this->sent[0]['user']);
        $this->assertSame('مستند على وشك الانتهاء', $payload['title']);
        $this->assertSame('rtl', $payload['dir']);
        $this->assertStringContainsString('رخصة الإقامة', $payload['body']);
        $this->assertStringStartsWith('/hr-advanced/alerts', $payload['url'], 'a link to another site is never put in a notification');

        $this->sent = [];
        EmailDelivery::notify($this->company->id, 'document_expiry', $english->id, array_merge($facts, ['link' => route('hra.leave.index')]));
        $this->assertSame('A document is about to expire', $this->sent[0]['payload']['title']);
        $this->assertSame('ltr', $this->sent[0]['payload']['dir']);
        $this->assertStringStartsWith('/hr-advanced/leave', $this->sent[0]['payload']['url']);
        foreach (['salary', 'passport', 'QID', 'loan'] as $secret) {
            $this->assertStringNotContainsStringIgnoringCase($secret, json_encode($this->sent[0]['payload']));
        }

        // unknown kind, unknown user and a user of another company get nothing
        $this->sent = [];
        EmailDelivery::notify($this->company->id, 'no_such_kind', $user->id, $facts);
        EmailDelivery::notify($this->company->id, 'document_expiry', 99999999, $facts);
        EmailDelivery::notify($this->other->id, 'document_expiry', $user->id, $facts);
        $this->assertSame([], $this->sent);
    }

    public function test_dead_devices_are_removed_and_a_failing_sender_never_breaks_the_alert(): void
    {
        $this->pushOn();
        $user = $this->member();
        $make = fn (string $tag) => HrPushSubscription::createForCompany($this->company->id, ['user_id' => $user->id, 'endpoint_hash' => hash('sha256', $tag), 'endpoint' => 'https://fcm.googleapis.com/fcm/send/' . $tag, 'p256dh' => 'p', 'auth' => 'a'], $this->company->id);
        $gone = $make('gone');
        $flaky = $make('flaky');
        $good = $make('good');
        PushDelivery::$sender = fn (HrPushSubscription $d) => match ($d->id) {
            $gone->id => ['ok' => false, 'expired' => true],
            $flaky->id => ['ok' => false],
            default => ['ok' => true],
        };

        $this->assertSame(1, PushDelivery::notify($this->company->id, 'approval_waiting', $user->id));
        $this->assertFalse(HrPushSubscription::whereKey($gone->id)->exists(), 'an expired device is removed at once');
        $this->assertSame(1, $flaky->fresh()->failures);
        $this->assertNotNull($good->fresh()->last_success_at);
        for ($i = 0; $i < PushDelivery::MAX_FAILURES; $i++) {
            PushDelivery::notify($this->company->id, 'approval_waiting', $user->id);
        }
        $this->assertFalse(HrPushSubscription::whereKey($flaky->id)->exists(), 'a device that keeps failing is dropped');
        $this->assertTrue(HrPushSubscription::whereKey($good->id)->exists());

        PushDelivery::$sender = fn () => throw new \RuntimeException('push service down');
        $this->assertSame(0, PushDelivery::notify($this->company->id, 'approval_waiting', $user->id));
        $this->assertFalse(EmailDelivery::notify($this->company->id, 'approval_waiting', $user->id), 'the alert call itself never throws');
    }

    public function test_the_test_push_goes_to_my_devices_only(): void
    {
        $user = $this->member();
        $this->signIn($user);
        $this->postJson(route('hra.push.test'))->assertOk()->assertJson(['status' => 'not_configured']);
        $this->pushOn();
        $this->postJson(route('hra.push.test'))->assertOk()->assertJson(['status' => 'no_device']);
        HrPushSubscription::createForCompany($this->company->id, ['user_id' => $user->id, 'endpoint_hash' => hash('sha256', 'm'), 'endpoint' => 'https://fcm.googleapis.com/fcm/send/m', 'p256dh' => 'p', 'auth' => 'a'], $this->company->id);
        $someone = $this->member();
        HrPushSubscription::createForCompany($this->company->id, ['user_id' => $someone->id, 'endpoint_hash' => hash('sha256', 's'), 'endpoint' => 'https://fcm.googleapis.com/fcm/send/s', 'p256dh' => 'p', 'auth' => 'a'], $this->company->id);
        $this->postJson(route('hra.push.test'))->assertOk()->assertJson(['status' => 'sent']);
        $this->assertCount(1, $this->sent);
        $this->assertSame($user->id, $this->sent[0]['user']);
    }

    public function test_settings_page_saves_the_push_switch_and_the_worker_script_is_public(): void
    {
        $this->signIn($this->company);
        $this->get(route('hra.notification-settings.index'))->assertOk();
        $this->put(route('hra.notification-settings.update'), ['push_enabled' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(NotificationSettings::pushEnabled($this->company->id));
        $this->assertFalse(NotificationSettings::emailEnabled($this->company->id), 'e-mail has its own switch');

        auth()->logout();
        $res = $this->get(route('hra.push.worker'));
        $res->assertOk();
        $this->assertStringContainsString('application/javascript', (string) $res->headers->get('Content-Type'));
        $this->assertSame('/hr-advanced/', $res->headers->get('Service-Worker-Allowed'));
        $this->assertStringContainsString("addEventListener('push'", $res->getContent());
        $this->assertStringContainsString('wanted.origin === self.location.origin', $res->getContent(), 'the worker opens same-site links only');
    }

    public function test_the_real_sender_can_be_built_with_the_installed_library(): void
    {
        $keys = PushKeys::forCompany($this->company->id);
        $this->assertNotNull($keys);
        $m = new \ReflectionMethod(PushDelivery::class, 'makeWebPush');
        $this->assertInstanceOf(\Minishlink\WebPush\WebPush::class, $m->invoke(null, $keys));
    }
}
