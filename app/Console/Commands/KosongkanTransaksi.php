<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Mengosongkan dokumen Pembelian & Penjualan supaya komputer baru mulai
 * dengan data transaksi nol, tanpa menyentuh master, stok, dan produksi.
 */
class KosongkanTransaksi extends Command
{
    /**
     * Urutan anak-dulu-supaya aman walau PRAGMA foreign_keys = ON.
     * Semua rujukan dari tabel di luar daftar ini bersifat nullOnDelete /
     * cascadeOnDelete, jadi work_orders (SPK), production_logs,
     * stock_movements, dan material_rolls tidak ikut terhapus.
     */
    private const TABLES = [
        // Piutang & Hutang (relasi morf `payable`).
        'payments',
        'supplier_invoices',
        // Alur Pembelian.
        'supplier_delivery_memo_items',
        'supplier_delivery_memos',
        'goods_receipt_items',
        'goods_receipts',
        'purchase_order_items',
        'purchase_orders',
        // Alur Penjualan.
        'quotation_items',
        'sales_order_items',
        'delivery_order_items',
        'invoices',
        'delivery_orders',
        'quotations',
        'sales_orders',
        'customer_purchase_order_items',
        'customer_purchase_orders',
    ];

    protected $signature = 'transaksi:kosongkan
        {--force : Tanpa konfirmasi}
        {--no-backup : Lewati pembuatan backup database}';

    protected $description = 'Kosongkan dokumen Pembelian & Penjualan (stok, roll, dan produksi tetap)';

    public function handle(): int
    {
        if (config('database.default') !== 'sqlite') {
            $this->error('Perintah ini hanya untuk database SQLite.');

            return self::FAILURE;
        }

        // Tampilkan file yang akan dikosongkan supaya tidak salah sasaran.
        $database = (string) config('database.connections.sqlite.database');
        $detail = is_file($database) ? number_format((int) filesize($database)).' byte' : 'dalam memori';
        $this->line('Database: <comment>'.$database.'</comment> ('.$detail.')');
        $this->newLine();

        if (! $this->option('force')
            && ! $this->confirm('Hapus SEMUA dokumen pembelian, penjualan, dan pembayaran?', false)) {
            $this->warn('Dibatalkan. Tidak ada data yang diubah.');

            return self::FAILURE;
        }

        // Backup dulu supaya masih bisa dikembalikan.
        if (! $this->option('no-backup') && $this->call('backup:database') !== self::SUCCESS) {
            $this->error('Backup gagal -- pengosongan DIBATALKAN.');

            return self::FAILURE;
        }

        $sebelum = collect(self::TABLES)
            ->mapWithKeys(fn (string $table) => [$table => (int) DB::table($table)->count()]);

        try {
            DB::transaction(function (): void {
                foreach (self::TABLES as $table) {
                    DB::table($table)->delete();
                }
            });
        } catch (\Throwable $e) {
            $this->error('Gagal mengosongkan, transaksi dibatalkan: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->table(
            ['Tabel', 'Baris dihapus'],
            $sebelum->map(fn (int $count, string $table) => [$table, $count])->values()->all()
        );
        $this->info('Selesai: '.number_format($sebelum->sum()).' baris dokumen dihapus.');

        $this->newLine();
        $this->line('Tabel yang TIDAK disentuh:');
        $this->line('  - Master : customers, suppliers, materials, products, units, production_lines, machines');
        $this->line('  - Akun   : users, roles, permissions');
        $this->line('  - Stok   : stock_movements, material_rolls');
        $this->line('  - Produksi: work_orders, work_order_materials, production_logs');

        return self::SUCCESS;
    }
}
