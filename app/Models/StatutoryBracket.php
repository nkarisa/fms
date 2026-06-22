<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatutoryBracket extends Model
{
    use HasFactory;

    protected $fillable = ['statutory_component_id', 'lower_bound', 'upper_bound', 'rate', 'sort'];

    protected function casts(): array
    {
        return [
            'lower_bound' => 'decimal:2',
            'upper_bound' => 'decimal:2',
            'rate' => 'decimal:6',
        ];
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(StatutoryComponent::class, 'statutory_component_id');
    }
}
