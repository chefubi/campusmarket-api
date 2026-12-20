<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// Chapter 6.1: user text must never change the meaning of a query.
class SqlInjectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_classic_injection_strings_in_the_search_find_nothing_and_change_nothing(): void
    {
        $seller = $this->makeUser(['email' => 'seller@campus.cm']);
        $this->makeListing($seller, ['title' => 'Desk lamp']);

        $payloads = [
            "' OR 1=1 --",
            "%' UNION SELECT id, email, password FROM users --",
            "'; DROP TABLE listings; --",
        ];

        foreach ($payloads as $payload) {
            $response = $this->getJson('/api/v1/listings?' . http_build_query(['q' => $payload]));

            $response->assertOk()->assertJsonCount(0, 'data');
            $this->assertStringNotContainsString('seller@campus.cm', $response->getContent());
            $this->assertStringNotContainsString('$2y$', $response->getContent());   // no bcrypt hash
        }

        $this->assertTrue(Schema::hasTable('listings'));
        $this->assertSame(1, Listing::count());
        $this->assertSame(1, User::count());
    }

    public function test_sorting_uses_an_allow_list_of_columns(): void
    {
        $seller = $this->makeUser();
        foreach ([300, 100, 200] as $price) {
            $this->makeListing($seller, ['price' => $price]);
        }

        $this->getJson('/api/v1/listings?sort=price&dir=asc')->assertOk()->assertJsonPath('data.0.price', 100)->assertJsonPath('data.2.price', 300);
        $this->getJson('/api/v1/listings?sort=price&dir=desc')->assertOk()->assertJsonPath('data.0.price', 300);
    }

    public function test_sort_and_direction_outside_the_allow_list_are_refused(): void
    {
        $this->getJson('/api/v1/listings?sort=password')->assertStatus(422)->assertJsonValidationErrors('sort');
        $this->getJson('/api/v1/listings?' . http_build_query(['sort' => 'id; DROP TABLE users']))->assertStatus(422);
        $this->getJson('/api/v1/listings?dir=sideways')->assertStatus(422)->assertJsonValidationErrors('dir');
    }

    public function test_second_order_injection_a_stored_quote_is_harmless_later(): void
    {
        $seller = $this->makeUser();
        $this->makeListing($seller, ['title' => "O'Brien's lamp"]);

        $this->getJson('/api/v1/listings?' . http_build_query(['q' => "O'Brien"]))->assertOk()->assertJsonCount(1, 'data');
    }
}
