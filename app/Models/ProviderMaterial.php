<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class ProviderMaterial extends Model
{
    use HasFactory;
    protected $table = 'provider_materials';

    protected $fillable = [
        'provider_file_id',
        'material_id',
        'reference',
        'description',
        'quantity',
        'discount',
        'price',
    ];

    /**
     * Los atributos que deben ser convertidos.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'quantity' => 'decimal:2',
        'discount' => 'decimal:2',
        'price' => 'decimal:2',
    ];

    /**
     * Los accesores que se deben agregar a la forma de array del modelo.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'unit_price',
    ];

    /**
     * Obtiene el precio unitario (calculado).
     */
    public function getUnitPriceAttribute(): float
    {
        if ($this->quantity <= 0) {
            return 0;
        }

        return ($this->price - $this->discount) / $this->quantity;
    }

    /**
     * Obtiene el archivo del que proviene.
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(ProviderFile::class, 'provider_file_id');
    }

    /**
     * Obtiene el material.
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /**
     * Obtiene el proveedor que posee el registro a través del archivo.
     */
    public function provider(): HasOneThrough
    {
        return $this->hasOneThrough(
            Provider::class,
            ProviderFile::class,
            'id',
            'id',
            'provider_file_id',
            'provider_id'
        );
    }
}
