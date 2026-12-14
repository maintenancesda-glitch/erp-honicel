<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasGuardedDelete;
use App\Filament\Concerns\RecalculatesHoneycombItem;
use App\Filament\Resources\QuotationResource\Pages;
use App\Models\Material;
use App\Models\Quotation;
use App\Services\DocumentNumberService;
use App\Services\QuotationService;
use App\Services\SalesOrderService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class QuotationResource extends Resource
{
    use HasGuardedDelete;

    use RecalculatesHoneycombItem;

    protected static ?string $model = Quotation::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationGroup = 'Penjualan';

    protected static ?string $navigationLabel = 'Quotation & HPP';

    protected static ?string $modelLabel = 'Quotation';

    protected static ?string $pluralModelLabel = 'Quotation';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Data Quotation')->columns(4)->schema([
                Forms\Components\TextInput::make('number')->label('No. Quotation')
                    ->default(fn () => app(DocumentNumberService::class)->generate('QT'))
                    ->required()->unique(ignoreRecord: true),
                Forms\Components\Select::make('customer_id')->label('Customer')
                    ->relationship('customer', 'name')->searchable()->preload()->required(),
                Forms\Components\DatePicker::make('quote_date')->label('Tanggal')->default(now())->required(),
                Forms\Components\DatePicker::make('valid_until')->label('Berlaku Sampai')->default(now()->addDays(30)),
                Forms\Components\Select::make('status')->label('Status')->options([
                    'DRAFT' => 'Draft',
                    'SENT' => 'Terkirim',
                    'ACCEPTED' => 'Diterima',
                    'REJECTED' => 'Ditolak',
                    'CONVERTED' => 'Sudah Jadi SO',
                ])->default('DRAFT')->required(),
                Forms\Components\TextInput::make('discount_percentage')->label('Diskon (%)')->numeric()->default(0)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => static::updateQuotationTotals($get, $set)),
                Forms\Components\TextInput::make('tax_percentage')->label('PPN (%)')->numeric()->default(11)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => static::updateQuotationTotals($get, $set)),
                Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpan(2),
            ]),

            Forms\Components\Repeater::make('items')
                ->relationship()
                ->label('Item & Spesifikasi Teknis')
                ->columns(12)
                ->columnSpanFull()
                ->defaultItems(1)
                ->collapsible()
                ->itemLabel(fn (array $state) => ($state['description'] ?? 'Item').' — '.($state['quantity'] ?? 0).' '.($state['unit'] ?? ''))
                ->schema([
                    Forms\Components\TextInput::make('description')->label('Deskripsi')->required()->columnSpan(6)
                        ->helperText('Terisi otomatis dari spesifikasi di bawah (masih bisa diubah manual).'),
                    Forms\Components\Select::make('product_category')->label('Kategori Produk')->columnSpan(3)
                        ->options([
                            'CORE' => 'Honeycomb Core',
                            'BOARD' => 'Honeycomb Board',
                            'PALLET' => 'Paper Pallet',
                            'EDGE_PROTECTOR' => 'Edge Protector / Siku',
                            'DIE_CUT' => 'Die-Cut Packaging',
                            'PAPAN_KECIL' => 'Papan Potong Kecil',
                        ])->default('BOARD')->required()->live()
                        ->afterStateUpdated(function (Get $get, Set $set, ?string $state) {
                            // Satuan mengikuti kategori produk (prototipe: Honeycomb m², Assembling Set, lainnya Pcs).
                            $set('unit', match ($state) {
                                'CORE' => 'M2',
                                'PALLET' => 'SET',
                                default => 'PCS',
                            });

                            static::recalculateItem($get, $set);
                        }),
                    Forms\Components\Select::make('product_id')->label('Produk (opsional)')->columnSpan(3)
                        ->relationship('product', 'name')->searchable()->preload(),

                    Forms\Components\Select::make('cell_code')->label('Kode Cell')->columnSpan(2)
                        ->options(collect(config('honeycomb.cells'))->mapWithKeys(
                            fn ($cell) => [$cell['code'] => "{$cell['code']} ({$cell['cell_size_mm']} mm)"]
                        )->all())->default('BL')->live()
                        ->afterStateUpdated(function (Get $get, Set $set, ?string $state) {
                            $cell = config("honeycomb.cells.{$state}");
                            if ($cell) {
                                $set('cell_size_mm', $cell['cell_size_mm']);
                            }
                            static::recalculateItem($get, $set);
                        }),
                    Forms\Components\TextInput::make('cell_size_mm')->label('Ukuran Cell (mm)')->numeric()->columnSpan(2)->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),
                    Forms\Components\TextInput::make('length_mm')->label('Panjang (mm)')->numeric()->columnSpan(2)->live(onBlur: true)
                        ->required(fn (Get $get) => $get('product_category') !== 'CORE')
                        ->disabled(fn (Get $get) => $get('product_category') === 'CORE')
                        ->dehydrated()
                        ->helperText(fn (Get $get) => $get('product_category') === 'CORE' ? 'Honeycomb Core dijual per m² — panjang tidak dipakai.' : null)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),
                    Forms\Components\TextInput::make('width_mm')->label('Lebar (mm)')->numeric()->columnSpan(2)->live(onBlur: true)
                        ->required(fn (Get $get) => ! in_array($get('product_category'), ['CORE', 'EDGE_PROTECTOR'], true))
                        ->disabled(fn (Get $get) => in_array($get('product_category'), ['CORE', 'EDGE_PROTECTOR'], true))
                        ->dehydrated()
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),
                    Forms\Components\TextInput::make('thickness_mm')->label('Tebal (mm)')->numeric()->required()->columnSpan(2)->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),
                    Forms\Components\TextInput::make('roll_width_mm')->label('Lebar Roll (mm)')->numeric()->default(1300)->columnSpan(2)->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),

                    Forms\Components\Select::make('core_paper_material_id')
                        ->label(fn (Get $get) => $get('product_category') === 'EDGE_PROTECTOR' ? 'Kertas Chip/Inti' : 'Kertas Core/Medium')
                        ->columnSpan(4)
                        ->options(fn () => Material::query()->where('category', 'PAPER_ROLL')
                            ->orderBy('name')->get()->mapWithKeys(
                                fn (Material $m) => [$m->id => $m->name.' — '.$m->gsm.' GSM']
                            ))
                        ->searchable()->required()->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),
                    Forms\Components\Select::make('top_paper_material_id')
                        ->label(fn (Get $get) => $get('product_category') === 'EDGE_PROTECTOR' ? 'Kertas Linear (Luar)' : 'Kertas Atas (Top)')
                        ->hidden(fn (Get $get) => $get('product_category') === 'CORE')
                        ->columnSpan(4)
                        ->options(fn () => Material::query()->where('category', 'PAPER_ROLL')
                            ->orderBy('name')->get()->mapWithKeys(
                                fn (Material $m) => [$m->id => $m->name.' — '.$m->gsm.' GSM']
                            ))
                        ->searchable()->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),
                    Forms\Components\Select::make('bottom_paper_material_id')->label('Kertas Bawah (Bottom)')->columnSpan(4)
                        ->hidden(fn (Get $get) => in_array($get('product_category'), ['CORE', 'EDGE_PROTECTOR'], true))
                        ->options(fn () => Material::query()->where('category', 'PAPER_ROLL')
                            ->orderBy('name')->get()->mapWithKeys(
                                fn (Material $m) => [$m->id => $m->name.' — '.$m->gsm.' GSM']
                            ))
                        ->searchable()->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),

                    Forms\Components\Select::make('glue_material_id')->label('Lem')->columnSpan(4)
                        ->options(fn () => Material::query()->where('category', 'GLUE')
                            ->orderBy('name')->pluck('name', 'id'))
                        ->searchable()->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),
                    Forms\Components\TextInput::make('quantity')->label('Qty')->numeric()->required()->default(1)->columnSpan(2)->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),
                    Forms\Components\Select::make('unit')->label('Satuan')->columnSpan(2)
                        ->options(['PCS' => 'Pcs', 'SET' => 'Set', 'M2' => 'm²', 'METER' => 'Meter', 'LAYER' => 'Layer', 'PALLET' => 'Pallet'])
                        ->default('PCS')->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),
                    Forms\Components\TextInput::make('waste_percentage')->label('Waste (%)')->numeric()->default(10)->columnSpan(2)->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),
                    Forms\Components\TextInput::make('component_per_set')->label('Komponen/Set')->numeric()->default(1)->columnSpan(2)->live(onBlur: true)
                        ->visible(fn (Get $get) => $get('product_category') === 'PALLET')
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),
                    Forms\Components\TextInput::make('side_a_mm')->label('Sisi A (mm)')->numeric()->default(50)->columnSpan(2)->live(onBlur: true)
                        ->visible(fn (Get $get) => $get('product_category') === 'EDGE_PROTECTOR')
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),
                    Forms\Components\TextInput::make('side_b_mm')->label('Sisi B (mm)')->numeric()->default(50)->columnSpan(2)->live(onBlur: true)
                        ->visible(fn (Get $get) => $get('product_category') === 'EDGE_PROTECTOR')
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),

                    Forms\Components\Placeholder::make('calc_preview')->columnSpanFull()
                        ->label('Hasil Kalkulasi Otomatis')
                        ->content(fn (Get $get) => new HtmlString(
                            view('filament.calculator-summary', [
                                'core' => (float) $get('est_core_weight_kg'),
                                'skin' => (float) $get('est_skin_weight_kg'),
                                'glue' => (float) $get('est_glue_weight_kg'),
                                'total' => (float) $get('est_total_weight_kg'),
                                'hpp' => (float) $get('est_hpp_per_pcs'),
                                'manHours' => (float) $get('est_man_hours'),
                                'lead' => (float) $get('est_lead_time_hours'),
                            ])->render()
                        )),

                    Forms\Components\TextInput::make('est_core_weight_kg')->label('Berat Core (kg)')->numeric()->disabled()->dehydrated()->columnSpan(2),
                    Forms\Components\TextInput::make('est_skin_weight_kg')->label('Berat Skin (kg)')->numeric()->disabled()->dehydrated()->columnSpan(2),
                    Forms\Components\TextInput::make('est_glue_weight_kg')->label('Berat Lem (kg)')->numeric()->disabled()->dehydrated()->columnSpan(2),
                    Forms\Components\TextInput::make('est_total_weight_kg')->label('Total Berat (kg)')->numeric()->disabled()->dehydrated()->columnSpan(2),
                    Forms\Components\TextInput::make('est_man_hours')->label('Man-Hours')->numeric()->disabled()->dehydrated()->columnSpan(2),
                    Forms\Components\TextInput::make('est_lead_time_hours')->label('Lead Time (jam)')->numeric()->disabled()->dehydrated()->columnSpan(2),
                    Forms\Components\TextInput::make('est_hpp_per_pcs')->label('HPP/Unit (Rp)')->numeric()->disabled()->dehydrated()->columnSpan(3),
                    Forms\Components\TextInput::make('margin_percentage')->label('Margin (%)')->numeric()->default(25)->columnSpan(2)->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateItem($get, $set)),
                    Forms\Components\TextInput::make('selling_price_per_pcs')->label('Harga Jual/Unit (Rp)')->numeric()->disabled()->dehydrated()->columnSpan(3),
                    Forms\Components\TextInput::make('subtotal')->label('Subtotal (Rp)')->numeric()->disabled()->dehydrated()->columnSpan(4),
                ]),

            Forms\Components\Section::make('Ringkasan Nilai')->columns(3)->schema([
                Forms\Components\Placeholder::make('total_weight')->label('Total Tonase')
                    ->content(fn (?Quotation $record) => $record
                        ? number_format($record->totalWeightKg(), 2, ',', '.').' kg'
                        : 'Akan dihitung dari item'),
                Forms\Components\TextInput::make('subtotal')->label('Subtotal (Rp)')->numeric()->default(0)->disabled()->dehydrated(),
                Forms\Components\TextInput::make('total')->label('Total + PPN (Rp)')->numeric()->default(0)->disabled()->dehydrated(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('No. Quotation')->searchable(),
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->searchable(),
                Tables\Columns\TextColumn::make('quote_date')->label('Tanggal')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('items_count')->label('Item')->counts('items'),
                Tables\Columns\TextColumn::make('total_weight')->label('Tonase (kg)')
                    ->state(fn (Quotation $record) => number_format($record->totalWeightKg(), 2, ',', '.'))
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('total')->label('Total')->money('IDR'),
                Tables\Columns\BadgeColumn::make('status')->label('Status')->colors([
                    'gray' => 'DRAFT',
                    'info' => 'SENT',
                    'success' => 'ACCEPTED',
                    'danger' => 'REJECTED',
                    'warning' => 'CONVERTED',
                ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalWidth('7xl'),
                Tables\Actions\EditAction::make()->modalWidth('7xl')
                    ->after(fn (Quotation $record) => app(QuotationService::class)->recalculate($record)),
                static::guardedDeleteAction(function (Quotation $record): void {
                    if ($record->status === 'CONVERTED' || $record->salesOrders()->exists()) {
                        throw new \RuntimeException('Quotation sudah dikonversi menjadi sales order sehingga tidak dapat dihapus.');
                    }
                }),
                Tables\Actions\Action::make('pdf')->label('PDF')->icon('heroicon-o-printer')->color('danger')
                    ->url(fn (Quotation $record) => route('quotations.pdf', $record))->openUrlInNewTab(),
                Tables\Actions\Action::make('convert')->label('Jadikan SO')->icon('heroicon-o-arrow-right-circle')
                    ->color('success')->requiresConfirmation()
                    ->visible(fn (Quotation $record) => $record->status !== 'CONVERTED')
                                            ->action(function (Quotation $record) {
                            try {
                                $order = app(SalesOrderService::class)->createFromQuotation($record);
                                Notification::make()->title("Sales Order {$order->number} dibuat")->success()->send();
                                \Illuminate\Support\Facades\Log::info('Quotation converted to SO', ['quotation_id' => $record->id, 'so_number' => $order->number]);
                            } catch (\Throwable $e) {
                                Notification::make()->title('Gagal konversi')->body($e->getMessage())->danger()->send();
                                \Illuminate\Support\Facades\Log::error('Quotation to SO failed', ['quotation_id' => $record->id, 'error' => $e->getMessage()]);
                            }
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListQuotations::route('/')];
    }
}
