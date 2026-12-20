<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\ListingController;
use App\Http\Controllers\MobileTokenController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

// Every URL here automatically starts with /api.
// Chapter 7: the API is versioned (/api/v1/...). Old unversioned URLs no longer exist.

// Operational endpoint, deliberately not versioned: "is the server alive?"
Route::get('/health', fn () => ['status' => 'ok']);

Route::prefix('v1')->group(function () {

    // ---- PUBLIC routes (guests can use them, on purpose; limited per IP address) ----
    Route::middleware('throttle:public-api')->group(function () {
        Route::get('/categories', [CategoryController::class, 'index']);
        Route::get('/listings', [ListingController::class, 'index']);
        Route::get('/listings/{listing}', [ListingController::class, 'show']);
        Route::get('/listings/{listing}/comments', [CommentController::class, 'index']);
    });

    // The credentials are the proof of identity here; limited per e-mail + IP, and by LoginGuard.
    Route::post('/mobile/token', [MobileTokenController::class, 'store'])->middleware('throttle:login');

    // ---- PRIVATE routes (deny by default: you must be logged in; limited per user) ----
    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {

        // Routes that an API token may use, each one needs a named ability (cookie logins pass automatically).
        Route::get('/user', [AuthController::class, 'me']);
        Route::get('/orders', [OrderController::class, 'index'])->middleware('abilities:orders:read');
        Route::get('/orders/sales', [OrderController::class, 'sales'])->middleware('abilities:orders:read');   // keep before /orders/{order}
        Route::get('/orders/{order}', [OrderController::class, 'show'])->middleware('abilities:orders:read');
        Route::post('/orders', [OrderController::class, 'store'])->middleware(['abilities:orders:create', 'throttle:sensitive']);
        Route::delete('/mobile/token', [MobileTokenController::class, 'destroy']);

        // Everything below needs the browser login: an API token gets 403 (middleware session.only).
        Route::middleware('session.only')->group(function () {
            Route::patch('/me', [ProfileController::class, 'update']);

            Route::post('/listings', [ListingController::class, 'store']);
            Route::put('/listings/{listing}', [ListingController::class, 'update']);
            Route::delete('/listings/{listing}', [ListingController::class, 'destroy']);

            Route::post('/listings/{listing}/comments', [CommentController::class, 'store']);

            Route::post('/orders/{order}/pay', [OrderController::class, 'pay'])->middleware('throttle:sensitive');
            Route::post('/orders/{order}/pickup', [OrderController::class, 'pickup'])->middleware('throttle:sensitive');

            Route::get('/wallet', [WalletController::class, 'show']);
            Route::post('/wallet/deposit', [WalletController::class, 'deposit'])->middleware('throttle:sensitive');

            // Administration (each method also checks UserPolicy)
            Route::get('/admin/overview', [AdminController::class, 'overview']);
            Route::get('/admin/security', [AdminController::class, 'security']);
            Route::delete('/admin/lockouts/{lockout}', [AdminController::class, 'releaseLockout']);
            Route::patch('/admin/users/{user}/role', [AdminController::class, 'changeRole']);
            Route::patch('/admin/users/{user}/status', [AdminController::class, 'changeStatus']);
        });
    });
});
