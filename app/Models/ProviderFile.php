<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProviderFile extends Model
{
    use HasFactory;

    protected $table = 'provider_files';
    public $timestamps = false;

    protected $fillable = [
        'provider_id',
        'filename',
        'date',
        'uploaded_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'date' => 'date',
        'uploaded_at' => 'datetime',
    ];

    /**
     * Get the provider that owns the file.
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Get the provider materials associated with this file.
     */
    public function providerMaterials(): HasMany
    {
        return $this->hasMany(ProviderMaterial::class);
    }
}
