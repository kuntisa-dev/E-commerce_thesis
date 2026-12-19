<?php

use App\Services\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('session', fn (Request $request) => Permissions::snapshot($request->user()));
