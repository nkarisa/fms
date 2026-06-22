<?php

namespace App\Providers;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem as Flysystem;
use Spatie\Dropbox\Client as DropboxClient;
use Spatie\FlysystemDropbox\DropboxAdapter;

/**
 * Registers the pluggable cloud storage drivers used by StorageBackendManager.
 * S3 and local ship with Laravel; Dropbox is wired here. GCS and Google Drive
 * activate the same way once their flysystem adapter packages are installed —
 * adding a backend is driver registration only, no caller changes.
 */
class StorageServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Storage::extend('dropbox', function ($app, array $config) {
            $adapter = new DropboxAdapter(new DropboxClient($config['authorization_token'] ?? ''));

            return new FilesystemAdapter(new Flysystem($adapter), $adapter, $config);
        });
    }
}
