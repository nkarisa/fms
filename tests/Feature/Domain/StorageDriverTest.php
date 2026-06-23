<?php

namespace Tests\Feature\Domain;

use App\Domain\Storage\StorageBackendManager;
use App\Models\StorageBackendConfig;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StorageDriverTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('drivers')]
    public function test_pluggable_backends_build_a_filesystem_disk(string $driver, array $settings): void
    {
        $config = new StorageBackendConfig(['name' => 'T', 'driver' => $driver, 'settings' => $settings]);

        $this->assertInstanceOf(Filesystem::class, app(StorageBackendManager::class)->disk($config));
    }

    public static function drivers(): array
    {
        return [
            's3' => ['s3', ['key' => 'k', 'secret' => 's', 'region' => 'us-east-1', 'bucket' => 'b']],
            'dropbox' => ['dropbox', ['authorization_token' => 't']],
            'gcs' => ['gcs', ['bucket' => 'demo', 'project_id' => 'p']],
            'google_drive' => ['google_drive', ['client_id' => 'c', 'client_secret' => 's', 'refresh_token' => 'r']],
        ];
    }
}
