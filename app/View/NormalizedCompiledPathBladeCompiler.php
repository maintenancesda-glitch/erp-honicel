<?php

namespace App\View;

use ErrorException;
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
     * Kompilasi view ke file compiled.
     *
     * `BladeCompiler::compile()` menulis hasil kompilasi lewat
     * `Filesystem::replace()`, yaitu `tempnam()` lalu `rename()` ke file
     * tujuan. Di Windows, `rename()` ke file yang sedang dipegang proses lain
     * (mis. thread Apache lain yang sedang meng-include file hasil kompilasi
     * yang sama) gagal dengan "Access is denied (code 5)" dan berubah jadi
     * `ErrorException`.
     *
     * Kegagalan itu aman diabaikan selama file tujuan sudah ada: artinya
     * thread lain berhasil menulis kompilasi yang sama (sumbernya juga sama),
     * sehingga kita cukup memakai hasil milik thread tersebut. Tanpa ini,
     * request Livewire yang datang bersamaan saat cache view masih kosong
     * akan berbalik 500.
     *
     * @param  string|null  $path
     * @return void
     *
     * @throws \Throwable
     */
    public function compile($path = null)
    {
        try {
            parent::compile($path);
        } catch (\Throwable $e) {
            if ($this->renameGagalKarenaSudahDitulisThreadLain($e)) {
                return;
            }

            throw $e;
        }
    }

    /**
     * Tentukan apakah kegagalan kompilasi hanya balapan penulisan antar
     * thread, bukan masalah nyata (view rusak, permission, dsb.).
     */
    private function renameGagalKarenaSudahDitulisThreadLain(\Throwable $e): bool
    {
        // Hanya kegagalan `rename()` yang kita abaikan; error kompilasi Blade
        // (mis. sintaks salah) tetap harus melempar.
        if (! $e instanceof ErrorException || ! str_starts_with($e->getMessage(), 'rename(')) {
            return false;
        }

        $path = $this->getPath();

        if (! is_string($path) || $path === '') {
            return false;
        }

        // File tujuan sudah ada => thread lain sudah menulis kompilasi yang
        // sama, jadi tidak ada yang perlu ditulis ulang.
        return $this->files->exists($this->getCompiledPath($path));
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
