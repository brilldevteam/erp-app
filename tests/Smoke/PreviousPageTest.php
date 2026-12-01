<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * "Back" (used after "Permission denied") only returns to real pages, never to the
 * avatar image or language file the page loaded in the background.
 */
class PreviousPageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $company = User::findOrFail(950);
        $this->actingAs($company)->withSession([
            AuthSessionService::SESSION_KEY => max(1, (int) ($company->security_version ?? 1)),
        ]);
    }

    private function previous(): string
    {
        return (string) session()->previousUrl();
    }

    public function test_a_page_load_is_remembered_but_its_image_and_language_file_are_not(): void
    {
        $this->get('/sales-invoices', ['Sec-Fetch-Dest' => 'document'])->assertOk();
        $this->assertStringEndsWith('/sales-invoices', $this->previous());

        $this->get('/translations/en', ['Sec-Fetch-Dest' => 'empty']);
        $this->get('/media-file?path=%2Favatar.png', ['Sec-Fetch-Dest' => 'image']);

        $this->assertStringEndsWith('/sales-invoices', $this->previous());
    }

    public function test_a_redirect_is_not_remembered_as_the_previous_page(): void
    {
        $this->get('/sales-invoices', ['Sec-Fetch-Dest' => 'document'])->assertOk();

        // /dashboard answers with a redirect to the company's own dashboard.
        $response = $this->get('/dashboard', ['Sec-Fetch-Dest' => 'document']);
        $this->assertTrue($response->isRedirection(), 'The dashboard should redirect to the account dashboard.');

        $this->assertStringEndsWith('/sales-invoices', $this->previous());
    }

    public function test_back_after_a_background_request_returns_to_the_last_page(): void
    {
        $this->get('/sales-invoices', ['Sec-Fetch-Dest' => 'document'])->assertOk();
        $this->get('/media-file?path=%2Favatar.png', ['Sec-Fetch-Dest' => 'image']);

        $this->assertStringEndsWith('/sales-invoices', app('url')->previous());
    }

    public function test_requests_without_the_browser_header_work_as_before(): void
    {
        $this->get('/sales-invoices')->assertOk();

        $this->assertStringEndsWith('/sales-invoices', $this->previous());
    }
}
