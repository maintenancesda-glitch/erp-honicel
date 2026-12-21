<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MaterialResource\Pages;
use App\Filament\Resources\MaterialResource\RelationManagers\RollsRelationManager;
use App\Models\Material;
use App\Services\InventoryService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Log;

class MaterialResource extends Resource
{
    protected static ?string $model = Material::class;

    protected static ?string $navigationIcon = 'heroicon-o-cube';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Material & Roll';

    protected static ?string $modelLabel = 'Material';

    protected static ?string $pluralModelLabel = 'Material';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Identitas Material')->columns(3)->schema([
                Forms\Components\TextInput::make('sku')->label('SKU')->required()->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('name')->label('Nama Material')->required()->columnSpan(2),
                Forms\Components\Select::make('category')->label('Kategori')
                    ->options([
                        'PAPER_ROLL' => 'Kertas Roll',
                        'GLUE' => 'Lem',
                        'PACKAGING' => 'Packaging',
                        'SPAREPART' => 'Sparepart',
                    ])->required()->live(),
                Forms\Components\Select::make('paper_type')->label('Tipe Kertas')
                    ->options([
                        'KRAFT' => 'Kraft Liner',
                        'MEDIUM' => 'Fluting Medium',
                        'TESTLINER' => 'Test Liner',
                        'CHIPBOARD' => 'Chipboard',
                        'WHITE_KRAFT' => 'White Kraft',
                    ])->visible(fn (Forms\Get $get) => $get('category') === 'PAPER_ROLL'),
                Forms\Components\Select::make('unit_id')->label('Satuan')
                    ->relationship('unit', 'code')->searchable()->preload()->required(),
            ]),
            Forms\Components\Section::make('Spesifikasi Teknis Kertas')->columns(4)->schema([
                Forms\Components\TextInput::make('gsm')->label('GSM')->numeric()->step('0.01'),
                Forms\Components\TextInput::make('caliper_mm')->label('Caliper (mm)')->numeric()->step('0.0001'),
                Forms\Components\TextInput::make('d_alpha')->label('Delta Alpha (derajat)')->numeric()->step('0.01'),
                Forms\Components\TextInput::make('k_factor')->label('Faktor K')->numeric()->step('0.00001')->default(1),
                Forms\Components\TextInput::make('roll_width_mm')->label('Lebar Roll (mm)')->numeric()->step('0.01'),
            ])->visible(fn (Forms\Get $get) => $get('category') === 'PAPER_ROLL'),
            Forms\Components\Section::make('Stok & Harga')->columns(3)->schema([
                Forms\Components\TextInput::make('min_stock')->label('Stok Minimum')->numeric()->step('0.0001')->default(0),
                Forms\Components\TextInput::make('last_purchase_price')->label('Harga Beli Terakhir (Rp)')->numeric()->prefix('Rp')->default(0),
                Forms\Components\TextInput::make('avg_price')->label('Harga Rata-rata (Rp)')->numeric()->prefix('Rp')->default(0),
                Forms\Components\Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('sku')->label('SKU')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->label('Nama')->searchable(),
                Tables\Columns\TextColumn::make('category')->label('Kategori')->badge()
                    ->formatStateUsing(fn (string $state) => str($state)->replace('_', ' ')->title()),
                Tables\Columns\TextColumn::make('paper_type')->label('Tipe')->placeholder('-'),
                Tables\Columns\TextColumn::make('gsm')->label('GSM')->numeric(decimalPlaces: 1)->placeholder('-'),
                Tables\Columns\TextColumn::make('unit.code')->label('Satuan'),
                Tables\Columns\TextColumn::make('rolls_count')->label('Jumlah Roll')
                    ->counts('rolls')
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('stock_weight_kg')->label('Stok (kg)')
                    ->state(fn (Material $record) => number_format($record->stockWeightKg(), 2, ',', '.'))
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('avg_price')->label('Harga/kg')->money('IDR'),
                Tables\Columns\IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')->label('Status Aktif')->default(true),
                Tables\Filters\SelectFilter::make('category')->label('Kategori')
                    ->options([
                        'PAPER_ROLL' => 'Kertas Roll',
                        'GLUE' => 'Lem',
                        'PACKAGING' => 'Packaging',
                        'SPAREPART' => 'Sparepart',
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('adjustStock')
                    ->label('Opname Stok')
                    ->icon('heroicon-o-adjustments-horizontal')
                    ->color('warning')
                    ->form([
                        Forms\Components\TextInput::make('qty')->label('Qty Koreksi (boleh minus)')->numeric()->required(),
                        Forms\Components\TextInput::make('weight_kg')->label('Berat Koreksi (kg)')->numeric(),
                        Forms\Components\TextInput::make('notes')->label('Catatan'),
                    ])
                    ->action(function (Material $record, array $data) {
                        try {
                            app(InventoryService::class)->adjustMaterial(
                                $record,
                                (float) $data['qty'],
                                isset($data['weight_kg']) ? (float) $data['weight_kg'] : (float) $data['qty'],
                                $data['notes'] ?? null
                            );
                            Notification::make()->title('Penyesuaian stok tercatat')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal penyesuaian stok')->body($e->getMessage())->danger()->send();
                            Log::error('Material adjustStock failed', [
                                'material_id' => $record->id,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }),
                Tables\Actions\ViewAction::make()->modalWidth('5xl'),
                Tables\Actions\EditAction::make()->modalWidth('5xl'),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (Material $record) => auth()->user()?->can('delete', $record) ?? false),
            ])
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RollsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageMaterials::route('/'),
        ];
    }
}
