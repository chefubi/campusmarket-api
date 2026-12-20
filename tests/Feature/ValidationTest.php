<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Chapter 2 tests: allow-list validation, business rules, Resources.
class ValidationTest extends TestCase
{
    use RefreshDatabase;

    private const GOOD = 'Correct-Horse-9';

    private function registration(array $over = []): array
    {
        return array_merge([
            'name'                  => 'Test Student',
            'email'                 => 'student@campus.cm',
            'phone'                 => '670000000',
            'password'              => self::GOOD,
            'password_confirmation' => self::GOOD,
        ], $over);
    }

    public function test_extra_field_is_admin_is_rejected_on_a_new_listing(): void
    {
        $user = $this->makeUser();
        $category = $this->makeCategory();

        $this->actingAs($user)
            ->postJson('/api/v1/listings', $this->listingPayload($category->id, ['is_admin' => true]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('is_admin');
    }

    public function test_negative_zero_and_huge_prices_are_rejected(): void
    {
        $user = $this->makeUser();
        $category = $this->makeCategory();

        foreach ([-5, 0, 50, 6000000] as $price) {
            $this->actingAs($user)
                ->postJson('/api/v1/listings', $this->listingPayload($category->id, ['price' => $price]))
                ->assertStatus(422)
                ->assertJsonValidationErrors('price');
        }
    }

    public function test_control_characters_in_the_title_are_rejected(): void
    {
        $user = $this->makeUser();
        $category = $this->makeCategory();

        $this->actingAs($user)
            ->postJson('/api/v1/listings', $this->listingPayload($category->id, ['title' => "Lap\x07top"]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('title');
    }

    public function test_business_rule_max_twenty_active_listings(): void
    {
        $seller = $this->makeUser();
        $category = $this->makeCategory();
        for ($i = 0; $i < 20; $i++) {
            $this->makeListing($seller, ['category_id' => $category->id, 'title' => "Item {$i}"]);
        }

        $this->actingAs($seller)
            ->postJson('/api/v1/listings', $this->listingPayload($category->id))
            ->assertStatus(422)
            ->assertJsonValidationErrors('title');
    }

    public function test_business_rule_sold_listing_cannot_be_changed(): void
    {
        $owner = $this->makeUser();
        $listing = $this->makeListing($owner, ['status' => 'sold']);

        $this->actingAs($owner)
            ->putJson("/api/v1/listings/{$listing->id}", $this->listingPayload($listing->category_id))
            ->assertStatus(422);
    }

    public function test_business_rule_comment_flood_is_stopped(): void
    {
        $user = $this->makeUser();
        $listing = $this->makeListing($this->makeUser());

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($user)->postJson("/api/v1/listings/{$listing->id}/comments", ['body' => "Comment {$i}"])->assertStatus(201);
        }

        $this->actingAs($user)->postJson("/api/v1/listings/{$listing->id}/comments", ['body' => 'One too many'])->assertStatus(422);
    }

    public function test_registration_refuses_unknown_fields_weak_passwords_and_bad_phones(): void
    {
        $this->postJson('/register', $this->registration(['role' => 'admin']))->assertStatus(422)->assertJsonValidationErrors('role');
        $this->postJson('/register', $this->registration(['password' => 'short1A', 'password_confirmation' => 'short1A']))
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson('/register', $this->registration(['phone' => '123']))->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->postJson('/register', $this->registration(['password_confirmation' => 'different']))
            ->assertStatus(422)->assertJsonValidationErrors('password');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_stores_a_lowercase_email_and_role_member(): void
    {
        $this->postJson('/register', $this->registration(['email' => '  Student@Campus.CM ']))->assertStatus(201);

        $this->assertDatabaseHas('users', ['email' => 'student@campus.cm', 'role' => 'member']);
    }

    public function test_listing_json_does_not_leak_the_seller_email_phone_or_password(): void
    {
        $owner = $this->makeUser(['phone' => '670000000']);
        $listing = $this->makeListing($owner);

        $this->getJson("/api/v1/listings/{$listing->id}")
            ->assertOk()
            ->assertJsonPath('user.name', $owner->name)
            ->assertJsonMissingPath('user.email')
            ->assertJsonMissingPath('user.phone')
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('user.role');
    }

    public function test_search_treats_percent_literally_and_refuses_very_long_terms(): void
    {
        $seller = $this->makeUser();
        $category = $this->makeCategory();
        $this->makeListing($seller, ['category_id' => $category->id, 'title' => 'Desk lamp']);
        $this->makeListing($seller, ['category_id' => $category->id, 'title' => '100% cotton shirt']);

        $this->getJson('/api/v1/listings?q=%25')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/listings?q=' . str_repeat('a', 101))->assertStatus(422);
        $this->getJson('/api/v1/listings?category_id=999999')->assertStatus(422);
    }
}
