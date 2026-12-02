<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductionLogResource\Pages;
use App\Models\ProductionLog;
use App\Services\WorkOrderService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ProductionLogResource extends Resource
{
    protected static ?string $model = ProductionLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationGroup = 'Perencanaan & Produksi';

    protected static ?string $navigationLabel = 'Laporan Produksi';

    protected static ?string $modelLabel = 'Laporan Produksi';

    protected static ?string $pluralModelLabel = 'Laporan Produksi';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Laporan Shift')->columns(3)->schema([
                Forms\Components\Select::make('work_order_id')->label('SPK')
                    ->relationship('workOrder', 'number')->searchable()->preload()->required(),
                Forms\Components\DatePicker::make('log_date')->label('Tanggal')->default(now())->required(),
                Forms\Components\Select::make('shift')->label('Shift')->options([
                    'SHIFT_1' => 'Shift 1', 'SHIFT_2' => 'Shift 2', 'SHIFT_3' => 'Shift 3',
                ])->default('SHIFT_1')->required(),
                Forms\Components\TextInput::make('leader_name')->label('Nama Kepala Regu / Leader')->required(),
                Forms\Components\TextInput::make('machine_name')->label('Mesin / Lini')->live(onBlur: true),
                Forms\Components\TextInput::make('downtime_minutes')->label('Downtime (menit)')->numeric()->default(0),
            ]),
            Forms\Components\Section::make('Hasil Produksi & Waste (kg)')->columns(3)->schema([
                Forms\Components\TextInput::make('good_qty')->label('Hasil FG (Unit)')->numeric()->required(),
                Forms\Components\TextInput::make('reject_qty')->label('Reject (Unit)')->numeric()->default(0),
                Forms\Components\TextInput::make('good_weight_kg')->label('Berat FG (kg)')->numeric()->step('0.0001')->live(onBlur: true),
                Forms\Components\TextInput::make('setup_weight_kg')->label('Waste Setup (kg)')->numeric()->step('0.0001')->live(onBlur: true),
                Forms\Components\TextInput::make('trim_weight_kg')->label('Waste Trim (kg)')->numeric()->step('0.0001')->live(onBlur: true),
                Forms\Components\TextInput::make('reject_weight_kg')->label('Waste BS / Reject (kg)')->numeric()->step('0.0001')->live(onBlur: true),
            ]),
            Forms\Components\Section::make('Pemakaian Bahan Aktual')->columns(3)->schema([
                Forms\Components\TextInput::make('core_paper_used_kg')->label('Kertas Core Dipakai (kg)')->numeric()->step('0.0001')->default(0)->live(onBlur: true),
                Forms\Components\TextInput::make('skin_paper_used_kg')->label('Kertas Skin Dipakai (kg)')->numeric()->step('0.0001')->default(0)->live(onBlur: true),
                Forms\Components\TextInput::make('glue_used_kg')->label('Lem Dipakai (kg)')->numeric()->step('0.0001')->default(0)->live(onBlur: true),
                Forms\Components\Textarea::make('issue_notes')->label('Kendala / Catatan')->columnSpanFull(),
            ]),
            Forms\Components\Placeholder::make('mass_balance_banner')
                ->label('Neraca Massa (Mass Balance)')
                ->columnSpanFull()
                ->content(function (Get $get) {
                    $data = [
                        'machine_name' => $get('machine_name'),
                        'core_paper_used_kg' => $get('core_paper_used_kg'),
                        'skin_paper_used_kg' => $get('skin_paper_used_kg'),
                        'glue_used_kg' => $get('glue_used_kg'),
                        'good_weight_kg' => $get('good_weight_kg'),
                        'setup_weight_kg' => $get('setup_weight_kg'),
                        'trim_weight_kg' => $get('trim_weight_kg'),
                        'reject_weight_kg' => $get('reject_weight_kg'),
                    ];
                    $balance = \App\Models\ProductionLog::massBalanceFor($data);

                    if ($balance['skipped']) {
                        return new \Illuminate\Support\HtmlString(
                            '<div style="background:#f3f4f6;border:1px solid #d1d5db;border-radius:8px;padding:10px 14px;font-size:12px;color:#374151;">'
                            .'Mesin Press BS — neraca massa dilewati (input berupa limbah baled).</div>'
                        );
                    }

                    $within = $balance['within_tolerance'];
                    $bg = $within ? '#ecfdf5' : '#fef2f2';
                    $border = $within ? '#059669' : '#dc2626';
                    $color = $within ? '#065f46' : '#991b1b';
                    $status = $within
                        ? '✓ Neraca Massa Seimbang (Selisih '.
                            number_format($balance['diff_pct'], 2, ',', '.').'% — Dalam Toleransi ±5%)'
                        : '⚠ PERINGATAN: Selisih Material '.
                            number_format($balance['diff_pct'], 2, ',', '.').'% Melebihi Toleransi ±5%!';

                    return new \Illuminate\Support\HtmlString(
                        '<div style="background:'.$bg.';border:1px solid '.$border.';border-radius:8px;padding:10px 14px;font-size:12px;color:'.$color.';">'
                        .'<div style="font-weight:700;">'.$status.'</div>'
                        .'<div style="margin-top:4px;opacity:0.85;">Total Input Material: '.number_format($balance['input'], 2, ',', '.').
                            ' Kg | Total Output (FG + Setup + Trim + BS): '.number_format($balance['output'], 2, ',', '.').
                            ' Kg | Selisih: '.($balance['diff_kg'] >= 0 ? '+' : '').number_format($balance['diff_kg'], 2, ',', '.').
                            ' Kg ('.($balance['diff_pct'] >= 0 ? '+' : '').number_format($balance['diff_pct'], 2, ',', '.').'% )</div>'
                        .'</div>'
                    );
                }),
            Forms\Components\Textarea::make('diff_reason')
                ->label('Alasan Selisih (wajib bila selisih > 5%)')
                ->columnSpanFull()
                ->visible(function (Get $get) {
                    $balance = \App\Models\ProductionLog::massBalanceFor([
                        'machine_name' => $get('machine_name'),
                        'core_paper_used_kg' => $get('core_paper_used_kg'),
                        'skin_paper_used_kg' => $get('skin_paper_used_kg'),
                        'glue_used_kg' => $get('glue_used_kg'),
                        'good_weight_kg' => $get('good_weight_kg'),
                        'setup_weight_kg' => $get('setup_weight_kg'),
                        'trim_weight_kg' => $get('trim_weight_kg'),
                        'reject_weight_kg' => $get('reject_weight_kg'),
                    ]);
                    return ! $balance['skipped'] && ! $balance['within_tolerance'];
                })
                ->required(function (Get $get) {
                    $balance = \App\Models\ProductionLog::massBalanceFor([
                        'machine_name' => $get('machine_name'),
                        'core_paper_used_kg' => $get('core_paper_used_kg'),
                        'skin_paper_used_kg' => $get('skin_paper_used_kg'),
                        'glue_used_kg' => $get('glue_used_kg'),
                        'good_weight_kg' => $get('good_weight_kg'),
                        'setup_weight_kg' => $get('setup_weight_kg'),
                        'trim_weight_kg' => $get('trim_weight_kg'),
                        'reject_weight_kg' => $get('reject_weight_kg'),
                    ]);
                    return ! $balance['skipped'] && ! $balance['within_tolerance'];
                }),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('log_date')->label('Tanggal')->date('d/m/Y')->sortable(),
                Tables\Columns\TextColumn::make('workOrder.number')->label('SPK')->searchable(),
                Tables\Columns\TextColumn::make('shift')->label('Shift'),
                Tables\Columns\TextColumn::make('leader_name')->label('Leader'),
                Tables\Columns\TextColumn::make('good_qty')->label('FG')->numeric(decimalPlaces: 0),
                Tables\Columns\TextColumn::make('reject_qty')->label('Reject')->numeric(decimalPlaces: 0),
                Tables\Columns\TextColumn::make('waste')->label('Total Waste (kg)')
                    ->state(fn (ProductionLog $record) => number_format($record->totalWasteKg(), 2, ',', '.')),
                Tables\Columns\BadgeColumn::make('status')->colors(['gray' => 'DRAFT', 'success' => 'POSTED']),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->modalWidth('5xl')
                    ->visible(fn (ProductionLog $record) => $record->status === 'DRAFT'),
                Tables\Actions\Action::make('post')->label('Posting')->icon('heroicon-o-check-circle')
                    ->color('success')->requiresConfirmation()
                    ->visible(fn (ProductionLog $record) => $record->status === 'DRAFT')
                    ->action(function (ProductionLog $record) {
                        try {
                            app(WorkOrderService::class)->postProductionLog($record);
                            Notification::make()->title('Laporan diposting, stok bahan & FG diperbarui')->success()->send();
                            \Illuminate\Support\Facades\Log::info('ProductionLog posted', ['log_id' => $record->id]);
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal posting')->body($e->getMessage())->danger()->send();
                            \Illuminate\Support\Facades\Log::error('ProductionLog post failed', [
                                'log_id' => $record->id,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }),
            ])
            ->defaultSort('log_date', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageProductionLogs::route('/')];
    }
}
