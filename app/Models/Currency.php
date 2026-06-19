<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    public const BASE = 'USD';

    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['code', 'name', 'symbol', 'minor_unit', 'is_active'];

    protected function casts(): array
    {
        return [
            'minor_unit' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
