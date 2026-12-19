<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CategorySuggestions;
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

        return [
            'user' => $user ? $this->identity($user) : null,
            'demo' => app()->environment('local', 'testing'),
            'category_suggestions' => CategorySuggestions::enabled() && $user?->can('ai.listings.suggest'),
        ];
    }

    public function login(Request $request): array
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        $input = $request->validate([
            'role' => 'required|string|in:student,lecturer,staff,admin',
            'roles' => 'prohibited', 'is_admin' => 'prohibited', 'permissions' => 'prohibited', 'panel_access' => 'prohibited',
        ]);
        $user = User::active()->where('demo_role', $input['role'])->where('university_id', 'demo-'.$input['role'])->first();
        abort_unless($user, 403, 'This demo account is unavailable.');

        $request->session()->invalidate();
        Auth::guard('web')->login($user);
        $request->session()->regenerateToken();

        return $this->identity($user);
    }

    private function identity(User $user): array
    {
        return [...$user->only('id', 'name', 'department', 'role'), 'panel_access' => $user->can('panel.access')];
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
