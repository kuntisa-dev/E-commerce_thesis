<?php

use App\Http\Controllers\MemberController;
use Illuminate\Support\Facades\Route;

Route::post('listings/{listing}/appeal', [MemberController::class, 'appeal']);
