<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductResource\Pages;
use App\Models\Product;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    /**
     * Menu disembunyikan: master produk kini hanya *jenis* generik per
     * kategori (dikelola otomatis). SKU + spek ukuran lengkap terbaca di
     * halaman Stok Barang Jadi. Halaman tetap bisa dibuka langsung lewat
     * /admin/products sebagai jaring pengaman.
     */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationIcon = 'heroicon-o-archive-box';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Produk Jadi';

    protected static ?string $modelLabel = 'Produk';

    protected static ?string $pluralModelLabel = 'Produk Jadi';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Identitas Produk')->columns(3)->schema([
                Forms\Components\TextInput::make('sku')->label('SKU')->required()->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('name')->label('Nama Produk')->required()->columnSpan(2),
                Forms\Components\Select::make('category')->label('Kategori')->options([
                    'CORE' => 'Honeycomb Core',
                    'BOARD' => 'Honeycomb Board / Panel',
                    'PALLET' => 'Paper Pallet',
                    'EDGE_PROTECTOR' => 'Edge Protector / Siku',
                    'DIE_CUT' => 'Die-Cut Packaging',
                    'PAPAN_KECIL' => 'Papan Potong Kecil',
                ])->required(),
                Forms\Components\Select::make('unit_id')->label('Satuan')
                    ->relationship('unit', 'code')->searchable()->preload()->required(),
                Forms\Components\Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
            ]),
            Forms\Components\Section::make('Spesifikasi Standar')->columns(4)->schema([
                Forms\Components\TextInput::make('length_mm')->label('Panjang (mm)')->numeric(),
                Forms\Components\TextInput::make('width_mm')->label('Lebar (mm)')->numeric(),
                Forms\Components\TextInput::make('thickness_mm')->label('Tebal (mm)')->numeric(),
                Forms\Components\TextInput::make('cell_size_mm')->label('Ukuran Cell (mm)')->numeric(),
                Forms\Components\TextInput::make('standard_weight_kg')->label('Berat Standar (kg)')->numeric()->step('0.0001'),
                Forms\Components\TextInput::make('std_selling_price')->label('Harga Jual Standar (Rp)')->numeric()->prefix('Rp'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('sku')->label('SKU')->searchable(),
                Tables\Columns\TextColumn::make('name')->label('Nama')->searchable(),
                Tables\Columns\TextColumn::make('category')->label('Kategori')->badge(),
                Tables\Columns\TextColumn::make('unit.code')->label('Satuan'),
                Tables\Columns\TextColumn::make('length_mm')->label('P (mm)'),
                Tables\Columns\TextColumn::make('width_mm')->label('L (mm)'),
                Tables\Columns\TextColumn::make('thickness_mm')->label('T (mm)'),
                Tables\Columns\TextColumn::make('std_selling_price')->label('Harga Jual')->money('IDR'),
                Tables\Columns\IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalWidth('5xl'),
                Tables\Actions\EditAction::make()->modalWidth('5xl'),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (Product $record) => auth()->user()?->can('delete', $record) ?? false),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageProducts::route('/')];
    }
}
