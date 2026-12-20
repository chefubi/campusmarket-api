<?php

namespace Tests;

use App\Models\Category;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\TransientToken;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    // A real browser login gives the user a Sanctum TransientToken. Without it, the second actingAs() of a
    // test (after an auth:sanctum request) hands the guard a user with NO token, and the "abilities" middleware
    // answers 401. This makes every actingAs() behave like the cookie login of the React app.
    public function actingAs(UserContract $user, $guard = null)
    {
        if (method_exists($user, 'withAccessToken')) {
            $user->withAccessToken(new TransientToken);
        }

        return parent::actingAs($user, $guard);
    }

    // SAFETY: RefreshDatabase wipes the database. Refuse to run unless it is SQLite (in memory),
    // so the tests can never erase the real MySQL database "campusmarket".
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        if (config('database.default') !== 'sqlite') {
            throw new RuntimeException(
                'Tests must use SQLite. Open phpunit.xml and enable DB_CONNECTION=sqlite and DB_DATABASE=:memory:.'
            );
        }
    }

    protected function makeUser(array $attributes = [], int $balance = 0): User
    {
        // refresh(): load the database defaults (role=member, status=active) into the object, because
        // actingAs() reuses this same object and the policies read $user->status.
        $user = User::factory()->create($attributes)->refresh();
        $user->wallet()->create(['balance' => $balance]);

        return $user;
    }

    protected function makeCategory(): Category
    {
        return Category::create(['name' => 'Test category ' . uniqid()]);
    }

    protected function makeListing(User $seller, array $attributes = []): Listing
    {
        return Listing::unguarded(fn () => Listing::create(array_merge([
            'user_id'     => $seller->id,
            'category_id' => $this->makeCategory()->id,
            'title'       => 'Used laptop',
            'description' => 'Works well.',
            'price'       => 150000,
            'status'      => 'available',
        ], $attributes)));
    }

    protected function listingPayload(int $categoryId, array $over = []): array
    {
        return array_merge([
            'title'       => 'Desk lamp',
            'description' => 'Almost new.',
            'price'       => 5000,
            'category_id' => $categoryId,
        ], $over);
    }
}
