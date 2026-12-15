<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MachinePartResource\Pages\ManageMachineParts;
use App\Models\MachinePart;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class MachinePartResource extends Resource
{
    protected static ?string $model = MachinePart::class;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Part Mesin';

    protected static ?string $modelLabel = 'Part Mesin';

    protected static ?string $pluralModelLabel = 'Part Mesin';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->label('Nama Part')->required()->maxLength(255)
                ->placeholder('mis. Pisau Potong, Belt Conveyor, Pipa Steam'),
            Forms\Components\TextInput::make('code')->label('Kode Part')->maxLength(40),
            Forms\Components\Select::make('production_line_id')->label('Lini Produksi')
                ->relationship('productionLine', 'name')->searchable()->preload(),
            Forms\Components\Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
            Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Nama Part')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('code')->label('Kode')->placeholder('-')->searchable(),
                Tables\Columns\TextColumn::make('productionLine.name')->label('Lini')->placeholder('-'),
                Tables\Columns\IconColumn::make('is_active')->label('Aktif')->boolean(),
                Tables\Columns\TextColumn::make('notes')->label('Catatan')->limit(40)->placeholder('-'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalWidth('2xl'),
                Tables\Actions\EditAction::make()->modalWidth('2xl'),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (MachinePart $record) => auth()->user()?->can('delete', $record) ?? false),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageMachineParts::route('/')];
    }
}
