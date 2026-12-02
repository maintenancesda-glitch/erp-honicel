<?php

namespace App\Exceptions;

use RuntimeException;

class InvalidStatusException extends RuntimeException
{
    public function __construct(string $message = 'Status dokumen tidak valid untuk operasi ini.', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}