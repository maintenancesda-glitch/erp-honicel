<?php

require __DIR__.'/../vendor/autoload.php';

// Catatan: server produksi memakai config cache (bootstrap/cache/config.php).
// Cache tersebut membuat variabel env dari phpunit.xml (APP_ENV=testing,
// DB_DATABASE=:memory:, CACHE_STORE=array, dll) DIABAIKAN — akibatnya test
// berjalan seolah production: perintah artisan minta konfirmasi dan, yang
// paling berbahaya, koneksi database menunjuk file database produksi.
//
// Karena itu config cache disimpan sementara lalu dihapus SEBELUM test
// berjalan, dan dikembalikan otomatis setelah seluruh test selesai
// (register_shutdown_function). Produksi tetap memakai cache-nya seperti biasa.
$cacheFile = __DIR__.'/../bootstrap/cache/config.php';
$savedConfigCache = is_file($cacheFile) ? file_get_contents($cacheFile) : null;

if ($savedConfigCache !== null) {
    unlink($cacheFile);
}

register_shutdown_function(function () use ($cacheFile, $savedConfigCache) {
    if ($savedConfigCache !== null && ! is_file($cacheFile)) {
        file_put_contents($cacheFile, $savedConfigCache);
    }
});
