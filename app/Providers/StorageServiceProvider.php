<?php

namespace App\Providers;

use Google\Client;
use Google\Cloud\Storage\StorageClient;
use Google\Service\Drive;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem as Flysystem;
use League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter;
use Masbug\Flysystem\GoogleDriveAdapter;
use Spatie\Dropbox\Client as DropboxClient;
use Spatie\FlysystemDropbox\DropboxAdapter;

/**
 * Registers the pluggable cloud storage drivers used by StorageBackendManager.
 * S3 and local ship with Laravel; Dropbox, GCS and Google Drive are wired here.
 * Each registration is guarded by class_exists so the app boots even if an
 * adapter package is not installed — adding a backend is driver registration
 * only, no caller changes.
 */
class StorageServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerDropbox();
        $this->registerGoogleCloudStorage();
        $this->registerGoogleDrive();
    }

    private function registerDropbox(): void
    {
        if (! class_exists(DropboxAdapter::class)) {
            return;
        }

        Storage::extend('dropbox', function ($app, array $config) {
            $adapter = new DropboxAdapter(new DropboxClient($config['authorization_token'] ?? ''));

            return new FilesystemAdapter(new Flysystem($adapter), $adapter, $config);
        });
    }

    private function registerGoogleCloudStorage(): void
    {
        if (! class_exists(GoogleCloudStorageAdapter::class)) {
            return;
        }

        Storage::extend('gcs', function ($app, array $config) {
            $client = new StorageClient(array_filter([
                'projectId' => $config['project_id'] ?? null,
                'keyFilePath' => $config['key_file'] ?? null,        // path to service-account JSON
                'keyFile' => $config['key_file_json'] ?? null,       // or the JSON as an array
            ]));

            $bucket = $client->bucket($config['bucket']);
            $adapter = new GoogleCloudStorageAdapter($bucket, $config['root'] ?? '');

            return new FilesystemAdapter(new Flysystem($adapter), $adapter, $config);
        });
    }

    private function registerGoogleDrive(): void
    {
        if (! class_exists(GoogleDriveAdapter::class)) {
            return;
        }

        Storage::extend('google_drive', function ($app, array $config) {
            $client = new Client;
            $client->setClientId($config['client_id'] ?? '');
            $client->setClientSecret($config['client_secret'] ?? '');
            $client->refreshToken($config['refresh_token'] ?? '');

            $service = new Drive($client);
            $adapter = new GoogleDriveAdapter($service, $config['folder'] ?? '/');

            return new FilesystemAdapter(new Flysystem($adapter), $adapter, $config);
        });
    }
}
