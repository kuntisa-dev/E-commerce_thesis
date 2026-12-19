<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SessionController
{
    public function show(Request $request): array
    {
        $user = $request->user('web');
        if ($user && ! $user->isActive()) {
            $this->logout($request);
            $user = null;
        }

        return ['user' => $user, 'demo' => app()->environment('local', 'testing')];
    }

    public function login(Request $request): User
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        $input = $request->validate(['role' => 'required|string|in:student,lecturer,staff,admin']);
        $user = User::active()->where('demo_role', $input['role'])->where('university_id', 'demo-'.$input['role'])->first();
        abort_unless($user, 403, 'This demo account is unavailable.');

        $request->session()->invalidate();
        Auth::guard('web')->login($user);
        $request->session()->regenerateToken();

        return $user;
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
