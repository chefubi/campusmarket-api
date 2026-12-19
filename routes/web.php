<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

// Routes in web.php have sessions + CSRF protection, which is what cookie login needs.
// (Sanctum also adds GET /sanctum/csrf-cookie by itself.)

Route::get('/', fn () => response()->json(['app' => 'CampusMarket API', 'status' => 'ok']));

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:sensitive');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth');
