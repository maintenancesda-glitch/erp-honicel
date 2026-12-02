<?php

namespace App\Exceptions;

use RuntimeException;

class DuplicateConversionException extends RuntimeException
{
    public function __construct(string $message = 'Dokumen ini sudah dikonversi sebelumnya.', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}