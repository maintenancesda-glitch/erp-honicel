<?php

namespace App\Filament\Widgets;

use App\Models\CustomerPurchaseOrder;
use App\Models\Material;
use App\Models\StockMovement;
use Filament\Widgets\Widget;

/** Widget: tiga kotak ringkasan di dashboard (stok kertas, stok lem, PO terlewat). */
class DashboardStockSummaryWidget extends Widget
{
    protected static string $view = 'filament.widgets.dashboard-stock-summary';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = -2;

    /** @return array<int, array{label: string, value: string, warning: bool}> */
    public function getCardsProperty(): array
    {
        $paper = $this->stockFor('PAPER_ROLL');
        $glue = $this->stockFor('GLUE');
        $overduePo = $this->overduePoCount();

        return [
            [
                'label' => 'Stok Kertas',
                'value' => number_format($paper['stock'], 0, ',', '.').' kg',
                'warning' => $paper['warning'],
            ],
            [
                'label' => 'Stok Lem',
                'value' => number_format($glue['stock'], 0, ',', '.').' kg',
                'warning' => $glue['warning'],
            ],
            [
                'label' => 'PO Terlewat',
                'value' => number_format($overduePo, 0, ',', '.').' PO',
                'warning' => $overduePo > 0,
            ],
        ];
    }

    /** Saldo stok (kg) dari ledger untuk material aktif satu kategori, plus flag di bawah minimum. */
    private function stockFor(string $category): array
    {
        $materials = Material::query()
            ->where('category', $category)
            ->where('is_active', true);

        $materialIds = $materials->pluck('id');
        $minStock = (float) Material::query()->whereIn('id', $materialIds)->sum('min_stock');

        $in = (float) StockMovement::query()
            ->where('item_type', 'MATERIAL')
            ->whereIn('item_id', $materialIds)
            ->whereIn('type', ['IN', 'ADJUSTMENT', 'PRODUCTION_OUTPUT'])
            ->sum('weight_kg');

        $out = (float) StockMovement::query()
            ->where('item_type', 'MATERIAL')
            ->whereIn('item_id', $materialIds)
            ->whereIn('type', ['OUT', 'PRODUCTION_USE'])
            ->sum('weight_kg');

        $stock = max(0, $in - $out);
        $warning = $minStock > 0 ? $stock < $minStock : $stock <= 0;

        return ['stock' => $stock, 'warning' => $warning];
    }

    /** Jumlah PO Customer yang tanggal kirim dimintanya sudah lewat dan belum selesai. */
    private function overduePoCount(): int
    {
        return CustomerPurchaseOrder::query()
            ->whereNotNull('requested_delivery_date')
            ->whereDate('requested_delivery_date', '<', now()->toDateString())
            ->where(function ($query) {
                $query->whereNull('fulfillment_status')
                    ->orWhere('fulfillment_status', '!=', 'CLOSED');
            })
            ->where('status', '!=', 'CANCELLED')
            ->count();
    }
}
