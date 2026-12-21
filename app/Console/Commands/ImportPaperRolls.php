<?php

namespace App\Console\Commands;

use App\Models\Material;
use App\Models\MaterialRoll;
use App\Models\Unit;
use App\Services\InventoryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Impor stok kertas per roll dari file Excel opname.
 *
 * Satu baris Excel = satu roll (kode roll, berat awal, sisa kg). Nama barang
 * dirapikan menjadi jenis kertas dengan lebar dan GSM:
 * "MEDIUM 1250 GSM 140" -> material "Medium 1250 GSM 140".
 * Saldo stok kertas disesuaikan lewat mutasi ADJUSTMENT (opname) agar sama
 * dengan total sisa roll. Aman dijalankan ulang (idempotent).
 */
class ImportPaperRolls extends Command
{
    protected $signature = 'paper:import-rolls
        {file : Path file Excel stok kertas}
        {--sheet=DESEMBER : Nama sheet yang dipakai}
        {--dry-run : Tampilkan ringkasan tanpa menyimpan ke database}';

    protected $description = 'Impor stok kertas per roll dari Excel dan sesuaikan saldo stok (opname)';

    private const TYPE_TITLES = [
        'MEDIUM' => 'Medium',
        'KRAFT' => 'Kraft',
        'CHIPBOARD' => 'Chipboard',
        'WHITE_KRAFT' => 'White Kraft',
        'TESTLINER' => 'Test Liner',
    ];

    private const TYPE_CODES = [
        'MEDIUM' => 'MED',
        'KRAFT' => 'KRF',
        'CHIPBOARD' => 'CHB',
        'WHITE_KRAFT' => 'WKR',
        'TESTLINER' => 'TST',
    ];

    /** Lebar bawaan bila nama barang tidak menyebut lebar (Chipboard lama). */
    private const DEFAULT_WIDTH_MM = 1250;

