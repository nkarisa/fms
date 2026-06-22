<?php

namespace App\Domain\Storage;

use App\Models\Document;
use App\Models\StorageBackendConfig;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Stores file contents on the active storage backend and records a Document
 * attached to a record. Records the sha256 checksum and size for later
 * migration verification.
 */
class StoreDocument
{
    public function __construct(private StorageBackendManager $backends) {}

    public function handle(
        Model $documentable,
        string $contents,
        string $originalName,
        ?string $mimeType = null,
        ?int $entityId = null,
        ?int $userId = null,
    ): Document {
        $active = StorageBackendConfig::active();
        $path = 'documents/'.Str::uuid().'/'.$originalName;

        $this->backends->active()->put($path, $contents);

        return $documentable->morphMany(Document::class, 'documentable')->create([
            'entity_id' => $entityId,
            'storage_backend_config_id' => $active?->id,
            'path' => $path,
            'original_name' => $originalName,
            'mime_type' => $mimeType,
            'size' => strlen($contents),
            'checksum' => hash('sha256', $contents),
            'uploaded_by' => $userId,
        ]);
    }
}
