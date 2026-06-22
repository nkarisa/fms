<?php

namespace App\Domain\Storage;

use App\Models\StorageBackendConfig;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Resolves the configured storage backend into a Laravel Filesystem disk. Domain
 * code never references a concrete cloud SDK — it asks the manager for the active
 * disk (or a specific config's disk, used during migration). Adding a backend is
 * a new driver mapping here + its flysystem adapter package; no caller changes.
 */
class StorageBackendManager
{
    public function active(): Filesystem
    {
        $config = StorageBackendConfig::active();

        if (! $config) {
            return Storage::disk(config('filesystems.default'));
        }

        return $this->disk($config);
    }

    public function disk(StorageBackendConfig $config): Filesystem
    {
        return Storage::build($this->diskConfig($config));
    }

    /** Disk a document currently lives on (null config id = default local disk). */
    public function diskForConfigId(?int $configId): Filesystem
    {
        if ($configId === null) {
            return Storage::disk(config('filesystems.default'));
        }

        return $this->disk(StorageBackendConfig::findOrFail($configId));
    }

    /**
     * @return array<string, mixed>
     */
    private function diskConfig(StorageBackendConfig $config): array
    {
        $s = $config->settings ?? [];

        return match ($config->driver) {
            StorageBackendConfig::DRIVER_LOCAL => [
                'driver' => 'local',
                'root' => $s['root'] ?? storage_path('app/documents'),
            ],
            StorageBackendConfig::DRIVER_S3 => [
                'driver' => 's3',
                'key' => $s['key'] ?? null,
                'secret' => $s['secret'] ?? null,
                'region' => $s['region'] ?? null,
                'bucket' => $s['bucket'] ?? null,
                'endpoint' => $s['endpoint'] ?? null,
                'use_path_style_endpoint' => $s['use_path_style_endpoint'] ?? false,
            ],
            StorageBackendConfig::DRIVER_DROPBOX => [
                'driver' => 'dropbox',
                'authorization_token' => $s['authorization_token'] ?? null,
            ],
            StorageBackendConfig::DRIVER_GCS => $this->requirePackage('gcs', $s),
            StorageBackendConfig::DRIVER_GOOGLE_DRIVE => $this->requirePackage('google_drive', $s),
            default => throw new RuntimeException("Unsupported storage driver [{$config->driver}]."),
        };
    }

    /**
     * GCS and Google Drive activate once their flysystem adapter package is
     * installed and a driver is registered via Storage::extend
     * (StorageServiceProvider). Settings pass straight through to that driver.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function requirePackage(string $driver, array $settings): array
    {
        return array_merge(['driver' => $driver], $settings);
    }
}
