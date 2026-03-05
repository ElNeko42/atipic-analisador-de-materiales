<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Provider extends Model
{
    use HasFactory;
    protected $table = 'providers';

    protected $fillable = [
        'name',
        'address',
        'nif',
        'phone',
        'email',
        'website',
        'notes',
    ];

    /**
     * Obtiene los archivos del proveedor.
     */
    public function files(): HasMany
    {
        return $this->hasMany(ProviderFile::class);
    }

    /**
     * Obtiene los materiales del proveedor a través de los archivos.
     */
    public function providerMaterials(): HasManyThrough
    {
        return $this->hasManyThrough(
            ProviderMaterial::class,
            ProviderFile::class,
            'provider_id',
            'provider_file_id',
            'id',
            'id'
        );
    }

    /**
     * Obtiene los materiales originales para el proveedor.
     */
    public function materials(): BelongsToMany
    {
        return $this->belongsToMany(Material::class, 'provider_materials', 'provider_file_id', 'material_id')
            ->whereIn('provider_file_id', $this->files()->pluck('id'));
    }
}
