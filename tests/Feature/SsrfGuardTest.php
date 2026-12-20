<?php

namespace Tests\Feature;

use App\Support\SsrfGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Chapter 7.4: the server only fetches pictures from safe addresses.
class SsrfGuardTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private function fakeResolver(array $ips): void
    {
        $this->app->bind(SsrfGuard::class, fn () => new class($ips) extends SsrfGuard {
            public function __construct(private array $ips)
            {
            }

            protected function resolve(string $host): array
            {
                return $this->ips;
            }
        });
    }

    private function create(array $over): \Illuminate\Testing\TestResponse
    {
        $user = $this->makeUser();
        $category = $this->makeCategory();

        return $this->actingAs($user)->postJson('/api/v1/listings', $this->listingPayload($category->id, $over));
    }

    public function test_ip_ranges(): void
    {
        $guard = new SsrfGuard();

        foreach (['127.0.0.1', '10.0.0.5', '172.16.9.9', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '::1', 'fe80::1', 'fc00::1', '::ffff:127.0.0.1'] as $ip) {
            $this->assertFalse($guard->isPublicIp($ip), "{$ip} must be refused");
        }
        foreach (['8.8.8.8', '93.184.216.34', '172.32.0.1', '2606:4700:4700::1111'] as $ip) {
            $this->assertTrue($guard->isPublicIp($ip), "{$ip} must be accepted");
        }
    }

    public function test_dangerous_addresses_are_refused_with_a_validation_error(): void
    {
        Http::fake();   // if the guard fails, nothing may be fetched

        foreach ([
            'http://images.example.com/a.png',                      // not https
            'https://127.0.0.1/a.png',                              // loopback
            'https://169.254.169.254/latest/meta-data/',            // cloud metadata address
            'https://[::1]/a.png',                                  // IPv6 loopback
            'https://user:secret@images.example.com/a.png',         // user:password in the address
            'https://images.example.com:8443/a.png',                // unusual port
        ] as $url) {
            $this->fakeResolver(['93.184.216.34']);
            $this->create(['image_url' => $url])->assertStatus(422)->assertJsonValidationErrors('image_url');
        }

        Http::assertNothingSent();
    }

    public function test_a_name_that_resolves_to_a_private_address_is_refused(): void
    {
        Http::fake();
        $this->fakeResolver(['93.184.216.34', '10.0.0.7']);   // one private answer is enough to refuse

        $this->create(['image_url' => 'https://evil.example.com/a.png'])->assertStatus(422)->assertJsonValidationErrors('image_url');
        Http::assertNothingSent();
    }

    public function test_the_allow_list_is_enforced_when_configured(): void
    {
        Http::fake();
        config(['campus.image_hosts' => ['images.partner.cm']]);
        $this->fakeResolver(['93.184.216.34']);

        $this->create(['image_url' => 'https://other.example.com/a.png'])->assertStatus(422)->assertJsonValidationErrors('image_url');
        Http::assertNothingSent();
    }

    public function test_redirects_and_non_pictures_are_refused(): void
    {
        $this->fakeResolver(['93.184.216.34']);

        Http::fake(['*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/admin'])]);
        $this->create(['image_url' => 'https://images.example.com/a.png'])->assertStatus(422);

        Http::fake(['*' => Http::response('<html>not a picture</html>', 200)]);
        $this->create(['image_url' => 'https://images.example.com/b.png'])->assertStatus(422);
    }

    public function test_a_public_https_picture_is_accepted_and_stored(): void
    {
        Storage::fake('public');
        $this->fakeResolver(['93.184.216.34']);
        Http::fake(['*' => Http::response(base64_decode(self::PNG), 200, ['Content-Type' => 'image/png'])]);

        $response = $this->create(['image_url' => 'https://images.example.com/a.png'])->assertStatus(201);

        $this->assertNotNull($response->json('image_url'));
        $this->assertCount(1, Storage::disk('public')->allFiles('listings'));
    }
}
