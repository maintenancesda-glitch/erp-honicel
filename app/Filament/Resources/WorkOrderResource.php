<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WorkOrderResource\Pages;
use App\Filament\Resources\WorkOrderResource\RelationManagers\MaterialsRelationManager;
use App\Models\WorkOrder;
use App\Services\DocumentNumberService;
use App\Services\WorkOrderService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class WorkOrderResource extends Resource
{
    protected static ?string $model = WorkOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationGroup = 'Perencanaan & Produksi';

    protected static ?string $navigationLabel = 'SPK / Work Order';

    protected static ?string $modelLabel = 'SPK';

    protected static ?string $pluralModelLabel = 'SPK (Work Order)';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Data SPK')->columns(3)->schema([
                Forms\Components\TextInput::make('number')->label('No. SPK')
                    ->default(fn () => app(DocumentNumberService::class)->generate('WO'))
                    ->required()->unique(ignoreRecord: true),
                Forms\Components\Select::make('sales_order_item_id')->label('Item Sales Order')
                    ->relationship('salesOrderItem', 'description')->searchable()->preload()->live(),
                Forms\Components\Select::make('product_id')->label('Produk Jadi')
                    ->relationship('product', 'name')->searchable()->preload(),
                Forms\Components\TextInput::make('description')->label('Deskripsi Pekerjaan')->required()->columnSpan(2),
                Forms\Components\Select::make('production_line_id')->label('Lini Produksi')
                    ->relationship('productionLine', 'name')->searchable()->preload(),
                Forms\Components\TextInput::make('target_qty')->label('Target Produksi')->numeric()->required(),
                Forms\Components\Select::make('unit')->label('Satuan')->options([
                    'PCS' => 'Pcs', 'SET' => 'Set', 'M2' => 'm²', 'METER' => 'Meter', 'LAYER' => 'Layer', 'PALLET' => 'Pallet',
                ])->default('PCS')->required(),
                Forms\Components\TextInput::make('waste_percentage')->label('Waste (%)')->numeric()->default(10),
                Forms\Components\DatePicker::make('scheduled_date')->label('Tanggal Produksi')->required(),
                Forms\Components\TimePicker::make('start_time')->label('Jam Mulai (24 Jam)')->seconds(false)->default('08:00'),
                Forms\Components\TimePicker::make('end_time')->label('Jam Selesai (24 Jam)')->seconds(false)->default('16:00'),
                Forms\Components\Select::make('shift')->label('Shift')->options([
                    'SHIFT_1' => 'Shift 1 (00:00-08:00)',
                    'SHIFT_2' => 'Shift 2 (08:00-16:00)',
                    'SHIFT_3' => 'Shift 3 (16:00-24:00)',
                ])->default('SHIFT_2')->required(),
                Forms\Components\TextInput::make('sdm_count')->label('Jumlah SDM (1 Leader + Operator)')->numeric()->default(3),
                Forms\Components\Select::make('status')->label('Status')->options([
                    'DRAFT' => 'Draft',
                    'APPROVED' => 'Disetujui',
                    'IN_PROGRESS' => 'Berjalan',
                    'COMPLETED' => 'Selesai',
                    'CANCELLED' => 'Batal',
                ])->default('DRAFT')->required(),
                Forms\Components\Textarea::make('notes')->label('Catatan PPIC')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('No. SPK')->searchable(),
                Tables\Columns\TextColumn::make('description')->label('Pekerjaan')->limit(30),
                Tables\Columns\TextColumn::make('productionLine.name')->label('Lini')->placeholder('-'),
                Tables\Columns\TextColumn::make('scheduled_date')->label('Tanggal')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('shift')->label('Shift')
                    ->formatStateUsing(fn (string $state) => str($state)->replace('_', ' ')->title()),
                Tables\Columns\TextColumn::make('target_qty')->label('Target')->numeric(decimalPlaces: 0),
                Tables\Columns\TextColumn::make('produced_qty')->label('Hasil')->numeric(decimalPlaces: 0),
                Tables\Columns\TextColumn::make('progress')->label('Progres')
                    ->state(fn (WorkOrder $record) => $record->progressPercentage().'%')
                    ->badge()->color(fn (WorkOrder $record) => $record->progressPercentage() >= 100 ? 'success' : 'warning'),
                Tables\Columns\BadgeColumn::make('status')->label('Status')->colors([
                    'gray' => 'DRAFT',
                    'info' => 'APPROVED',
                    'warning' => 'IN_PROGRESS',
                    'success' => 'COMPLETED',
                    'danger' => 'CANCELLED',
                ]),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('Status')->options([
                    'DRAFT' => 'Draft', 'APPROVED' => 'Disetujui', 'IN_PROGRESS' => 'Berjalan',
                    'COMPLETED' => 'Selesai', 'CANCELLED' => 'Batal',
                ]),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->modalWidth('5xl'),
                Tables\Actions\Action::make('approve')->label('Approve')->icon('heroicon-o-check-badge')
                    ->color('success')->requiresConfirmation()
                    ->visible(fn (WorkOrder $record) => in_array($record->status, ['DRAFT', 'APPROVED'], true))
                    ->action(function (WorkOrder $record) {
                        try {
                            app(WorkOrderService::class)->approve($record);
                            Notification::make()->title('SPK disetujui & kebutuhan material dihitung')->success()->send();
                            \Illuminate\Support\Facades\Log::info('WorkOrder approved', ['wo_id' => $record->id]);
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal approve')->body($e->getMessage())->danger()->send();
                            \Illuminate\Support\Facades\Log::error('WorkOrder approve failed', ['wo_id' => $record->id, 'error' => $e->getMessage()]);
                        }
                    }),
                Tables\Actions\Action::make('pdf')->label('Cetak SPK')->icon('heroicon-o-printer')->color('danger')
                    ->url(fn (WorkOrder $record) => route('work-orders.pdf', $record))->openUrlInNewTab(),
            ])
            ->defaultSort('scheduled_date', 'desc');
    }

    public static function getRelations(): array
    {
        return [MaterialsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageWorkOrders::route('/')];
    }
}
