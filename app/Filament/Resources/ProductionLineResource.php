<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductionLineResource\Pages;
use App\Models\ProductionLine;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ProductionLineResource extends Resource
{
    protected static ?string $model = ProductionLine::class;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Lini Produksi & Mesin';

    protected static ?string $modelLabel = 'Lini Produksi';

    protected static ?string $pluralModelLabel = 'Lini Produksi';

    public const PROCESS_OPTIONS = [
        'ECK' => 'Mesin ECK (Core)',
        'LAMINATING' => 'Mesin Laminating',
        'CUTTING' => 'Potong Papan Kecil',
        'CNC' => 'CNC',
        'ASSEMBLING' => 'Assembling',
        'ANGLEBOARD' => 'Siku / Angleboard',
        'SLITTING' => 'Slitting',
        'PRESS' => 'Press',
        'OTHER' => 'Lainnya',
    ];

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Identitas Lini')->columns(3)->schema([
                Forms\Components\TextInput::make('code')->label('Kode Lini')->required()->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('name')->label('Nama Lini')->required()->columnSpan(2),
                Forms\Components\Select::make('process_type')->label('Jenis Proses')
                    ->options(self::PROCESS_OPTIONS)->required(),
                Forms\Components\TextInput::make('standard_sdm')->label('Jumlah SDM Standar')
                    ->numeric()->default(1)
                    ->helperText('Termasuk 1 Kepala Regu/Leader.'),
                Forms\Components\Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
            ]),
            Forms\Components\Section::make('Kapasitas & Shift (24 Jam)')->columns(4)->schema([
                Forms\Components\TextInput::make('speed_min')->label('Kecepatan Min')->numeric()->default(0),
                Forms\Components\TextInput::make('speed_avg')->label('Kecepatan Rata-rata')->numeric()->default(0),
                Forms\Components\TextInput::make('speed_max')->label('Kecepatan Max')->numeric()->default(0),
                Forms\Components\TextInput::make('efficiency_pct')->label('Efisiensi (%)')->numeric()->default(80),
                Forms\Components\TextInput::make('hours_per_day')->label('Jam Operasional/Hari')->numeric()->default(8),
            ]),
            Forms\Components\Section::make('Biaya Mesin')->columns(2)->schema([
                Forms\Components\TextInput::make('opex_per_hour')->label('OPEX Mesin (Rp/jam)')->numeric()->prefix('Rp')->default(0),
                Forms\Components\TextInput::make('capex_per_hour')->label('CAPEX/Depresiasi (Rp/jam)')->numeric()->prefix('Rp')->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->label('Kode')->searchable(),
                Tables\Columns\TextColumn::make('name')->label('Nama Lini')->searchable(),
                Tables\Columns\TextColumn::make('process_type')->label('Proses')->badge()
                    ->formatStateUsing(fn (string $state) => self::PROCESS_OPTIONS[$state] ?? $state),
                Tables\Columns\TextColumn::make('standard_sdm')->label('SDM'),
                Tables\Columns\TextColumn::make('speed_avg')->label('Kecepatan'),
                Tables\Columns\TextColumn::make('efficiency_pct')->label('Efisiensi %'),
                Tables\Columns\TextColumn::make('hours_per_day')->label('Jam/Hari'),
                Tables\Columns\IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalWidth('5xl'),
                Tables\Actions\EditAction::make()->modalWidth('5xl'),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (ProductionLine $record) => auth()->user()?->can('delete', $record) ?? false),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageProductionLines::route('/')];
    }
}
