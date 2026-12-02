<?php

namespace App\Exceptions;

use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Database\QueryException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler
{
    /**
     * Register global exception handling callbacks.
     */
    public static function register(Exceptions $exceptions): void
    {
        $exceptions->render(function (Throwable $e, $request) {
            if ($e instanceof DomainValidationException
                || $e instanceof InsufficientStockException
                || $e instanceof InvalidStatusException
                || $e instanceof DuplicateConversionException) {
                Log::warning('Domain exception', [
                    'exception' => get_class($e),
                    'message' => $e->getMessage(),
                    'url' => $request->fullUrl(),
                ]);

                if ($request->expectsJson()) {
                    return response()->json(['message' => $e->getMessage()], 422);
                }

                return null; // biarkan Filament menangani via notification
            }

            if ($e instanceof QueryException) {
                Log::error('Database query exception', [
                    'message' => $e->getMessage(),
                    'sql' => $e->getSql(),
                    'bindings' => $e->getBindings(),
                ]);

                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Terjadi kesalahan database. Silakan coba lagi.'], 500);
                }
            }

            if ($e instanceof ModelNotFoundException) {
                Log::warning('Model not found', [
                    'model' => $e->getModel(),
                    'ids' => $e->getIds(),
                ]);
            }

            return null;
        });

        $exceptions->report(function (Throwable $e) {
            if ($e instanceof ValidationException) {
                return;
            }

            Log::error('Unhandled exception', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        });
    }
}