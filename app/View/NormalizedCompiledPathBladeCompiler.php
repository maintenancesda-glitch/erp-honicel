<?php

namespace App\View;

use Illuminate\View\Compilers\BladeCompiler;

/**
 * Blade compiler yang menormalisasi path sumber view sebelum di-hash menjadi
 * nama file compiled.
 *
 * Masalah yang diselesaikan (khusus Windows):
 * - `view:cache` mengompilasi view memakai `SplFileInfo::getRealPath()`, mis.
 *   `D:\...\resources\views\filament\pages\toko.blade.php` (semua backslash,
 *   `..` sudah diselesaikan).
 * - Render runtime memakai hasil gabungan `FileViewFinder`, yaitu
 *   `realpath(dir).'/'.namaViewDenganSlashMaju`, mis.
 *   `D:\...\resources/views/filament/pages/toko.blade.php` (separator campur).
 *
 * Karena `Compiler::getCompiledPath()` meng-hash string path mentah, kedua
 * bentuk tersebut menghasilkan nama file compiled yang berbeda. Akibatnya hasil
 * `view:cache` tidak pernah terbaca saat runtime, sehingga setiap request
 * mengompilasi ulang seluruh view secara bersamaan — balapan `rename()` di
 * Windows berakhir dengan `Access is denied` dan HTTP 500 pada request
 * Livewire (`livewire/update`).
 *
 * Menyamakan keduanya lewat `realpath()` + satu jenis separator membuat hasil
 * `view:cache` selalu dapat dipakai runtime (dan sebaliknya).
 */
class NormalizedCompiledPathBladeCompiler extends BladeCompiler
{
    /**
     * @param  string  $path
     * @return string
     */
    public function getCompiledPath($path)
    {
        return parent::getCompiledPath($this->normalizePath($path));
    }

    /**
     * @param  mixed  $path
     * @return mixed
     */
    private function normalizePath($path)
    {
        if (! is_string($path) || $path === '') {
            return $path;
        }

        $realPath = realpath($path);

        return str_replace('\\', '/', $realPath !== false ? $realPath : $path);
    }
}
