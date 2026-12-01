<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;

// Administrator-only endpoints. Chapter 3 moves the role check into middleware/policies.
class AdminController extends Controller
{
    // GET /api/admin/overview
    public function overview(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);

        return [
            'counts' => [
                'users'    => User::count(),
                'listings' => Listing::count(),
                'orders'   => Order::count(),
            ],
            'users' => User::orderBy('id')->get(['id', 'name', 'email', 'role', 'created_at']),
        ];
    }
}
