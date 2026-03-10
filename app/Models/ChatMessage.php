<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatMessage extends Model
{
    protected $table = 'chat_messages';
    public $timestamps = false;

    protected $fillable = [
        'session_id',
        'message',
        'metadata',
        'created_at',
    ];

    protected $casts = [
        'message' => 'array',
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];

    public function chatSession()
    {
        return $this->belongsTo(ChatSession::class, 'session_id', 'session_id');
    }
}