    public function handle(): int
    {
        $path = (string) $this->argument('file');
        $sheetName = (string) $this->option('sheet');
        $dryRun = (bool) $this->option('dry-run');

        if (! is_file($path)) {
            $this->error("File tidak ditemukan: {$path}");

            return self::FAILURE;
        }

        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getSheetByName($sheetName);

        if (! $sheet) {
            $this->error("Sheet '{$sheetName}' tidak ada. Pilihan: ".implode(', ', $spreadsheet->getSheetNames()));

            return self::FAILURE;
        }

        // formatData=false: ambil nilai mentah angka; format sel di file opname
        // memakai custom format "General KG" yang merusak angka bila diformat.
        $parsed = $this->parseSheet($sheet->toArray(null, true, false, false));

        $this->info(sprintf(
            'Baris data %d, roll unik %d (kode dobel dirapikan: %d), dilewati: %d (tanpa data %d, nama tidak dikenali %d, tanpa kode %d)',
            $parsed['rows'],
            count($parsed['rolls']),
            $parsed['duplicates'],
            $parsed['skipped_total'],
            $parsed['skipped_empty'],
            $parsed['skipped_name'],
            $parsed['skipped_code'],
        ));

        // Kelompokkan roll per jenis kertas (tipe + lebar + GSM).
        $groups = [];
        foreach ($parsed['rolls'] as $roll) {
            $groups[$roll['key']][] = $roll;
        }
        ksort($groups);

        $unit = Unit::query()->where('code', 'KG')->first()
            ?? Unit::query()->orderBy('id')->first();

        if (! $unit) {
            $this->error('Satuan KG belum ada di master satuan. Jalankan seeder master terlebih dahulu.');

            return self::FAILURE;
        }

        $summary = [];
        $keepMaterialIds = [];

        if (! $dryRun) {
            DB::beginTransaction();
        }

        try {
            foreach ($groups as $key => $rolls) {
                [$type, $width, $gsm] = explode('-', $key);
                $width = (int) $width;
                $gsm = (float) $gsm;

                $name = self::TYPE_TITLES[$type]." {$width} GSM ".(int) $gsm;
                $sku = 'KRT-'.self::TYPE_CODES[$type].'-'.(int) $gsm.'-'.$width;

                $material = Material::query()->where('name', $name)->first()
                    ?? Material::query()->where('sku', $sku)->first()
                    ?? new Material;

                $material->fill([
                    'sku' => $material->exists ? $material->sku : $sku,
                    'name' => $name,
                    'category' => 'PAPER_ROLL',
                    'paper_type' => $type,
                    'gsm' => $gsm,
                    'roll_width_mm' => $width,
                    'unit_id' => $unit->id,
                    'is_active' => true,
                ]);

                if (! $material->exists) {
                    $material->min_stock = 0;
                    $material->last_purchase_price = 0;
                    $material->avg_price = 0;
                }

                if (! $dryRun) {
                    $material->save();
                }

                $targetKg = 0.0;
                $created = 0;
                $updated = 0;

                foreach ($rolls as $roll) {
                    $sisa = $roll['sisa'];
                    $targetKg += $sisa;
                    $status = $sisa <= 0.0001 ? 'EMPTY' : 'AVAILABLE';
                    $existing = MaterialRoll::query()->where('roll_code', $roll['code'])->first();

                    if ($existing) {
                        $updated++;
                    } else {
                        $created++;
                    }

                    if (! $dryRun) {
                        MaterialRoll::query()->updateOrCreate(
                            ['roll_code' => $roll['code']],
                            [
                                'material_id' => $material->id,
                                'initial_weight_kg' => $roll['berat'],
                                'current_weight_kg' => $sisa,
                                'width_mm' => $width,
                                'status' => $status,
                            ]
                        );
                    }
                }

                if ($material->exists) {
                    $keepMaterialIds[] = $material->id;
                    $currentKg = $material->stockWeightKg();
                    $delta = round($targetKg - $currentKg, 4);

                    if (! $dryRun && abs($delta) > 0.00005) {
                        app(InventoryService::class)->record(
                            'MATERIAL',
                            $material->id,
                            'ADJUSTMENT',
                            $delta,
                            $delta,
                            $unit->id,
                            'OPNAME',
                            null,
                            null,
                            'Opname stok kertas sheet '.$sheetName.' (import roll): '.number_format($targetKg, 2, ',', '.').' kg'
                        );
                    }

                    $summary[] = [
                        $name,
                        count($rolls),
                        number_format($targetKg, 2, ',', '.'),
                        number_format($currentKg, 2, ',', '.'),
                        ($delta >= 0 ? '+' : '').number_format($delta, 2, ',', '.'),
                        $created,
                        $updated,
                    ];
                } else {
                    $summary[] = [
                        $name,
                        count($rolls),
                        number_format($targetKg, 2, ',', '.'),
                        '0,00',
                        '+'.number_format($targetKg, 2, ',', '.'),
                        count($rolls),
                        0,
                    ];
                }
            }

            // Material kertas lama (tanpa lebar / tanpa data roll) dinonaktifkan
            // dan saldo ledger-nya dinolkan agar stok kertas hanya dari data roll.
            $legacy = Material::query()
                ->where('category', 'PAPER_ROLL')
                ->when($keepMaterialIds !== [], fn ($query) => $query->whereNotIn('id', $keepMaterialIds))
                ->get();

            $legacyCount = 0;
            foreach ($legacy as $old) {
                $stock = $old->stockWeightKg();
                $legacyCount++;

                if (! $dryRun) {
                    if (abs($stock) > 0.00005) {
                        app(InventoryService::class)->record(
                            'MATERIAL',
                            $old->id,
                            'ADJUSTMENT',
                            -$stock,
                            -$stock,
                            $old->unit_id ?? $unit->id,
                            'OPNAME',
                            null,
                            null,
                            'Penyesuaian ke 0: stok kertas pindah ke master per lebar (sheet '.$sheetName.')'
                        );
                    }

                    $old->update(['is_active' => false]);
                }
            }

            if (! $dryRun) {
                DB::commit();
            }
        } catch (\Throwable $e) {
            if (! $dryRun) {
                DB::rollBack();
            }

            $this->error('Impor gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Jenis Kertas', 'Roll', 'Target (kg)', 'Stok Lama (kg)', 'Selisih/Opname (kg)', 'Roll Baru', 'Roll Update'],
            $summary
        );

        $this->info(sprintf(
            'Material kertas aktif: %d | Material lama dinonaktifkan: %d | Total roll unik: %d',
            count($summary),
            $legacyCount,
            count($parsed['rolls'])
        ));

        if ($dryRun) {
            $this->warn('Mode --dry-run: tidak ada data yang disimpan.');
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @return array{rows: int, rolls: array<string, array<string, mixed>>, duplicates: int, skipped_total: int, skipped_empty: int, skipped_name: int, skipped_code: int}
     */
    private function parseSheet(array $rows): array
    {
        $candidates = [];
        $counters = ['rows' => 0, 'duplicates' => 0, 'skipped_empty' => 0, 'skipped_name' => 0, 'skipped_code' => 0];

        foreach (array_slice($rows, 2) as $row) {
            $name = trim((string) ($row[1] ?? ''));
            $code = trim((string) ($row[2] ?? ''));
            $berat = $this->toNumber($row[3] ?? null);
            $sisa = $this->toNumber($row[7] ?? null);

            if ($name === '' && $code === '') {
                $counters['skipped_empty']++;

                continue;
            }

            // Baris judul ulang di dalam sheet.
            if (strtoupper($name) === 'NAMA BARANG' || strtoupper($code) === 'KODE ROLL') {
                $counters['skipped_empty']++;

                continue;
            }

            if ($code === '' || $code === '-') {
                $counters['skipped_code']++;

                continue;
            }

            $parsed = $this->parseName($name);

            if (! $parsed) {
                $counters['skipped_name']++;

                continue;
            }

            if ($berat === null && $sisa === null) {
                $counters['skipped_empty']++;

                continue;
            }

            $berat = max(0.0, (float) ($berat ?? $sisa));
            $sisaAkhir = (float) ($sisa ?? $berat);

            $counters['rows']++;
            [$type, $width, $gsm] = $parsed;

            $roll = [
                'key' => $type.'-'.$width.'-'.(int) $gsm,
                'code' => $code,
                'berat' => $berat,
                'sisa' => max(0.0, $sisaAkhir),
                'has_sisa' => $sisa !== null,
            ];

            if (isset($candidates[$code])) {
                $counters['duplicates']++;
                // Ambil baris terakhir yang punya isian sisa; bila tidak ada, baris terakhir.
                if ($roll['has_sisa'] || ! $candidates[$code]['has_sisa']) {
                    $candidates[$code] = $roll;
                }
            } else {
                $candidates[$code] = $roll;
            }
        }

        return [
            'rows' => $counters['rows'],
            'rolls' => $candidates,
            'duplicates' => $counters['duplicates'],
            'skipped_total' => $counters['skipped_empty'] + $counters['skipped_name'] + $counters['skipped_code'],
            'skipped_empty' => $counters['skipped_empty'],
            'skipped_name' => $counters['skipped_name'],
            'skipped_code' => $counters['skipped_code'],
        ];
    }

    /**
     * "MEDIUM 1250 GSM 140" -> ['MEDIUM', 1250, 140.0]
     *
     * @return array{0: string, 1: int, 2: float}|null
     */
    private function parseName(string $raw): ?array
    {
        $up = strtoupper($raw);
        $up = preg_replace('/\(.*?\)/', ' ', $up) ?? $up;
        $up = str_replace('.', ' ', $up);
        $up = preg_replace('/\b6SM\b/', 'GSM', $up) ?? $up;

        $type = match (true) {
            str_contains($up, 'CHIP') => 'CHIPBOARD',
            str_contains($up, 'WHITE') && str_contains($up, 'KRAFT') => 'WHITE_KRAFT',
            str_contains($up, 'TEST') => 'TESTLINER',
            str_contains($up, 'KRAFT') => 'KRAFT',
            str_contains($up, 'MEDIUM') => 'MEDIUM',
            default => null,
        };

        if (! $type) {
            return null;
        }

        $gsm = null;
        if (preg_match('/GSM\s*(\d{2,4})/', $up, $m)) {
            $gsm = (int) $m[1];
        } elseif (preg_match('/(\d{2,4})\s*GSM/', $up, $m)) {
            $gsm = (int) $m[1];
        }

        if (! $gsm) {
            return null;
        }

        $width = null;
        preg_match_all('/\d+/', $up, $numbers);
        foreach ($numbers[0] as $number) {
            $value = (int) $number;
            if ($value >= 500 && $value <= 3000 && $value !== $gsm) {
                $width = $value;
                break;
            }
        }

        return [$type, $width ?? self::DEFAULT_WIDTH_MM, (float) $gsm];
    }

    private function toNumber(mixed $value): ?float
    {
        if ($value === null || $value === '' || is_bool($value)) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = trim((string) $value);
        if ($text === '' || in_array($text, ['-', '—'], true)) {
            return null;
        }

        $text = str_replace([' ', ','], ['', '.'], $text);

        return is_numeric($text) ? (float) $text : null;
    }
}
