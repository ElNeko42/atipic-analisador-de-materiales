<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportSessionFile extends Model
{
    use HasFactory;
    protected $fillable = [
        'import_session_id',
        'index',
        'file_name',
        'file_path',
        'provider',
        'materials',
        'summary',
        'status',
        'notes',
        'attempt',
        'max_attempts',
        'error',
        'binary_fetch_attempts',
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
