<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ProductionLogResource;
use App\Models\ProductionLog;
use App\Services\FinishedGoodsStockService;
use App\Services\QrCodeService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;

/**
 * Halaman tujuan QR batch: dibuka saat label batch dipindai.
 *
 * Alamatnya memakai nomor batch, bukan id, supaya yang tercetak di label sama
 * dengan yang dibaca manusia. Halaman ini tidak muncul di menu navigasi.
 */
class BatchDetail extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-qr-code';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Detail Batch Produksi';

    protected static string $view = 'filament.pages.batch-detail';

    public ?ProductionLog $record = null;

    public static function getRoutePath(): string
    {
        return '/batch/{batchNumber}';
    }

    public static function canAccess(): bool
    {
        return ProductionLogResource::canViewAny();
    }

    public function mount(string $batchNumber): void
    {
        $this->record = ProductionLog::query()
            ->with([
                'workOrder.product',
                'workOrder.productionLine',
                'workOrder.salesOrderItem.salesOrder.customer',
            ])
            ->where('batch_number', $batchNumber)
            ->firstOrFail();
    }

    public function getTitle(): string|Htmlable
    {
        return $this->record?->batch_number
            ? 'Batch '.$this->record->batch_number
            : 'Detail Batch Produksi';
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('label')
                ->label('Label QR 100×150 mm')
                ->icon('heroicon-o-printer')
                ->url(fn () => route('production-logs.label', $this->record))
                ->openUrlInNewTab(),
        ];
    }

    public function getSubheading(): string|Htmlable|null
    {
        if (! $this->record) {
            return null;
        }

        return 'Dibuka dari QR batch — identitas tetap hasil produksi beserta asal SPK-nya.';
    }

    /** URL batch ini, dipakai sebagai isi QR. */
    public function batchUrl(): string
    {
        return static::getUrl(['batchNumber' => $this->record?->batch_number]);
    }

    public function qrSvg(): string
    {
        return app(QrCodeService::class)->svg($this->batchUrl());
    }

    /**
     * @return Collection<int, array>
     */
    public function stockRows(): Collection
    {
        if (! $this->record) {
            return collect();
        }

        return app(FinishedGoodsStockService::class)->rowsFor($this->record);
    }
}
