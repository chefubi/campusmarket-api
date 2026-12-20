<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListingSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_create_a_listing(): void
    {
        $category = $this->makeCategory();

        $this->postJson('/api/v1/listings', $this->listingPayload($category->id))->assertStatus(401);
    }

    public function test_other_user_cannot_update_a_listing(): void
    {
        $owner = $this->makeUser();
        $attacker = $this->makeUser();
        $listing = $this->makeListing($owner);

        $this->actingAs($attacker)
            ->putJson("/api/v1/listings/{$listing->id}", $this->listingPayload($listing->category_id))
            ->assertStatus(403);
    }

    public function test_owner_can_update_own_listing(): void
    {
        $owner = $this->makeUser();
        $listing = $this->makeListing($owner);

        $this->actingAs($owner)
            ->putJson("/api/v1/listings/{$listing->id}", $this->listingPayload($listing->category_id, ['price' => 9000]))
            ->assertOk()
            ->assertJsonPath('price', 9000);
    }

    public function test_member_cannot_delete_but_admin_can(): void
    {
        $owner = $this->makeUser();
        $member = $this->makeUser();
        $admin = $this->makeUser(['role' => 'admin']);
        $listing = $this->makeListing($owner);

        $this->actingAs($member)->deleteJson("/api/v1/listings/{$listing->id}")->assertStatus(403);
        $this->actingAs($admin)->deleteJson("/api/v1/listings/{$listing->id}")->assertStatus(204);
    }
}
