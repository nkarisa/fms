<?php

namespace App\Domain\Storage;

use App\Models\Document;
use App\Models\StorageBackendConfig;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Migrates all stored files to a target backend when the configured backend is
 * switched (FR-DOC-2a). For each document: copy → verify (size + sha256) →
 * re-point the reference. Source files are RETAINED (FR-DOC-2b) — cleanup of the
 * old backend is a separate explicit admin action.
 *
 * Idempotent and resumable: documents already on the target are skipped, so a
 * re-run after interruption only finishes the remainder.
 */
class MigrateStorageBackend
{
    public function __construct(private StorageBackendManager $backends) {}

    /**
     * @return array{migrated: int, skipped: int, total: int}
     */
    public function handle(StorageBackendConfig $target): array
    {
        $this->activate($target);

        $targetDisk = $this->backends->disk($target);
        $migrated = 0;
        $skipped = 0;
        $total = 0;

        Document::query()->orderBy('id')->each(function (Document $document) use ($target, $targetDisk, &$migrated, &$skipped, &$total) {
            $total++;

            if ($document->storage_backend_config_id === $target->id) {
                $skipped++; // already on target (resumable)

                return;
            }

            $contents = $this->backends->diskForConfigId($document->storage_backend_config_id)->get($document->path);
            $targetDisk->put($document->path, $contents);

            $this->verify($targetDisk, $document, $contents);

            // Re-point the reference only after verification; keep the source file.
            $document->update(['storage_backend_config_id' => $target->id]);
            $migrated++;
        });

        return ['migrated' => $migrated, 'skipped' => $skipped, 'total' => $total];
    }

    private function verify($disk, Document $document, string $contents): void
    {
        $copied = $disk->get($document->path);

        if ($copied === null || strlen($copied) !== strlen($contents) || hash('sha256', $copied) !== $document->checksum) {
            throw new RuntimeException("Verification failed migrating document #{$document->id}; source retained.");
        }
    }

    private function activate(StorageBackendConfig $target): void
    {
        DB::transaction(function () use ($target) {
            StorageBackendConfig::where('id', '!=', $target->id)->update(['is_active' => false]);
            $target->update(['is_active' => true]);
        });
    }
}
