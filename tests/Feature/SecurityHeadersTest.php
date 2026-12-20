<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_api_answer_carries_the_security_headers(): void
    {
        $response = $this->getJson('/api/health')->assertOk();

        $this->assertStringContainsString("default-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
    }

    public function test_error_answers_also_carry_the_headers(): void
    {
        $response = $this->getJson('/api/v1/does-not-exist')->assertStatus(404);

        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->getJson('/api/health')->assertHeaderMissing('Strict-Transport-Security');

        // An https:// URL: for an http:// URL the framework removes the HTTPS server variable.
        $this->getJson('https://localhost/api/health')->assertHeader('Strict-Transport-Security');
    }
}
