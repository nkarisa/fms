<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DashboardSnapshot extends Model
{
    public const SCOPE_ENTITY = 'entity';

    public const SCOPE_CONSOLIDATED = 'consolidated';

    protected $fillable = ['entity_id', 'scope', 'currency_code', 'as_of', 'metrics', 'generated_at'];

    protected function casts(): array
    {
        return [
            'as_of' => 'date',
            'metrics' => 'array',
            'generated_at' => 'datetime',
        ];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }
}
