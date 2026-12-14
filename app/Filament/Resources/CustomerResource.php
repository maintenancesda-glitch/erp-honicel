<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomerResource\Pages;
use App\Models\Customer;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Customer';

    protected static ?string $modelLabel = 'Customer';

    protected static ?string $pluralModelLabel = 'Customer';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(3)->schema([
                Forms\Components\TextInput::make('code')->label('Kode Customer')->required()->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('name')->label('Nama Customer')->required()->columnSpan(2),
                Forms\Components\TextInput::make('npwp')->label('NPWP'),
                Forms\Components\TextInput::make('payment_term_days')->label('Termin Pembayaran (hari)')->numeric()->default(30),
                Forms\Components\TextInput::make('phone')->label('Telepon'),
                Forms\Components\TextInput::make('email')->label('Email')->email(),
                Forms\Components\Textarea::make('address')->label('Alamat')->columnSpanFull(),
                Forms\Components\Textarea::make('shipping_address')->label('Alamat Pengiriman')->columnSpanFull(),
                Forms\Components\Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->label('Kode')->searchable(),
                Tables\Columns\TextColumn::make('name')->label('Nama')->searchable(),
                Tables\Columns\TextColumn::make('payment_term_days')->label('TOP (hari)'),
                Tables\Columns\TextColumn::make('phone')->label('Telepon'),
                Tables\Columns\IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalWidth('5xl'),
                Tables\Actions\EditAction::make()->modalWidth('5xl'),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (Customer $record) => auth()->user()?->can('delete', $record) ?? false),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageCustomers::route('/')];
    }
}
