<?php

/**
 * Daftar field/kolom ringkas per file Resource & Page Filament.
 *
 *   php scripts/panduan/ekstrak-field.php > scripts/panduan/daftar-field.txt
 *
 * Untuk setiap pemakaian ::make('x') dicetak: kunci, label, tanda wajib,
 * default, dan helperText — dipakai sebagai bahan menulis panduan pengguna.
 */
$root = dirname(__DIR__, 2);
$dirs = [$root.'/app/Filament/Resources', $root.'/app/Filament/Pages'];

$files = [];
foreach ($dirs as $dir) {
    foreach (glob($dir.'/*.php') ?: [] as $f) {
        $files[] = $f;
    }
}
sort($files);

function ambil(string $teks, string $pola, ?string $fallback = null): ?string
{
    if (preg_match($pola, $teks, $m)) {
        $h = $m[1];
        $h = preg_replace('/\s+/', ' ', $h);

        return mb_substr($h, 0, 140);
    }

    return $fallback;
}

foreach ($files as $file) {
    $src = file_get_contents($file);
    $nama = str_replace([$root.'/app/Filament/', '.php'], ['', ''], $file);

    echo "\n### {$nama}\n";

    // semua posisi make('x')
    preg_match_all("/::make\\(\\s*'([^']+)'\\s*\\)/", $src, $mm, PREG_OFFSET_CAPTURE);
    if (! $mm[1]) {
        echo "  (tidak ada field/kolom)\n";

        continue;
    }

    $terlihat = [];
    foreach ($mm[1] as $i => [$kunci, $pos]) {
        // potongan teks dari make() ini sampai make() berikutnya
        $awal = $pos;
        $akhir = $i + 1 < count($mm[1]) ? $mm[1][$i + 1][1] : strlen($src);
        $potong = substr($src, $awal, min($akhir - $awal, 700));

        // lewati yang ada di dalam komentar
        if (preg_match('/^\s*\*/', substr($src, max(0, $pos - 3), 3))) {
            continue;
        }

        $label = ambil($potong, '/->label\(\s*(?:fn[^)]*?=>\s*)?[\'"]([^\'"]*)[\'"]/s');
        $wajib = (bool) preg_match('/->required\s*\(/', $potong);
        $default = ambil($potong, '/->default\(\s*[\'"]?([^\'")]{1,60})/');
        $helper = ambil($potong, '/->helperText\(\s*[\'"]([^\'"]*)[\'"]/s');

        $baris = "  - `{$kunci}`";
        if ($label !== null) {
            $baris .= " → **{$label}**";
        }
        $baris .= $wajib ? ' *(wajib)*' : '';
        if ($default !== null && $default !== '' && ! str_contains($default, 'fn')) {
            $baris .= " (default: {$default})";
        }
        if ($helper !== null) {
            $baris .= " — {$helper}";
        }

        // hindari duplikat (form & table memakai kunci sama)
        $kunciUnik = $kunci.'|'.($label ?? '');
        if (isset($terlihat[$kunciUnik])) {
            continue;
        }
        $terlihat[$kunciUnik] = true;
        echo $baris."\n";
    }
}
