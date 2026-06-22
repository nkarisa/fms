<?php

namespace Tests\Feature\Domain;

use App\Domain\Storage\MigrateStorageBackend;
use App\Domain\Storage\StorageBackendManager;
use App\Domain\Storage\StoreDocument;
use App\Models\Document;
use App\Models\Organisation;
use App\Models\StorageBackendConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class StorageBackendTest extends TestCase
{
    use RefreshDatabase;

    private string $oldRoot;

    private string $newRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->oldRoot = storage_path('framework/testing/store-old');
        $this->newRoot = storage_path('framework/testing/store-new');
        File::deleteDirectory($this->oldRoot);
        File::deleteDirectory($this->newRoot);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->oldRoot);
        File::deleteDirectory($this->newRoot);
        parent::tearDown();
    }

    private function backend(string $name, string $root, bool $active = false): StorageBackendConfig
    {
        return StorageBackendConfig::create([
            'name' => $name,
            'driver' => StorageBackendConfig::DRIVER_LOCAL,
            'settings' => ['root' => $root],
            'is_active' => $active,
        ]);
    }

    public function test_store_document_writes_to_active_backend_with_checksum(): void
    {
        $old = $this->backend('Old', $this->oldRoot, active: true);
        $org = Organisation::factory()->create();

        $doc = app(StoreDocument::class)->handle($org, 'hello world', 'note.txt', 'text/plain');

        $this->assertSame($old->id, $doc->storage_backend_config_id);
        $this->assertSame(hash('sha256', 'hello world'), $doc->checksum);
        $this->assertTrue(app(StorageBackendManager::class)->disk($old)->exists($doc->path));
    }

    public function test_switching_backend_migrates_files_and_retains_source(): void
    {
        $old = $this->backend('Old', $this->oldRoot, active: true);
        $new = $this->backend('New', $this->newRoot);
        $org = Organisation::factory()->create();

        $doc = app(StoreDocument::class)->handle($org, 'receipt-contents', 'receipt.pdf', 'application/pdf');

        $summary = app(MigrateStorageBackend::class)->handle($new);

        $this->assertSame(['migrated' => 1, 'skipped' => 0, 'total' => 1], $summary);

        $doc->refresh();
        $this->assertSame($new->id, $doc->storage_backend_config_id);
        $this->assertTrue($new->fresh()->is_active);
        $this->assertFalse($old->fresh()->is_active);

        // File present on the new backend, and RETAINED on the old (not deleted).
        $this->assertTrue(app(StorageBackendManager::class)->disk($new)->exists($doc->path));
        $this->assertTrue(app(StorageBackendManager::class)->disk($old)->exists($doc->path));
    }

    public function test_migration_is_idempotent_and_resumable(): void
    {
        $this->backend('Old', $this->oldRoot, active: true);
        $new = $this->backend('New', $this->newRoot);
        $org = Organisation::factory()->create();
        app(StoreDocument::class)->handle($org, 'a', 'a.txt');
        app(StoreDocument::class)->handle($org, 'b', 'b.txt');

        app(MigrateStorageBackend::class)->handle($new);
        $second = app(MigrateStorageBackend::class)->handle($new);

        // Re-run migrates nothing; everything already on target.
        $this->assertSame(['migrated' => 0, 'skipped' => 2, 'total' => 2], $second);
        $this->assertSame(2, Document::where('storage_backend_config_id', $new->id)->count());
    }
}
