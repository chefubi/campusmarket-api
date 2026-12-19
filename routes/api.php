<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\ListingController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

// Every URL here automatically starts with /api  (example: GET /api/listings)

Route::get('/health', fn () => ['status' => 'ok']);

// ---- PUBLIC routes (guests can use them, on purpose) ----
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/listings', [ListingController::class, 'index']);
Route::get('/listings/{listing}', [ListingController::class, 'show']);
Route::get('/listings/{listing}/comments', [CommentController::class, 'index']);

// ---- PRIVATE routes (deny by default: you must be logged in) ----
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'me']);

    Route::post('/listings', [ListingController::class, 'store']);
    Route::put('/listings/{listing}', [ListingController::class, 'update']);
    Route::delete('/listings/{listing}', [ListingController::class, 'destroy']);

    Route::post('/listings/{listing}/comments', [CommentController::class, 'store']);

    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/sales', [OrderController::class, 'sales']);      // keep before /orders/{order}
    Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:sensitive');
    Route::post('/orders/{order}/pay', [OrderController::class, 'pay'])->middleware('throttle:sensitive');
    Route::post('/orders/{order}/pickup', [OrderController::class, 'pickup'])->middleware('throttle:sensitive');

    Route::get('/wallet', [WalletController::class, 'show']);
    Route::post('/wallet/deposit', [WalletController::class, 'deposit'])->middleware('throttle:sensitive');

    // ---- ADMIN routes (each method also checks UserPolicy) ----
    Route::get('/admin/overview', [AdminController::class, 'overview']);
    Route::get('/admin/security', [AdminController::class, 'security']);
    Route::delete('/admin/lockouts/{lockout}', [AdminController::class, 'releaseLockout']);
    Route::patch('/admin/users/{user}/role', [AdminController::class, 'changeRole']);
    Route::patch('/admin/users/{user}/status', [AdminController::class, 'changeStatus']);
});
