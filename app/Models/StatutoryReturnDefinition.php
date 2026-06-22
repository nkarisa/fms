<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An effective-dated definition of a statutory return for a jurisdiction. The
 * `columns` JSON drives generation: each column has a key, label and a source
 * (e.g. "employee.code", "payslip.gross", "component:paye").
 */
class StatutoryReturnDefinition extends Model
{
    use HasFactory;

    protected $fillable = ['jurisdiction_id', 'code', 'name', 'output_format', 'effective_date', 'columns'];

    protected function casts(): array
    {
        return [
            'effective_date' => 'date',
            'columns' => 'array',
        ];
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }
}
