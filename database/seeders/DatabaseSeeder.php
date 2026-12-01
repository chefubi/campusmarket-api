<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Comment;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Seeder;

// Fills the database with demo data so the app is not empty the first time you open it.
// Run with:  php artisan migrate:fresh --seed
// Demo accounts (password for all: password123):
//   admin@campus.cm  (administrator)   aicha@campus.cm  and paul@campus.cm  (members)
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $categories = collect(['Electronics', 'Books', 'Clothes', 'Furniture', 'Other'])
            ->map(fn ($name) => Category::create(['name' => $name]));

        $admin = $this->makeUser('Admin', 'admin@campus.cm', '670000001', 'admin', 0);
        $aicha = $this->makeUser('Aïcha', 'aicha@campus.cm', '670000002', 'member', 200000);
        $paul  = $this->makeUser('Paul', 'paul@campus.cm', '670000003', 'member', 50000);

        $laptop = Listing::create([
            'user_id' => $aicha->id, 'category_id' => $categories[0]->id,
            'title' => 'Used laptop, 8GB RAM',
            'description' => 'Works well, battery lasts 4 hours. Charger included.',
            'price' => 150000,
        ]);
        Listing::create([
            'user_id' => $aicha->id, 'category_id' => $categories[1]->id,
            'title' => 'Cryptography textbook',
            'description' => 'Level 4 textbook, a few notes in pencil.',
            'price' => 8000,
        ]);
        Listing::create([
            'user_id' => $paul->id, 'category_id' => $categories[3]->id,
            'title' => 'Study desk',
            'description' => 'Solid wooden desk, you collect it from the campus hostel.',
            'price' => 25000,
        ]);
        Listing::create([
            'user_id' => $paul->id, 'category_id' => $categories[2]->id,
            'title' => 'Winter jacket (size M)',
            'description' => 'Worn twice, like new.',
            'price' => 12000,
        ]);

        $comment = new Comment(['body' => 'Is the price negotiable?']);
        $comment->listing_id = $laptop->id;
        $comment->user_id = $paul->id;
        $comment->save();
    }

    private function makeUser(string $name, string $email, string $phone, string $role, int $balance): User
    {
        $user = User::create([
            'name' => $name, 'email' => $email, 'phone' => $phone, 'password' => 'password123',
        ]);
        $user->role = $role;          // role is not mass-assignable, so we set it directly
        $user->save();
        $user->wallet()->create(['balance' => $balance]);

        return $user;
    }
}
