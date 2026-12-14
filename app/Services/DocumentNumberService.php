<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DocumentNumberService
{
    private const PREFIXES = [
        'QT' => 'quotations',
        'SO' => 'sales_orders',
        'WO' => 'work_orders',
        'PO' => 'purchase_orders',
        'GR' => 'goods_receipts',
        'DO' => 'delivery_orders',
        'INV' => 'invoices',
        'MDP' => 'supplier_delivery_memos',
    ];

    /** Nomor dokumen berurutan: QTN/HNC/12/2026/0001. */
    public function generate(string $type): string
    {
        $type = strtoupper($type);
        $table = self::PREFIXES[$type] ?? 'quotations';
        $pattern = sprintf('%s/HNC/%s/%%', $type, now()->format('m/Y'));

        $lastNumber = DB::table($table)
            ->where('number', 'like', $pattern)
            ->orderByDesc('id')
            ->value('number');

        $sequence = 1;
        if ($lastNumber && Str::contains($lastNumber, '/')) {
            $sequence = ((int) Str::afterLast($lastNumber, '/')) + 1;
        }

        return sprintf('%s/%s/%s/%04d', $type, 'HNC', now()->format('m/Y'), $sequence);
    }
}
