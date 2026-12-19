<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return true;   // the controller only lists MY orders
    }

    public function create(User $user): bool
    {
        return $user->status === 'active';
    }

    // Buyer pays. The seller gets 403. A stranger gets 404: he must not even learn the order exists.
    public function pay(User $user, Order $order): Response
    {
        if ($user->id === $order->buyer_id) {
            return Response::allow();
        }

        return $this->isSeller($user, $order) ? Response::deny() : Response::denyAsNotFound();
    }

    // The SELLER confirms the pickup. The buyer gets 403, a stranger gets 404.
    public function confirmPickup(User $user, Order $order): Response
    {
        if ($this->isSeller($user, $order)) {
            return Response::allow();
        }

        return $user->id === $order->buyer_id ? Response::deny() : Response::denyAsNotFound();
    }

    private function isSeller(User $user, Order $order): bool
    {
        return $order->listing && $order->listing->user_id === $user->id;
    }
}
