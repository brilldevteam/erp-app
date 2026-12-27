<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Deferred 2nd-audit security items fixed in phase 2:
 * - security headers on web responses (frame protection only when signed in, HSTS only over HTTPS);
 * - security:check reports whether the session cookie is HTTPS-only;
 * - a Stripe plan order that is already paid is never activated again from a replayed return link.
 */
class SecurityHardeningTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;

    private function login(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    public function test_guest_page_has_basic_headers_but_stays_frameable(): void
    {
        $response = $this->get('/login');

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy');
        $response->assertHeaderMissing('X-Frame-Options');
        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_signed_in_page_cannot_be_framed_and_https_gets_hsts(): void
    {
        $this->login(User::findOrFail(self::COMPANY));

        $plain = $this->get('/dashboard');
        $plain->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $plain->assertHeader('X-Content-Type-Options', 'nosniff');
        $plain->assertHeaderMissing('Strict-Transport-Security');

        $secure = $this->get('https://localhost/dashboard');
        $secure->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_security_check_reports_the_session_cookie_setting(): void
    {
        config(['session.secure' => false]);
        Artisan::call('security:check');
        $this->assertStringContainsString('SESSION_SECURE_COOKIE is not true', Artisan::output());

        config(['session.secure' => true]);
        Artisan::call('security:check');
        $this->assertStringContainsString('Session cookie is HTTPS-only', Artisan::output());
    }

    public function test_replayed_stripe_return_does_not_reactivate_a_paid_order(): void
    {
        $this->login(User::findOrFail(self::COMPANY));
        $orderId = 'SEC-'.strtoupper(uniqid());
        DB::table('orders')->insert(['order_id' => $orderId, 'name' => 'Security test', 'email' => 'security-test@example.invalid',
            'plan_name' => 'Test', 'price' => 10, 'currency' => 'USD', 'payment_type' => 'Stripe', 'payment_status' => 'succeeded',
            'receipt' => 'original-receipt', 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);

        $response = $this->get(route('payment.stripe.status', ['order_id' => $orderId, 'return_type' => 'success', 'receipt_url' => 'replayed']));

        $response->assertRedirect(route('plans.index'));
        $response->assertSessionHas('success');
        $row = DB::table('orders')->where('order_id', $orderId)->first();
        $this->assertSame('succeeded', $row->payment_status);
        $this->assertSame('original-receipt', $row->receipt);
    }

    public function test_unknown_stripe_order_is_refused_without_writing(): void
    {
        $this->login(User::findOrFail(self::COMPANY));
        $before = DB::table('orders')->count();

        $response = $this->get(route('payment.stripe.status', ['order_id' => 'NO-SUCH-ORDER', 'return_type' => 'success']));

        $response->assertRedirect();
        $this->assertSame($before, DB::table('orders')->count());
    }
}
