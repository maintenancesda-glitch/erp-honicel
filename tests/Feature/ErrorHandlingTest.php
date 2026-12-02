<?php

namespace Tests\Feature;

use App\Exceptions\DomainValidationException;
use App\Exceptions\DuplicateConversionException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidStatusException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_domain_exceptions_extend_runtime_exception(): void
    {
        $this->assertTrue(is_subclass_of(DomainValidationException::class, \RuntimeException::class));
        $this->assertTrue(is_subclass_of(InsufficientStockException::class, \RuntimeException::class));
        $this->assertTrue(is_subclass_of(InvalidStatusException::class, \RuntimeException::class));
        $this->assertTrue(is_subclass_of(DuplicateConversionException::class, \RuntimeException::class));
    }

    public function test_invalid_status_exception_message(): void
    {
        $ex = new InvalidStatusException('Status tidak valid');
        $this->assertSame('Status tidak valid', $ex->getMessage());
    }

    public function test_insufficient_stock_exception_message(): void
    {
        $ex = new InsufficientStockException('Stok kurang');
        $this->assertSame('Stok kurang', $ex->getMessage());
    }

    public function test_duplicate_conversion_exception_message(): void
    {
        $ex = new DuplicateConversionException('Sudah dikonversi');
        $this->assertSame('Sudah dikonversi', $ex->getMessage());
    }

    public function test_domain_validation_exception_message(): void
    {
        $ex = new DomainValidationException('Data tidak valid');
        $this->assertSame('Data tidak valid', $ex->getMessage());
    }
}