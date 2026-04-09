<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportSessionFile extends Model
{
    protected $fillable = [
        'import_session_id',
        'index',
        'file_name',
        'provider',
        'materials',
        'summary',
        'status',
        'notes',
        'attempt',
        'max_attempts',
        'error',
        'stored_path',
        'analyzed_at',
    ];

    protected $casts = [
        'provider'    => 'array',
        'materials'   => 'array',
        'summary'     => 'array',
        'analyzed_at' => 'datetime',
    ];

    public function importSession(): BelongsTo
    {
        return $this->belongsTo(ImportSession::class);
    }
}
