<?php
// LAB ONLY. Prepares one clean race: a seller, a listing for 100000, a buyer whose wallet holds EXACTLY 100000,
// a pending order and a Sanctum token for the buyer. Prints the command to run next.
// Usage (in campusmarket-api):  php lab/prepare_race.php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Category;
use App\Models\Listing;
use App\Models\Order;
use App\Models\User;

if (! $app->environment('local')) {
    fwrite(STDERR, "Refusing: this lab script only runs when APP_ENV=local.\n");
    exit(1);
}

$buyer = User::where('email', 'paul@campus.cm')->first() ?? User::orderBy('id')->first();
$seller = User::where('id', '<>', $buyer->id)->orderBy('id')->first();
$category = Category::first();
if (! $buyer || ! $seller || ! $category) {
    fwrite(STDERR, "Need at least two users and one category in the database (run the seeder).\n");
    exit(1);
}

$listing = Listing::unguarded(fn () => Listing::create([
    'user_id' => $seller->id, 'category_id' => $category->id, 'title' => 'LAB race item',
    'description' => 'Created by lab/prepare_race.php', 'price' => 100000, 'status' => 'available',
]));

$wallet = $buyer->wallet ?? $buyer->wallet()->create(['balance' => 0]);
$wallet->forceFill(['balance' => 100000])->save();   // exactly enough for ONE payment

$order = Order::unguarded(fn () => Order::create([
    'buyer_id' => $buyer->id, 'listing_id' => $listing->id, 'amount' => 100000, 'status' => 'pending',
]));

$token = $buyer->createToken('lab', ['*'])->plainTextToken;

echo "Buyer: {$buyer->email}   wallet: 100000   order: {$order->id}\n";
echo "Now run (PowerShell, in campusmarket-api):\n\n";
echo "  php lab/parallel_pay.php {$token} {$order->id} 20\n\n";
echo "Check the result afterwards in phpMyAdmin: SELECT balance FROM wallets WHERE user_id = {$buyer->id};\n";
