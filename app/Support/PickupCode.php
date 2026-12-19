<?php

namespace App\Support;

use App\Models\Order;

// A pickup code is a SIGNED value: HMAC-SHA256 of (order, buyer, listing) with a secret key
// derived from APP_KEY. The code is NOT stored in the database: it is recomputed when needed.
// A guessed or modified code cannot match because the attacker does not know the key.
class PickupCode
{
    public static function compute(int $orderId, int $buyerId, int $listingId): string
    {
        // A separate sub-key, so APP_KEY itself is never used directly for this purpose.
        $key = hash_hmac('sha256', 'campusmarket-pickup-v1', (string) config('app.key'), true);
        $mac = hash_hmac('sha256', $orderId . '|' . $buyerId . '|' . $listingId, $key);

        return strtoupper(substr($mac, 0, 12));   // 12 hex characters = 48 bits
    }

    public static function forOrder(Order $order): string
    {
        return self::compute($order->id, $order->buyer_id, $order->listing_id);
    }

    // The seller may type spaces, dashes or lowercase letters.
    public static function normalise(string $input): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $input));
    }

    // hash_equals compares in constant time (no timing leak, unlike ===).
    public static function matches(Order $order, string $submitted): bool
    {
        return hash_equals(self::forOrder($order), self::normalise($submitted));
    }

    // "A1B2C3D4E5F6" -> "A1B2-C3D4-E5F6" (easier to read aloud)
    public static function display(string $code): string
    {
        return implode('-', str_split($code, 4));
    }
}
