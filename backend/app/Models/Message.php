<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    protected $fillable = ['sender_id', 'body', 'voice_path', 'voice_ms', 'voice_peaks', 'attachment_path', 'attachment'];

    protected $visible = ['id', 'sender_id', 'body', 'voice_ms', 'voice_peaks', 'attachment', 'created_at'];

    protected $casts = ['voice_peaks' => 'array', 'attachment' => 'array'];
}
