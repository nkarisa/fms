<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tenant root (headquarters). Consolidated statements are presented in its
 * base currency (USD).
 */
class Organisation extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'base_currency_code', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function baseCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'base_currency_code', 'code');
    }

    public function entities(): HasMany
    {
        return $this->hasMany(Entity::class);
    }

    /** The HQ (root) entity of this organisation. */
    public function rootEntity(): HasMany
    {
        return $this->entities()->whereNull('parent_id');
    }
}
