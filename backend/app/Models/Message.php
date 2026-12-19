<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    protected $fillable = ['sender_id', 'body'];

    protected $visible = ['id', 'sender_id', 'body', 'created_at'];
}
