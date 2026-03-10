<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Material extends Model
{
    use HasFactory;
    protected $table = 'materials';

    protected $fillable = [
        'name',
        'model',
        'description',
        'color',
        'dimensions',
        'unit',
        'tags',
    ];

    /**
     * Los atributos que deben ser convertidos.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'tags' => 'array',
    ];

    /**
     * Obtiene los materiales del proveedor para este material.
     */
    public function providerMaterials(): HasMany
    {
        return $this->hasMany(ProviderMaterial::class);
    }
}
