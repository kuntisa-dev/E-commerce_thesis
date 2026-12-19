<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

final class SubscriptionController
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'channel_name' => ['required', 'string', 'regex:/^private-(members|conversations)\.[0-9]+$/D'],
            'socket_id' => ['required', 'string', 'regex:/^[0-9]+\.[0-9]+$/D'],
        ]);

        abort_unless(config('broadcasting.default') === 'reverb', 503);
        // Authorize with Laravel's channel callbacks before adding a signed
        // user ID. Reverb uses this ID to close every socket on suspension.
        Broadcast::auth($request);
        $signed = Broadcast::connection()->getPusher()->authorizeChannel(
            $data['channel_name'], $data['socket_id'],
            json_encode(['user_id' => (string) $request->user()->id], JSON_THROW_ON_ERROR)
        );

        return response($signed)->header('Content-Type', 'application/json');
    }
}
