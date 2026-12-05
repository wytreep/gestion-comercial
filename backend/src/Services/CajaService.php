<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Money;

final class CajaService extends BaseService
{
    public function getFlujo(string $desde, string $hasta): array
    {
        $ingresos    = $this->getIngresos($desde, $hasta);
        $inversiones = $this->getInversiones($desde, $hasta);
        $saldos      = $this->getSaldosPorDestino($desde, $hasta);
        $movimientos = $this->getMovimientos($desde, $hasta);

        // MySQL entrega los DECIMAL como texto; el contrato JSON es numérico.
        foreach ($saldos as &$s) {
            $s['total'] = $this->decimal($this->dinero($s['total']));
            $s['transacciones'] = (int) $s['transacciones'];
        }
        unset($s);

        foreach ($movimientos as &$m) {
            $m['total'] = $this->decimal($this->dinero($m['total']));
            $m['num_pagos'] = (int) $m['num_pagos'];
        }
        unset($m);

        return [
            'flujo' => [
                'ingresos'    => $this->decimal($ingresos),
                'inversiones' => $this->decimal($inversiones),
            ],
            'saldos'      => $saldos,
            'movimientos' => $movimientos,
        ];
    }

    private function getIngresos(string $desde, string $hasta): Money
    {
        $r = $this->queryOne(
            "SELECT COALESCE(SUM(monto), 0) AS total
             FROM pagos
             WHERE DATE(fecha_pago) BETWEEN :d AND :h",
            [':d' => $desde, ':h' => $hasta]
        );
        return $this->dinero($r['total']);
    }

    private function getInversiones(string $desde, string $hasta): Money
    {
        $r = $this->queryOne(
            "SELECT COALESCE(SUM(total_inversion), 0) AS total
             FROM compras
             WHERE fecha_compra BETWEEN :d AND :h",
            [':d' => $desde, ':h' => $hasta]
        );
        return $this->dinero($r['total']);
    }

    private function getSaldosPorDestino(string $desde, string $hasta): array
    {
        return $this->query(
            "SELECT destino_dinero,
                    COALESCE(SUM(monto), 0) AS total,
                    COUNT(*) AS transacciones
             FROM pagos
             WHERE DATE(fecha_pago) BETWEEN :d AND :h
             GROUP BY destino_dinero
             ORDER BY total DESC",
            [':d' => $desde, ':h' => $hasta]
        );
    }

    private function getMovimientos(string $desde, string $hasta): array
    {
        return $this->query(
            "SELECT DATE(fecha_pago)  AS fecha,
                    medio_pago,
                    destino_dinero,
                    COUNT(*)          AS num_pagos,
                    SUM(monto)        AS total
             FROM pagos
             WHERE DATE(fecha_pago) BETWEEN :d AND :h
             GROUP BY DATE(fecha_pago), medio_pago, destino_dinero
             ORDER BY fecha DESC",
            [':d' => $desde, ':h' => $hasta]
        );
    }
}
