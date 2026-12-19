<?php

use App\Http\Controllers\ConversationController;
use App\Http\Controllers\DonationController;
use App\Http\Controllers\ListingController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\SessionController;
use App\Http\Middleware\EnsureActiveMember;
use Illuminate\Support\Facades\Route;

Route::get('session', [SessionController::class, 'show']);
Route::post('demo-login', [SessionController::class, 'login'])->middleware('throttle:60,1');
Route::post('logout', [SessionController::class, 'logout']);

Route::middleware(['auth:sanctum', EnsureActiveMember::class])->group(function () {
    Route::get('options', [ListingController::class, 'options']);
    Route::apiResource('listings', ListingController::class);
    Route::get('photos/{photo}', [ListingController::class, 'photo'])->name('photos.show');
    Route::patch('listings/{listing}/status', [ListingController::class, 'status']);
    Route::match(['post', 'delete'], 'listings/{listing}/favorite', [ListingController::class, 'favorite']);

    Route::get('requests', [DonationController::class, 'index']);
    Route::post('listings/{listing}/requests', [DonationController::class, 'store']);
    Route::patch('requests/{donation}', [DonationController::class, 'update']);

    Route::get('conversations', [ConversationController::class, 'index']);
    Route::post('listings/{listing}/conversations', [ConversationController::class, 'store']);
    Route::get('conversations/{conversation}/messages', [ConversationController::class, 'history']);
    Route::post('conversations/{conversation}/messages', [ConversationController::class, 'send']);

    Route::get('notifications', [MemberController::class, 'notifications']);
    Route::post('notifications/read', [MemberController::class, 'read']);
    Route::post('reports', [MemberController::class, 'report']);
    Route::post('broadcasting/auth',[MemberController::class, 'subscribe']);
});
