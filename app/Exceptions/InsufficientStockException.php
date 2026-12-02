<?php

namespace App\Exceptions;

use RuntimeException;

class InsufficientStockException extends RuntimeException
{
    public function __construct(string $message = 'Stok tidak mencukupi untuk operasi ini.', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}