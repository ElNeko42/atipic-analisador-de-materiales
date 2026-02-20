<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderMaterial extends Model
{
    use HasFactory;

    protected $fillable = [
        'provider_id',
        'material_id',
        'provider_file_id',
        'reference',
        'description',
        'price',
    ];

    /**
     * Get the provider that owns the record.
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Get the material.
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /**
     * Get the file it came from.
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(ProviderFile::class, 'provider_file_id');
    }
}
