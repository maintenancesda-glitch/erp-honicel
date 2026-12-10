<?php

namespace App\Filament\Concerns;

use Closure;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\DeleteAction;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tombol hapus yang selalu tampil selama user punya izin, tetapi aksinya
 * diblokir dengan pesan jelas bila record sudah dipakai transaksi turunan.
 */
trait HasGuardedDelete
{
    protected static function guardedDeleteAction(Closure $guard, ?Closure $visible = null): DeleteAction
    {
        return DeleteAction::make()
            ->visible($visible ?? fn ($record) => auth()->user()?->can('delete', $record) ?? false)
            ->before(function ($record, DeleteAction $action) use ($guard): void {
                try {
                    $guard($record);
                } catch (Throwable $exception) {
                    Log::warning('Penghapusan diblokir', [
                        'model' => $record::class,
                        'id' => $record->getKey(),
                        'reason' => $exception->getMessage(),
                    ]);

                    Notification::make()
                        ->title('Tidak dapat menghapus '.static::getModelLabel())
                        ->body($exception->getMessage())
                        ->danger()
                        ->send();

                    $action->halt();
                }
            });
    }
}
