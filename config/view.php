<?php

declare(strict_types=1);

$releaseConfig = is_file(__DIR__.'/release.php') ? require __DIR__.'/release.php' : [];
$releaseVersion = is_array($releaseConfig) ? (string) ($releaseConfig['version'] ?? '0') : '0';

return [

    /*
    |--------------------------------------------------------------------------
    | View Storage Paths
    |--------------------------------------------------------------------------
    */

    'paths' => [
        resource_path('views'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Compiled View Path
    |--------------------------------------------------------------------------
    |
    | Derlenmiş Blade şablonları sürüm alt klasörüne yazılır (storage/framework/views/v<sürüm>).
    | Böylece LiteSpeed / lsphp OPcache, yeni yayın sonrası aynı dosya yolundan
    | bayat derlenmiş Blade bayt kodu sunamaz (14 Aralık 2026, v36 düzeltmesi).
    */

    'compiled' => env(
        'VIEW_COMPILED_PATH',
        storage_path('framework/views/v'.$releaseVersion)
    ),

];
