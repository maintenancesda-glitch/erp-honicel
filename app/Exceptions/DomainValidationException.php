<?php

namespace App\Exceptions;

use RuntimeException;

class DomainValidationException extends RuntimeException
{
    public function __construct(string $message = 'Data tidak valid.', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}