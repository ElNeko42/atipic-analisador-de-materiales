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
        'unit_price',
        'total_price',
    ];

    protected $casts = [
        'quantity'    => 'decimal:2',
        'discount'    => 'decimal:2',
        'price'       => 'decimal:2',
        'unit_price'  => 'decimal:2',
        'total_price' => 'decimal:2',
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(ProviderFile::class, 'provider_file_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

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
