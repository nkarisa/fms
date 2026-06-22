<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Document extends Model
{
    use HasFactory;

    protected $fillable = [
        'documentable_type', 'documentable_id', 'entity_id', 'storage_backend_config_id',
        'path', 'original_name', 'mime_type', 'size', 'checksum', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function backend(): BelongsTo
    {
        return $this->belongsTo(StorageBackendConfig::class, 'storage_backend_config_id');
    }
}
