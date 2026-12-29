<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PressBsFormResource\Pages;
use App\Models\Machine;
use App\Models\PressBsForm;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Form Press BS — dokumen pengisian manual operator (bobot tiap bal).
 *
 * Bukan turunan Laporan Produksi: operator mengetik langsung daftar timbangan,
 * sehingga "TOTAL BAL" dan "TOTAL KG" selalu sama dengan baris yang diketik.
 */
class PressBsFormResource extends Resource
{
    protected static ?string $model = PressBsForm::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationGroup = 'Perencanaan & Produksi';

    protected static ?string $navigationLabel = 'Form Press BS';

    protected static ?string $modelLabel = 'Form Press BS';

    protected static ?string $pluralModelLabel = 'Form Press BS';

    protected static ?int $navigationSort = 16;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Data Form')->columns(3)->schema([
                Forms\Components\TextInput::make('machine_name')
                    ->label('No. Mesin')
                    ->required()
                    ->maxLength(80)
                    ->placeholder('Press BS 1')
                    // Saran diambil dari master mesin, tapi operator tetap
                    // bebas mengetik nomor mesin yang tidak ada di master.
                    ->datalist(fn () => Machine::query()->pluck('name')->all())
                    ->helperText('Ketik bebas; pilihan muncul dari master mesin.'),
                Forms\Components\TextInput::make('operator_name')
                    ->label('Nama Operator')
                    ->required()
                    ->maxLength(120)
                    ->placeholder('Ade & Faisal'),
                Forms\Components\Select::make('shift')
                    ->label('Shift')
                    ->options([
                        'SHIFT_1' => 'Shift 1 (Pagi)',
                        'SHIFT_2' => 'Shift 2 (Siang)',
                        'SHIFT_3' => 'Shift 3 (Malam)',
                    ])
                    ->default('SHIFT_1')
                    ->required()
                    ->native(false),
                Forms\Components\DatePicker::make('log_date')
                    ->label('Tanggal')
                    ->required()
                    ->default(now())
                    ->native(false),
                Forms\Components\Textarea::make('notes')
                    ->label('Catatan')
                    ->columnSpanFull()
                    ->rows(2)
                    ->placeholder('Opsional'),
            ]),
            Forms\Components\Section::make('Daftar Bal (timbangan)')
                ->description('Tambahkan satu baris untuk tiap bal. TOTAL BAL dan TOTAL KG dihitung otomatis dari daftar ini.')
                ->schema([
                    Forms\Components\Repeater::make('ball_weights')
                        ->label('Bal')
                        ->hiddenLabel()
                        ->schema([
                            Forms\Components\TextInput::make('kg')
                                ->label('Berat (kg)')
                                ->numeric()
                                ->step('0.0001')
                                ->minValue(0.0001)
                                ->required()
                                ->columnSpan(1),
                            Forms\Components\TextInput::make('note')
                                ->label('Keterangan')
                                ->maxLength(120)
                                ->placeholder('—')
                                ->columnSpan(2),
                        ])
                        ->columns(3)
                        ->default([['kg' => null, 'note' => '']])
                        ->reorderable(false)
                        ->cloneable(false)
                        ->collapsible(false)
                        ->addActionLabel('Tambah Bal')
                        ->itemLabel(fn (array $state): ?string => filled($state['kg'] ?? null)
                            ? number_format((float) $state['kg'], 2, ',', '.').' kg'
                            : null),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('log_date')
                    ->label('Tanggal')
                    ->date('d/m/Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('shift')
                    ->label('Shift')
                    ->formatStateUsing(fn (string $state): string => str_replace('_', ' ', $state))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'SHIFT_1' => 'info',
                        'SHIFT_2' => 'warning',
                        'SHIFT_3' => 'gray',
                    }),
                Tables\Columns\TextColumn::make('machine_name')
                    ->label('No. Mesin')
                    ->searchable(),
                Tables\Columns\TextColumn::make('operator_name')
                    ->label('Operator')
                    ->searchable(),
                Tables\Columns\TextColumn::make('balls')
                    ->label('Total Bal')
                    ->state(fn (PressBsForm $record): int => $record->totalBalls())
                    ->numeric()
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('total_kg')
                    ->label('Total Berat (kg)')
                    ->state(fn (PressBsForm $record): float => $record->totalKg())
                    ->numeric(decimalPlaces: 2)
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('kg_per_ball')
                    ->label('kg/ball')
                    ->state(fn (PressBsForm $record): ?float => $record->kgPerBall())
                    ->numeric(decimalPlaces: 2)
                    ->alignEnd()
                    ->placeholder('—'),
            ])
            ->filters([
                Tables\Filters\Filter::make('rentang_tanggal')
                    ->label('Rentang tanggal')
                    ->form([
                        Forms\Components\DatePicker::make('tanggal_mulai')->label('Dari'),
                        Forms\Components\DatePicker::make('tanggal_akhir')->label('Sampai'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(filled($data['tanggal_mulai'] ?? null), fn (Builder $inner) => $inner
                            ->whereDate('log_date', '>=', $data['tanggal_mulai']))
                        ->when(filled($data['tanggal_akhir'] ?? null), fn (Builder $inner) => $inner
                            ->whereDate('log_date', '<=', $data['tanggal_akhir']))),
                Tables\Filters\SelectFilter::make('shift')
                    ->label('Shift')
                    ->options([
                        'SHIFT_1' => 'Shift 1',
                        'SHIFT_2' => 'Shift 2',
                        'SHIFT_3' => 'Shift 3',
                    ]),
                Tables\Filters\SelectFilter::make('machine_name')
                    ->label('No. Mesin')
                    ->options(fn (): array => PressBsForm::query()
                        ->distinct()
                        ->orderBy('machine_name')
                        ->pluck('machine_name', 'machine_name')
                        ->all()),
            ])
            ->defaultSort('log_date', 'desc')
            ->actions([
                Tables\Actions\Action::make('pdf')
                    ->label('Cetak Form PDF')
                    ->icon('heroicon-o-printer')
                    ->color('primary')
                    ->url(fn (PressBsForm $record): string => route('press-bs-forms.pdf', $record))
                    ->openUrlInNewTab(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPressBsForms::route('/'),
            'create' => Pages\CreatePressBsForm::route('/create'),
            'edit' => Pages\EditPressBsForm::route('/{record}/edit'),
        ];
    }
}
