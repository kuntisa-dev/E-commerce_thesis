<?php

namespace App\Http\Controllers;

use App\Models\Notice;
use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

class MemberController
{
    public function notifications(Request $request)
    {
        return Notice::where('user_id', $request->user()->id)->latest('id')->get();
    }

    public function read(Request $request)
    {
        Notice::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->noContent();
    }

    public function report(Request $request)
    {
        $request->validate([
            'target_type' => 'required|in:listing,user',
            'target_id' => 'required|integer|exists:'.($request->target_type === 'listing' ? 'listings' : 'users').',id',
            'reason' => 'required|string|max:2000',
        ]);
        $report = Report::create([
            'reporter_id' => $request->user()->id,
            $request->target_type.'_id' => $request->target_id,
            'reason' => $request->reason,
        ]);

        return response()->json(['id' => $report->id], 201);
    }

    public function subscribe(Request $request)
    {
        $request->validate([
            'channel_name' => ['required', 'string', 'regex:/^private-(members|conversations)\.[0-9]+$/D'],
            'socket_id' => ['required', 'string', 'regex:/^[0-9]+\.[0-9]+$/D'],
        ]);

        return Broadcast::auth($request);
    }
}
