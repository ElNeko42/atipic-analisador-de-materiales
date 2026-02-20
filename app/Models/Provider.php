<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Provider extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'address',
        'phone',
        'email',
        'website',
        'notes',
    ];

    /**
     * Get the files for the provider.
     */
    public function files(): HasMany
    {
        return $this->hasMany(ProviderFile::class);
    }

    /**
     * Get the materials for the provider.
     */
    public function providerMaterials(): HasMany
    {
        return $this->hasMany(ProviderMaterial::class);
    }

    /**
     * Get the original materials for the provider.
     */
    public function materials(): BelongsToMany
    {
        return $this->belongsToMany(Material::class, 'provider_materials');
    }
}
