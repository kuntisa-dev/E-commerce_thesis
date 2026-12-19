<?php

use App\Http\Middleware\PrivateResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect(config('app.frontend_url')));

// Use the web middleware stack even for direct photo requests without Origin.
Route::prefix('api')->middleware(PrivateResponse::class)->group(__DIR__.'/api.php');
Route::get('/login', fn () => redirect(config('app.frontend_url').'/login'))->name('login');
