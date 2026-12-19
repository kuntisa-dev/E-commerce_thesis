<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Audit
{
    public static function record(?User $actor, string $action, string $target, array $before, array $after, string $reason): void
    {
        if (blank($reason) || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Give a reason of up to 1,000 characters.']);
        }
        // Only descriptions supplied by operators should be free-form. Keep structured timestamps intact.
        $redact = static fn (string $value) => preg_replace([
            '/\bdemo-[a-z]+\b|\bnu[- ]?\d[\w-]*\b/iu',
            '/(?<!\p{N})(?:\+?855|0|០)(?:[ .()\-]*\p{N}){8,10}(?!\p{N})/u',
            '/\b[\w.+-]+@[\w.-]+\.\w+\b/u',
        ], '[redacted]', $value);
        $clean = static function (&$value, $key) use ($redact) {
            if (is_string($value) && ! str_ends_with((string) $key, '_at')) {
                $value = $redact($value);
            }
        };
        array_walk_recursive($before, $clean);
        array_walk_recursive($after, $clean);
        DB::table('audit_logs')->insert([
            'actor_id' => $actor?->id, 'action' => $action, 'target' => $target, 'reason' => $redact(trim($reason)),
            'before' => json_encode($before, JSON_THROW_ON_ERROR), 'after' => json_encode($after, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }
}
