<?php

namespace App\Filament\Resources\SupplierDeliveryMemoResource\Pages;

use App\Filament\Resources\SupplierDeliveryMemoResource;
use App\Services\SupplierDeliveryMemoService;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;
use Filament\Tables;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ManageSupplierDeliveryMemos extends ManageRecords
{
    protected static string $resource = SupplierDeliveryMemoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Buat Memo Pengiriman')
                ->modalWidth('7xl')
                ->using(fn (array $data) => $this->persist(
                    fn () => app(SupplierDeliveryMemoService::class)->create($data)
                )),
        ];
    }

    protected function configureEditAction(Tables\Actions\EditAction $action): void
    {
        parent::configureEditAction($action);

        $action
            ->using(fn (Model $record, array $data) => $this->persist(
                fn () => app(SupplierDeliveryMemoService::class)->update($record, $data)
            ))
            ->mutateRecordDataUsing(function (array $data, Model $record): array {
                // Repeater tidak memakai relationship(), jadi item diisi manual dari memo.
                $data['items'] = $record->items->map(fn ($item) => [
                    'purchase_order_item_id' => $item->purchase_order_item_id,
                    'material_id' => $item->material_id,
                    'quantity' => (float) $item->quantity,
                    'notes' => $item->notes,
                ])->all();

                return $data;
            });
    }

    private function persist(\Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['items' => $e->getMessage()]);
        }
    }
}
