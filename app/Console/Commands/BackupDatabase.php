<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class BackupDatabase extends Command
{
    protected $signature = 'backup:database {--keep=14 : Jumlah hari backup disimpan}';

    protected $description = 'Salin database SQLite ke storage/app/backups dan hapus backup lama';

    public function handle(): int
    {
        if (config('database.default') !== 'sqlite') {
            $this->error('Perintah ini hanya untuk database SQLite.');

            return self::FAILURE;
        }

        $source = config('database.connections.sqlite.database');

        if (! is_string($source) || ! is_file($source)) {
            $this->error("File database tidak ditemukan: {$source}");

            return self::FAILURE;
        }

        $directory = storage_path('app/backups');
        File::ensureDirectoryExists($directory);

        $target = $directory.DIRECTORY_SEPARATOR.'erp-'.now('Asia/Jakarta')->format('Ymd-His').'.sqlite';

        try {
            DB::statement('PRAGMA wal_checkpoint(FULL)');
        } catch (\Throwable) {
            // Database mungkin tidak memakai WAL; salinan langsung tetap aman.
        }

        if (! copy($source, $target) || filesize($target) === 0) {
            $this->error('Gagal menyalin database.');

            return self::FAILURE;
        }

        $keepDays = max(1, (int) $this->option('keep'));
        $expired = collect(File::glob($directory.DIRECTORY_SEPARATOR.'erp-*.sqlite') ?: [])
            ->filter(fn (string $file) => filemtime($file) < now()->subDays($keepDays)->getTimestamp());

        $expired->each(fn (string $file) => File::delete($file));

        $this->info('Backup dibuat: '.$target.' ('.number_format(filesize($target) / 1024, 1).' KB)');

        if ($expired->isNotEmpty()) {
            $this->line($expired->count().' backup lama dihapus.');
        }

        return self::SUCCESS;
    }
}
