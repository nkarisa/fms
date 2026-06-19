<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Fund extends Model
{
    use HasFactory;

    public const TYPE_RESTRICTED = 'restricted';

    public const TYPE_UNRESTRICTED = 'unrestricted';

    public const TYPE_DESIGNATED = 'designated';

    protected $fillable = ['organisation_id', 'code', 'name', 'fund_type', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }
}
