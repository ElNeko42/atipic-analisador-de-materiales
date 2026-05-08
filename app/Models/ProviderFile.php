<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProviderFile extends Model
{
    protected $table = 'provider_files';
    public $timestamps = false;

    protected $fillable = [
        'provider_id',
        'import_session_file_id',
        'date',
        'uploaded_at',
        'file_path',
    ];

    protected $casts = [
        'date' => 'date',
        'uploaded_at' => 'datetime',
    ];

    /**
     * Obtiene el proveedor que posee el archivo.
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Obtiene los materiales del proveedor asociados con este archivo.
     */
    public function providerMaterials(): HasMany
    {
        return $this->hasMany(ProviderMaterial::class);
    }

    /**
     * Obtiene el archivo de la sesión de importación asociado con este proveedor.
     */
    public function importSessionFile(): BelongsTo
    {
        return $this->belongsTo(ImportSessionFile::class, 'import_session_file_id');
    }
}
