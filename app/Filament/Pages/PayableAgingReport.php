<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AgingReport;
use App\Models\SupplierInvoice;
use App\Services\PaymentService;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

/**
 * Laporan Hutang (AP): tagihan supplier yang belum lunas beserta
 * umur tagihannya per kantong jatuh tempo (0-30 / 31-60 / 61-90 / >90).
 */
class PayableAgingReport extends Page
{
    use AgingReport;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-trending-down';

    protected static ?string $navigationGroup = 'Keuangan';

    protected static ?string $navigationLabel = 'Laporan Hutang';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Laporan Hutang (AP Aging)';

    protected static string $view = 'filament.pages.aging-report';

    /** Mengikuti izin dokumen tagihan supplier. */
    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_any_supplier_invoice') ?? false;
    }

    protected function unpaidDocuments(): Collection
    {
        return app(PaymentService::class)->unpaidSupplierInvoices();
    }

    public function partyLabel(): string
    {
        return 'Supplier';
    }

    public function partyOptions(): array
    {
        return SupplierInvoice::query()
            ->whereIn('status', ['UNPAID', 'PARTIALLY_PAID', 'OVERDUE'])
            ->with('supplier')
            ->get()
            ->mapWithKeys(fn (SupplierInvoice $invoice) => [
                (string) $invoice->supplier_id => $invoice->supplier?->name ?? 'Tanpa supplier',
            ])
            ->unique()
            ->all();
    }

    protected function partyName(object $document): string
    {
        return $document->supplier?->name ?? 'Tanpa supplier';
    }

    protected function reportTitle(): string
    {
        return 'Laporan Hutang (AP Aging)';
    }

    protected function exportPrefix(): string
    {
        return 'hutang';
    }
}
