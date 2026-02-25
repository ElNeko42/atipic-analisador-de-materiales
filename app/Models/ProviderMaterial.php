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
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'quantity' => 'decimal:2',
        'discount' => 'decimal:2',
        'price' => 'decimal:2',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'unit_price',
    ];

    /**
     * Get the unit price (calculated).
     */
    public function getUnitPriceAttribute(): float
    {
        if ($this->quantity <= 0) {
            return 0;
        }

        return ($this->price - $this->discount) / $this->quantity;
    }

    /**
     * Get the file it came from.
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(ProviderFile::class, 'provider_file_id');
    }

    /**
     * Get the material.
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /**
     * Get the provider that owns the record through the file.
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
