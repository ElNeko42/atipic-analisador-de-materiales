<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GlobalVariable extends Model
{
    protected $table = 'global_variables';
    public $timestamps = false;

    protected $fillable = [
        'label',
        'value',
    ];

    public static function getValue($label)
    {
        $variable = self::where('label', $label)->first();
        return $variable ? $variable->value : null;
    }
}
