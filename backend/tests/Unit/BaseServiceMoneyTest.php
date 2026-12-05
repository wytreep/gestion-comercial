<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Money;
use App\Exceptions\ValidationException;
use App\Services\BaseService;
use PHPUnit\Framework\TestCase;

/**
 * Sonda mínima: expone los ayudantes monetarios de BaseService sin abrir una
 * conexión a MySQL (el constructor del repositorio no se ejecuta).
 */
final class BaseServiceMoneyProbe extends BaseService
{
    public function __construct()
    {
    }

    public function leer(mixed $raw): Money
    {
        return $this->dinero($raw);
    }

    public function comoNumero(Money $moneda): float
    {
        return $this->decimal($moneda);
    }

    /** @param array<string,mixed> $data */
    public function importeDe(array $data): Money
    {
        return $this->importe($data, 'monto', 'El monto');
    }
}

/**
 * Borde monetario de BaseService: texto de MySQL → Money → número JSON.
 */
final class BaseServiceMoneyTest extends TestCase
{
    private BaseServiceMoneyProbe $probe;

    protected function setUp(): void
    {
        $this->probe = new BaseServiceMoneyProbe();
    }

    public function testDineroConCeroDecimal(): void
    {
        self::assertSame(0, $this->probe->leer('0.00')->toCents());
    }

    public function testDineroConEnteroCero(): void
    {
        self::assertSame(0, $this->probe->leer(0)->toCents());
    }

    public function testDineroNegativo(): void
    {
        self::assertSame(-500, $this->probe->leer('-5.00')->toCents());
    }

    public function testDineroConImporteGrande(): void
    {
        self::assertSame(123456789, $this->probe->leer('1234567.89')->toCents());
    }

    public function testDecimalConservaElCentavo(): void
    {
        self::assertSame(299.97, $this->probe->comoNumero(Money::fromDecimal('299.97')));
    }

    public function testImporteRechazaTresDecimales(): void
    {
        $this->expectException(ValidationException::class);

        $this->probe->importeDe(['monto' => '12.345']);
    }

    public function testImporteRechazaComaDecimal(): void
    {
        $this->expectException(ValidationException::class);

        $this->probe->importeDe(['monto' => '12,50']);
    }
}
