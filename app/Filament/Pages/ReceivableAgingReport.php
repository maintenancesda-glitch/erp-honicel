<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AgingReport;
use App\Models\Invoice;
use App\Services\PaymentService;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

/**
 * Laporan Piutang (AR): tagihan customer yang belum lunas beserta
 * umur tagihannya per kantong jatuh tempo (0-30 / 31-60 / 61-90 / >90).
 */
class ReceivableAgingReport extends Page
{
    use AgingReport;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-trending-up';

    protected static ?string $navigationGroup = 'Keuangan';

    protected static ?string $navigationLabel = 'Laporan Piutang';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Laporan Piutang (AR Aging)';

    protected static string $view = 'filament.pages.aging-report';

    /** Mengikuti izin dokumen invoice — bukan role laporan khusus. */
    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_any_invoice') ?? false;
    }

    protected function unpaidDocuments(): Collection
    {
        return app(PaymentService::class)->unpaidInvoices();
    }

    public function partyLabel(): string
    {
        return 'Customer';
    }

    public function partyOptions(): array
    {
        return Invoice::query()
            ->whereIn('status', ['UNPAID', 'PARTIALLY_PAID', 'OVERDUE'])
            ->with('customer')
            ->get()
            ->mapWithKeys(fn (Invoice $invoice) => [
                (string) $invoice->customer_id => $invoice->customer?->name ?? 'Tanpa customer',
            ])
            ->unique()
            ->all();
    }

    protected function partyName(object $document): string
    {
        return $document->customer?->name ?? 'Tanpa customer';
    }

    protected function reportTitle(): string
    {
        return 'Laporan Piutang (AR Aging)';
    }

    protected function exportPrefix(): string
    {
        return 'piutang';
    }
}
