<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportSession extends Model
{
    use SoftDeletes;
    protected $table = 'import_sessions';

    protected $fillable = [
        'session_id',
        'user_id',
        'provider_file_id',
        'title',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'completed_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function providerFile()
    {
        return $this->belongsTo(ProviderFile::class);
    }

    public function messages()
    {
        return $this->hasMany(ChatMessage::class, 'session_id', 'session_id');
    }

    public function tokenUsages()
    {
        return $this->hasMany(ChatTokenUsage::class, 'ref_id', 'session_id')
            ->where('ref_type', 'import_session');
    }

    public function files(): HasMany
{
    return $this->hasMany(ImportSessionFile::class)->orderBy('index');
}
}
