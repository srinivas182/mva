<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    // Sprint 15A: where MVA's own database backups go (in production an S3 disk in an Indian region).
    'backup_disk' => env('BACKUP_DISK', 'local'),
    // Sprint 26D: backups are encrypted with their own key, and copied to an off-site disk that
    // cannot delete or change them (an S3 bucket with Object Lock in a separate account).
    'backup_key' => env('BACKUP_KEY'),
    'backup_offsite_disk' => env('BACKUP_OFFSITE_DISK'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
        ],

        // Shared with the AI & media service (same MEDIA_ROOT): narration, renders, lesson videos.
        'media' => [
            'driver' => 'local',
            'root' => env('MEDIA_ROOT', storage_path('app/media')),
            'serve' => false,
            'throw' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
        ],

        // Sprint 26D: off-site backup copies. A bucket in a SEPARATE account with Object Lock
        // (compliance mode, e.g. 35 days) and a key that can only write: this server cannot delete them.
        'offsite' => [
            'driver' => 's3',
            'key' => env('OFFSITE_ACCESS_KEY_ID'),
            'secret' => env('OFFSITE_SECRET_ACCESS_KEY'),
            'region' => env('OFFSITE_REGION', 'ap-south-1'),
            'bucket' => env('OFFSITE_BUCKET'),
            'endpoint' => env('OFFSITE_ENDPOINT'),
            'use_path_style_endpoint' => env('OFFSITE_PATH_STYLE', false),
            'throw' => true,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
