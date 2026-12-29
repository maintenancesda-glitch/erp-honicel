<?php

/**
 * Mengekstrak struktur UI semua Resource & Halaman Filament menjadi berkas
 * teks ringkas untuk keperluan penulisan panduan pengguna.
 *
 *   php scripts/panduan/ekstrak.php > scripts/panduan/ringkasan-resource.txt
 *
 * Yang diambil per file:
 *   - navigasi (grup, label menu, label model, urutan, ikon)
 *   - seluruh chain component yang memuat ::make('...')  (kolom & field)
 *   - seluruh chain aksi (Action::make / ->action()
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

/** Rapikan satu chain: satu baris, spasi bertumpuk dibuang. */
function chain(string $s): string
{
    $s = preg_replace('/\s+/', ' ', $s);
    $s = trim($s);
    // buang chain yang terlalu panjang (isi closure besar)
    if (strlen($s) > 420) {
        $s = substr($s, 0, 420).' …';
    }

    return $s;
}

foreach ($files as $file) {
    $nama = basename($file, '.php');
    $src = file_get_contents($file);

    echo "\n".str_repeat('=', 78)."\n";
    echo 'FILE: app/Filament/'.(str_contains($file, '/Resources/') ? 'Resources/' : 'Pages/').basename($file)."\n";
    echo str_repeat('=', 78)."\n";

    // --- 1. metadata navigasi ---
    foreach (['navigationGroup', 'navigationLabel', 'navigationSort', 'navigationIcon',
        'modelLabel', 'pluralModelLabel', 'slug', 'recordTitleAttribute', 'globalSearchableAttributes'] as $p) {
        if (preg_match('/protected static[^=]*?\$'.$p.'\s*=\s*([^;]+);/', $src, $m)) {
            printf("  %-24s %s\n", $p.':', chain($m[1]));
        }
    }
    if (preg_match('/class\s+(\w+)\s+extends\s+(\w+)/', $src, $m)) {
        printf("  %-24s %s extends %s\n", 'kelas:', $m[1], $m[2]);
    }

    // --- 2. component chain (kolom & field) ---
    $potong = preg_split('/;/', $src);
    $bagian = 'lainnya';
    foreach ($potong as $seg) {
        if (preg_match('/function\s+(table|form|header)\s*\(/', $seg)) {
            $bagian = $seg;
        }
        if (str_contains($seg, '::make(')) {
            $c = chain($seg);
            // hanya tampilkan chain yang relevan UI
            printf("  [%s] %s\n", $bagian === 'lainnya' ? '-' : 'form/table', $c);
        }
    }

    // --- 3. aksi ---
    if (preg_match_all('/(?:Action|CreateAction|EditAction|DeleteAction|ViewAction|Repeater)::make\(\s*[\'"]([^\'"]+)[\'"]\)([^;]*?)(?=;|$)/s', $src, $mm, PREG_SET_ORDER)) {
        echo "  -- aksi --\n";
        foreach ($mm as $a) {
            $sisa = chain($a[2]);
            printf("    make('%s')%s\n", $a[1], $sisa !== '' ? ' '.$sisa : '');
        }
    }

    // --- 4. method penting ---
    foreach (['canCreate', 'canEdit', 'canDelete', 'canViewAny', 'shouldRegisterNavigation', 'getNavigationBadge', 'getEloquentQuery'] as $meth) {
        if (preg_match('/function\s+'.$meth.'\s*\([^)]*\)[^{]*\{(.{0,300}?)\}/s', $src, $m)) {
            printf("  [metode] %s: %s\n", $meth, chain($m[1]));
        }
    }
}
