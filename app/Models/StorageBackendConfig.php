<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StorageBackendConfig extends Model
{
    use HasFactory;

    public const DRIVER_LOCAL = 'local';

    public const DRIVER_S3 = 's3';

    public const DRIVER_GCS = 'gcs';

    public const DRIVER_DROPBOX = 'dropbox';

    public const DRIVER_GOOGLE_DRIVE = 'google_drive';

    protected $fillable = ['name', 'driver', 'settings', 'is_active'];

    protected function casts(): array
    {
        return [
            'settings' => 'encrypted:array',
            'is_active' => 'boolean',
        ];
    }

    public static function active(): ?self
    {
        return static::where('is_active', true)->first();
    }
}
