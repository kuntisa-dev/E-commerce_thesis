<?php

namespace App\Models;

use App\Events\Activity;
use Illuminate\Database\Eloquent\Model;

class Notice extends Model
{
    protected $table = 'notifications';

    protected $guarded = ['id'];

    protected $visible = ['id', 'body', 'read_at', 'created_at', 'conversation_id', 'listing_id'];

    protected $casts = ['read_at' => 'datetime'];

    public static function send(int $recipient, Listing $listing, string $body, ?int $conversation = null): void
    {
        self::create([
            'user_id' => $recipient, 'listing_id' => $listing->id, 'conversation_id' => $conversation, 'body' => $body,
        ]);
        event(new Activity($recipient));
    }
}
