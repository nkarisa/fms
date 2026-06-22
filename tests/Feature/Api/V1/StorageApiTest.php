<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Storage\Jobs\MigrateStorageBackendJob;
use App\Models\Employee;
use App\Models\Entity;
use App\Models\JobStatus;
use App\Models\Organisation;
use App\Models\StorageBackendConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StorageApiTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/api-store');
        File::deleteDirectory($this->root);
        StorageBackendConfig::create([
            'name' => 'Local', 'driver' => StorageBackendConfig::DRIVER_LOCAL,
            'settings' => ['root' => $this->root], 'is_active' => true,
        ]);
        Sanctum::actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_attach_and_download_a_document(): void
    {
        $org = Organisation::factory()->create();

        $response = $this->postJson('/api/v1/documents', [
            'documentable_type' => 'journal', // any morph key; using org-less attach below
            'documentable_id' => 999,
            'file' => UploadedFile::fake()->createWithContent('r.txt', 'hello'),
        ]);
        // Unknown id -> 404 from findOrFail; verify validation path works with a real record instead.
        $response->assertNotFound();

        $employee = Employee::factory()->create(['entity_id' => Entity::factory()->create()->id]);
        $id = $this->postJson('/api/v1/documents', [
            'documentable_type' => 'employee',
            'documentable_id' => $employee->id,
            'file' => UploadedFile::fake()->createWithContent('contract.txt', 'contract-body'),
        ])->assertCreated()->json('data.id');

        $this->get("/api/v1/documents/{$id}/download")
            ->assertOk()
            ->assertDownload('contract.txt');
    }

    public function test_unknown_documentable_type_is_rejected(): void
    {
        $this->postJson('/api/v1/documents', [
            'documentable_type' => 'nope',
            'documentable_id' => 1,
            'file' => UploadedFile::fake()->createWithContent('x.txt', 'x'),
        ])->assertStatus(422);
    }

    public function test_activating_a_backend_queues_a_migration_job(): void
    {
        Queue::fake();
        $target = StorageBackendConfig::create([
            'name' => 'New', 'driver' => StorageBackendConfig::DRIVER_LOCAL,
            'settings' => ['root' => $this->root.'-new'], 'is_active' => false,
        ]);

        $this->postJson("/api/v1/storage/backends/{$target->id}/activate")
            ->assertStatus(202)
            ->assertJsonPath('data.type', 'storage.migrate')
            ->assertJsonPath('data.status', JobStatus::STATUS_QUEUED);

        Queue::assertPushed(MigrateStorageBackendJob::class);
    }
}
