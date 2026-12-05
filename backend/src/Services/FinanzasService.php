<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Money;
use DateTimeImmutable;

/**
 * Cálculos financieros construidos sobre las tablas existentes.
 *
 * Notas de criterio:
 *  - El estado de resultados es devengado: usa ventas.total del período.
 *  - El costo de ventas usa el costo unitario configurado en productos.
 *    Para productos por canasta el costo se normaliza a costo/kg, igual
 *    que ya lo hace ProductoRepository para el margen por producto.
 *  - Los gastos operativos son los gastos de compra (transporte, cuarto
 *    frío, etc.) más los gastos de reparto del período.
 *  - El flujo de caja es caja real: pagos cobrados menos compras.
 *  - No se maneja IVA en esta versión; queda preparado para agregarlo
 *    como una línea más del estado de resultados.
 */
final class FinanzasService extends BaseService
{
    private const MESES_CORTOS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    private const MESES_LARGOS = [
        'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
        'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre',
    ];

    public function getResumen(string $mes): array
    {
        $mes   = $this->normalizarMes($mes);
        $desde = $mes . '-01';
        $hasta = (new DateTimeImmutable($desde))->modify('+1 month')->format('Y-m-d');

        $estado   = $this->getEstadoResultados($desde, $hasta, $dineroEstado);
        $flujo    = $this->getFlujo($desde, $hasta);
        $productos = $this->getProductos($desde, $hasta);
        $indicadores = $this->getIndicadores($mes, $estado, $dineroEstado, $flujo, $productos);
        $tendencia = $this->getTendencia($mes, 6);
        $comparativo = $this->getComparativo($mes);

        return [
            'periodo'            => $mes,
            'periodo_label'      => $this->etiquetaMes($mes),
            'estado_resultados'  => $estado,
            'flujo'              => $flujo,
            'indicadores'        => $indicadores,
            'productos'          => $productos,
            'tendencia'          => $tendencia,
            'comparativo'        => $comparativo,
        ];
    }

    // ── Estado de resultados ─────────────────────────────

    private function getEstadoResultados(string $desde, string $hasta, ?array &$money = null): array
    {
        $ventas = $this->queryOne(
            "SELECT COUNT(*) AS pedidos,
                    COALESCE(SUM(total), 0)       AS total,
                    COALESCE(SUM(total_pagado),0) AS cobrado
             FROM ventas
             WHERE fecha_venta >= :desde AND fecha_venta < :hasta
               AND estado_pedido <> 'cancelado'",
            [':desde' => $desde, ':hasta' => $hasta]
        ) ?? ['pedidos' => 0, 'total' => 0, 'cobrado' => 0];

        $costo = $this->queryOne(
            "SELECT ROUND(COALESCE(SUM(
                        dv.cantidad * CASE
                          WHEN p.unidad_medida = 'canasta' AND p.kilos_por_canasta > 0
                            THEN p.precio_compra / p.kilos_por_canasta
                          ELSE p.precio_compra
                        END
                    ), 0), 2) AS total
             FROM detalle_venta dv
             JOIN ventas v    ON v.id = dv.venta_id
             JOIN productos p ON p.id = dv.producto_id
             WHERE v.fecha_venta >= :desde AND v.fecha_venta < :hasta
               AND v.estado_pedido <> 'cancelado'",
            [':desde' => $desde, ':hasta' => $hasta]
        ) ?? ['total' => 0];

        $gastos = $this->getGastosOperativos($desde, $hasta);

        $ingresos          = $this->dinero($ventas['total']);
        $costoVentas       = $this->dinero($costo['total']);
        $gastosOperativos  = $gastos['total'];
        $utilidadBruta     = $ingresos->subtract($costoVentas);
        $utilidadOperativa = $utilidadBruta->subtract($gastosOperativos);
        $centavosVentas    = $ingresos->toCents();

        // Los indicadores siguen calculando sobre centavos, no sobre el float
        // que ya se preparó para el JSON.
        $money = [
            'ingresos'      => $ingresos,
            'utilidad_bruta' => $utilidadBruta,
            'gastos'        => $gastosOperativos,
            'costo_ventas'  => $costoVentas,
        ];

        return [
            'ingresos_operacionales' => $this->decimal($ingresos),
            'pedidos'                => (int) $ventas['pedidos'],
            'cobrado'                => $this->decimal($this->dinero($ventas['cobrado'])),
            'costo_ventas'           => $this->decimal($costoVentas),
            'utilidad_bruta'         => $this->decimal($utilidadBruta),
            'gastos_operativos'      => $this->decimal($gastosOperativos),
            'utilidad_operativa'     => $this->decimal($utilidadOperativa),
            'margen_bruto'           => $centavosVentas > 0
                ? round($utilidadBruta->toCents() / $centavosVentas * 100, 1)
                : 0.0,
            'margen_operativo'       => $centavosVentas > 0
                ? round($utilidadOperativa->toCents() / $centavosVentas * 100, 1)
                : 0.0,
            'detalle_gastos'         => $gastos['detalle'],
            'gastos_por_categoria'   => $gastos['por_categoria'],
        ];
    }

    private function getGastosOperativos(string $desde, string $hasta): array
    {
        $detalle = $this->query(
            "SELECT tg.nombre, tg.categoria, COALESCE(SUM(x.monto), 0) AS monto
             FROM (
                 SELECT tipo_gasto_id, monto, fecha FROM gastos_compra
                 UNION ALL
                 SELECT tipo_gasto_id, monto, fecha FROM gastos_reparto
             ) x
             JOIN tipos_gasto tg ON tg.id = x.tipo_gasto_id
             WHERE x.fecha >= :desde AND x.fecha < :hasta
             GROUP BY tg.id, tg.nombre, tg.categoria
             ORDER BY monto DESC",
            [':desde' => $desde, ':hasta' => $hasta]
        );

        $total = Money::zero();
        $porCategoria = [];
        foreach ($detalle as &$g) {
            $monto = $this->dinero($g['monto']);
            $g['monto'] = $this->decimal($monto);
            $total = $total->add($monto);
            $cat = (string) $g['categoria'];
            $porCategoria[$cat] = ($porCategoria[$cat] ?? Money::zero())->add($monto);
        }
        unset($g);

        $categorias = [];
        foreach ($porCategoria as $categoria => $monto) {
            $categorias[] = ['categoria' => $categoria, 'monto' => $monto];
        }
        usort(
            $categorias,
            static fn(array $a, array $b): int => $b['monto']->toCents() <=> $a['monto']->toCents()
        );
        $categorias = array_map(
            fn(array $c): array => ['categoria' => $c['categoria'], 'monto' => $this->decimal($c['monto'])],
            $categorias
        );

        return ['total' => $total, 'detalle' => $detalle, 'por_categoria' => $categorias];
    }

    // ── Flujo de caja ────────────────────────────────────

    private function getFlujo(string $desde, string $hasta): array
    {
        $ingresos = $this->queryOne(
            "SELECT COALESCE(SUM(monto), 0) AS total, COUNT(*) AS num
             FROM pagos
             WHERE fecha_pago >= :desde AND fecha_pago < :hasta",
            [':desde' => $desde, ':hasta' => $hasta]
        ) ?? ['total' => 0, 'num' => 0];

        $egresos = $this->queryOne(
            "SELECT COALESCE(SUM(total_inversion), 0) AS total, COUNT(*) AS num
             FROM compras
             WHERE fecha_compra >= :desde AND fecha_compra < :hasta",
            [':desde' => $desde, ':hasta' => $hasta]
        ) ?? ['total' => 0, 'num' => 0];

        $saldos = $this->query(
            "SELECT destino_dinero,
                    COALESCE(SUM(monto), 0) AS total,
                    COUNT(*) AS transacciones
             FROM pagos
             WHERE fecha_pago >= :desde AND fecha_pago < :hasta
             GROUP BY destino_dinero
             ORDER BY total DESC",
            [':desde' => $desde, ':hasta' => $hasta]
        );

        $porMedio = $this->query(
            "SELECT medio_pago,
                    COALESCE(SUM(monto), 0) AS total,
                    COUNT(*) AS transacciones
             FROM pagos
             WHERE fecha_pago >= :desde AND fecha_pago < :hasta
             GROUP BY medio_pago
             ORDER BY total DESC",
            [':desde' => $desde, ':hasta' => $hasta]
        );

        $egresosDetalle = $this->query(
            "SELECT c.id, c.fecha_compra, COALESCE(pr.nombre, 'Sin proveedor') AS proveedor,
                    c.total_productos, c.total_gastos, c.total_inversion, c.estado
             FROM compras c
             LEFT JOIN proveedores pr ON pr.id = c.proveedor_id
             WHERE c.fecha_compra >= :desde AND c.fecha_compra < :hasta
             ORDER BY c.fecha_compra DESC, c.id DESC",
            [':desde' => $desde, ':hasta' => $hasta]
        );

        foreach ($saldos as &$s) {
            $s['total'] = $this->decimal($this->dinero($s['total']));
            $s['transacciones'] = (int) $s['transacciones'];
        }
        unset($s);

        foreach ($porMedio as &$m) {
            $m['total'] = $this->decimal($this->dinero($m['total']));
            $m['transacciones'] = (int) $m['transacciones'];
        }
        unset($m);

        foreach ($egresosDetalle as &$e) {
            $e['id'] = (int) $e['id'];
            $e['total_productos'] = $this->decimal($this->dinero($e['total_productos']));
            $e['total_gastos'] = $this->decimal($this->dinero($e['total_gastos']));
            $e['total_inversion'] = $this->decimal($this->dinero($e['total_inversion']));
        }
        unset($e);

        $posicion = $this->queryOne(
            "SELECT
                (SELECT COALESCE(SUM(monto), 0) FROM pagos) -
                (SELECT COALESCE(SUM(total_inversion), 0) FROM compras) AS saldo"
        ) ?? ['saldo' => 0];

        $ingresosTotal = $this->dinero($ingresos['total']);
        $egresosTotal  = $this->dinero($egresos['total']);
        $neto          = $ingresosTotal->subtract($egresosTotal);

        return [
            'ingresos'          => $this->decimal($ingresosTotal),
            'egresos'           => $this->decimal($egresosTotal),
            'neto'              => $this->decimal($neto),
            'num_cobros'        => (int) $ingresos['num'],
            'num_compras'       => (int) $egresos['num'],
            'posicion_caja'     => $this->decimal($this->dinero($posicion['saldo'])),
            'saldos_destino'    => $saldos,
            'por_medio'         => $porMedio,
            'serie_diaria'      => $this->getSerieDiaria($desde, $hasta),
            'egresos_detalle'   => $egresosDetalle,
        ];
    }

    private function getSerieDiaria(string $desde, string $hasta): array
    {
        $ingresos = $this->query(
            "SELECT DATE(fecha_pago) AS fecha, COALESCE(SUM(monto), 0) AS total
             FROM pagos
             WHERE fecha_pago >= :desde AND fecha_pago < :hasta
             GROUP BY DATE(fecha_pago)",
            [':desde' => $desde, ':hasta' => $hasta]
        );

        $egresos = $this->query(
            "SELECT fecha_compra AS fecha, COALESCE(SUM(total_inversion), 0) AS total
             FROM compras
             WHERE fecha_compra >= :desde AND fecha_compra < :hasta
             GROUP BY fecha_compra",
            [':desde' => $desde, ':hasta' => $hasta]
        );

        $mapIngresos = [];
        foreach ($ingresos as $r) {
            $mapIngresos[(string) $r['fecha']] = $this->dinero($r['total']);
        }
        $mapEgresos = [];
        foreach ($egresos as $r) {
            $mapEgresos[(string) $r['fecha']] = $this->dinero($r['total']);
        }

        $inicio = new DateTimeImmutable($desde);
        $fin    = new DateTimeImmutable($hasta);
        $acum   = Money::zero();
        $serie  = [];

        for ($dia = $inicio; $dia < $fin; $dia = $dia->modify('+1 day')) {
            $fecha    = $dia->format('Y-m-d');
            $ing      = $mapIngresos[$fecha] ?? Money::zero();
            $egr      = $mapEgresos[$fecha] ?? Money::zero();
            $neto     = $ing->subtract($egr);
            $acum     = $acum->add($neto);

            $serie[] = [
                'fecha'      => $fecha,
                'label'      => $dia->format('d/m'),
                'ingresos'   => $this->decimal($ing),
                'egresos'    => $this->decimal($egr),
                'neto'       => $this->decimal($neto),
                'acumulado'  => $this->decimal($acum),
            ];
        }

        return $serie;
    }

    // ── Productos ────────────────────────────────────────

    private function getProductos(string $desde, string $hasta): array
    {
        $rows = $this->query(
            "SELECT p.id, p.nombre, p.unidad_medida,
                    COALESCE(SUM(dv.cantidad), 0) AS unidades,
                    COALESCE(SUM(dv.subtotal), 0) AS ventas,
                    ROUND(COALESCE(SUM(
                        dv.cantidad * CASE
                          WHEN p.unidad_medida = 'canasta' AND p.kilos_por_canasta > 0
                            THEN p.precio_compra / p.kilos_por_canasta
                          ELSE p.precio_compra
                        END
                    ), 0), 2) AS costo
             FROM detalle_venta dv
             JOIN ventas v    ON v.id = dv.venta_id
             JOIN productos p ON p.id = dv.producto_id
             WHERE v.fecha_venta >= :desde AND v.fecha_venta < :hasta
               AND v.estado_pedido <> 'cancelado'
             GROUP BY p.id, p.nombre, p.unidad_medida
             ORDER BY ventas DESC",
            [':desde' => $desde, ':hasta' => $hasta]
        );

        $totalVentas = Money::zero();
        foreach ($rows as $r) {
            $totalVentas = $totalVentas->add($this->dinero($r['ventas']));
        }

        $productos = [];
        foreach ($rows as $r) {
            $ventas   = $this->dinero($r['ventas']);
            $costo    = $this->dinero($r['costo']);
            $utilidad = $ventas->subtract($costo);
            $centavosVentas = $ventas->toCents();

            $productos[] = [
                'id'             => (int) $r['id'],
                'nombre'         => (string) $r['nombre'],
                'unidad_medida'  => (string) $r['unidad_medida'],
                'unidades'       => (float) $r['unidades'],
                'ventas'         => $this->decimal($ventas),
                'costo'          => $this->decimal($costo),
                'utilidad'       => $this->decimal($utilidad),
                'margen'         => $centavosVentas > 0
                    ? round($utilidad->toCents() / $centavosVentas * 100, 1)
                    : 0.0,
                'participacion'  => $totalVentas->toCents() > 0
                    ? round($centavosVentas / $totalVentas->toCents() * 100, 1)
                    : 0.0,
            ];
        }

        return $productos;
    }

    // ── Indicadores ──────────────────────────────────────

    private function getIndicadores(
        string $mes,
        array $estado,
        array $dinero,
        array $flujo,
        array $productos,
    ): array {
        $cartera = $this->queryOne(
            "SELECT COALESCE(SUM(saldo_pendiente), 0) AS total
             FROM ventas
             WHERE saldo_pendiente > 0 AND estado_pedido <> 'cancelado'"
        ) ?? ['total' => 0];

        $inventario = $this->queryOne(
            "SELECT ROUND(COALESCE(SUM(
                        p.stock_actual * CASE
                          WHEN p.unidad_medida = 'canasta' AND p.kilos_por_canasta > 0
                            THEN p.precio_compra / p.kilos_por_canasta
                          ELSE p.precio_compra
                        END
                    ), 0), 2) AS valor
             FROM productos p
             WHERE p.activo = 1"
        ) ?? ['valor' => 0];

        $previo = (new DateTimeImmutable($mes . '-01'))->modify('-1 month')->format('Y-m');
        $ventasPrevias = $this->queryOne(
            "SELECT COALESCE(SUM(total), 0) AS total
             FROM ventas
             WHERE DATE_FORMAT(fecha_venta, '%Y-%m') = :mes
               AND estado_pedido <> 'cancelado'",
            [':mes' => $previo]
        ) ?? ['total' => 0];

        $ventas        = $dinero['ingresos'];
        $utilidadBruta = $dinero['utilidad_bruta'];
        $gastos        = $dinero['gastos'];
        $costoVentas   = $dinero['costo_ventas'];
        $carteraM      = $this->dinero($cartera['total']);
        $valorInvM     = $this->dinero($inventario['valor']);
        $ventasAntM    = $this->dinero($ventasPrevias['total']);

        $ventasCents    = $ventas->toCents();
        $utilidadCents  = $utilidadBruta->toCents();
        $gastosCents    = $gastos->toCents();
        $costoCents     = $costoVentas->toCents();
        $carteraCents   = $carteraM->toCents();
        $valorInvCents  = $valorInvM->toCents();
        $ventasAntCents = $ventasAntM->toCents();

        $margenRatio = $ventasCents > 0 ? $utilidadCents / $ventasCents : 0.0;

        return [
            'ticket_promedio'      => $estado['pedidos'] > 0 ? round($ventasCents / 100 / $estado['pedidos'], 0) : 0.0,
            'margen_bruto'         => $estado['margen_bruto'],
            'margen_operativo'     => $estado['margen_operativo'],
            'punto_equilibrio'     => $margenRatio > 0 ? round($gastosCents / $margenRatio / 100, 0) : 0.0,
            'cartera'              => $this->decimal($carteraM),
            'dso'                  => $ventasCents > 0 ? round($carteraCents / ($ventasCents / 30), 1) : 0.0,
            'rotacion_inventario'  => $valorInvCents > 0 ? round($costoCents / $valorInvCents, 2) : 0.0,
            'valor_inventario'     => $this->decimal($valorInvM),
            'crecimiento_ventas'   => $ventasAntCents > 0
                ? round(($ventasCents - $ventasAntCents) / $ventasAntCents * 100, 1)
                : null,
            'cartera_sobre_ventas' => $ventasCents > 0 ? round($carteraCents / $ventasCents * 100, 1) : 0.0,
            'cobertura_gastos'     => $gastosCents > 0 ? round($utilidadCents / $gastosCents, 2) : 0.0,
            'compras_mes'          => $flujo['egresos'],
            'flujo_neto'           => $flujo['neto'],
            'saldo_caja'           => $flujo['posicion_caja'],
            'pedidos'              => (int) $estado['pedidos'],
            'ventas'               => $this->decimal($ventas),
            'productos_con_venta'  => count($productos),
        ];
    }

    // ── Tendencia y comparativo ──────────────────────────

    private function getTendencia(string $mes, int $meses = 6): array
    {
        $base  = new DateTimeImmutable($mes . '-01');
        $lista = [];
        for ($i = $meses - 1; $i >= 0; $i--) {
            $lista[] = $base->modify("-{$i} months")->format('Y-m');
        }

        $desde = $lista[0] . '-01';
        $hasta = $base->modify('+1 month')->format('Y-m-d');

        $ventas = $this->query(
            "SELECT DATE_FORMAT(fecha_venta, '%Y-%m') AS mes,
                    COALESCE(SUM(total), 0) AS total
             FROM ventas
             WHERE fecha_venta >= :desde AND fecha_venta < :hasta
               AND estado_pedido <> 'cancelado'
             GROUP BY DATE_FORMAT(fecha_venta, '%Y-%m')",
            [':desde' => $desde, ':hasta' => $hasta]
        );

        $costos = $this->query(
            "SELECT DATE_FORMAT(v.fecha_venta, '%Y-%m') AS mes,
                    ROUND(COALESCE(SUM(
                        dv.cantidad * CASE
                          WHEN p.unidad_medida = 'canasta' AND p.kilos_por_canasta > 0
                            THEN p.precio_compra / p.kilos_por_canasta
                          ELSE p.precio_compra
                        END
                    ), 0), 2) AS total
             FROM detalle_venta dv
             JOIN ventas v    ON v.id = dv.venta_id
             JOIN productos p ON p.id = dv.producto_id
             WHERE v.fecha_venta >= :desde AND v.fecha_venta < :hasta
               AND v.estado_pedido <> 'cancelado'
             GROUP BY DATE_FORMAT(v.fecha_venta, '%Y-%m')",
            [':desde' => $desde, ':hasta' => $hasta]
        );

        $gastos = $this->query(
            "SELECT DATE_FORMAT(x.fecha, '%Y-%m') AS mes,
                    COALESCE(SUM(x.monto), 0) AS total
             FROM (
                 SELECT monto, fecha FROM gastos_compra
                 UNION ALL
                 SELECT monto, fecha FROM gastos_reparto
             ) x
             WHERE x.fecha >= :desde AND x.fecha < :hasta
             GROUP BY DATE_FORMAT(x.fecha, '%Y-%m')",
            [':desde' => $desde, ':hasta' => $hasta]
        );

        $cobros = $this->query(
            "SELECT DATE_FORMAT(fecha_pago, '%Y-%m') AS mes,
                    COALESCE(SUM(monto), 0) AS total
             FROM pagos
             WHERE fecha_pago >= :desde AND fecha_pago < :hasta
             GROUP BY DATE_FORMAT(fecha_pago, '%Y-%m')",
            [':desde' => $desde, ':hasta' => $hasta]
        );

        $compras = $this->query(
            "SELECT DATE_FORMAT(fecha_compra, '%Y-%m') AS mes,
                    COALESCE(SUM(total_inversion), 0) AS total
             FROM compras
             WHERE fecha_compra >= :desde AND fecha_compra < :hasta
             GROUP BY DATE_FORMAT(fecha_compra, '%Y-%m')",
            [':desde' => $desde, ':hasta' => $hasta]
        );

        $mapVentas  = $this->indexarPorMes($ventas);
        $mapCostos  = $this->indexarPorMes($costos);
        $mapGastos  = $this->indexarPorMes($gastos);
        $mapCobros  = $this->indexarPorMes($cobros);
        $mapCompras = $this->indexarPorMes($compras);

        $tendencia = [];
        foreach ($lista as $m) {
            $v  = $mapVentas[$m] ?? Money::zero();
            $c  = $mapCostos[$m] ?? Money::zero();
            $g  = $mapGastos[$m] ?? Money::zero();
            $cb = $mapCobros[$m] ?? Money::zero();
            $cp = $mapCompras[$m] ?? Money::zero();

            $tendencia[] = [
                'mes'               => $m,
                'label'             => $this->etiquetaMesCorta($m),
                'ventas'            => $this->decimal($v),
                'costo'             => $this->decimal($c),
                'utilidad_bruta'    => $this->decimal($v->subtract($c)),
                'gastos'            => $this->decimal($g),
                'utilidad_operativa'=> $this->decimal($v->subtract($c)->subtract($g)),
                'cobros'            => $this->decimal($cb),
                'compras'           => $this->decimal($cp),
                'flujo'             => $this->decimal($cb->subtract($cp)),
            ];
        }

        return $tendencia;
    }

    private function getComparativo(string $mes): array
    {
        $previo = (new DateTimeImmutable($mes . '-01'))->modify('-1 month')->format('Y-m');
        $desde  = $previo . '-01';
        $hasta  = (new DateTimeImmutable($desde))->modify('+1 month')->format('Y-m-d');

        $estado = $this->getEstadoResultados($desde, $hasta);
        $cobros = $this->queryOne(
            "SELECT COALESCE(SUM(monto), 0) AS total FROM pagos
             WHERE fecha_pago >= :desde AND fecha_pago < :hasta",
            [':desde' => $desde, ':hasta' => $hasta]
        ) ?? ['total' => 0];
        $compras = $this->queryOne(
            "SELECT COALESCE(SUM(total_inversion), 0) AS total FROM compras
             WHERE fecha_compra >= :desde AND fecha_compra < :hasta",
            [':desde' => $desde, ':hasta' => $hasta]
        ) ?? ['total' => 0];

        return [
            'periodo'           => $previo,
            'periodo_label'     => $this->etiquetaMes($previo),
            'ventas'            => $estado['ingresos_operacionales'],
            'utilidad_bruta'    => $estado['utilidad_bruta'],
            'utilidad_operativa'=> $estado['utilidad_operativa'],
            'cobros'            => $this->decimal($this->dinero($cobros['total'])),
            'compras'           => $this->decimal($this->dinero($compras['total'])),
        ];
    }

    // ── Utilidades ───────────────────────────────────────

    private function indexarPorMes(array $rows): array
    {
        $map = [];
        foreach ($rows as $r) {
            $map[(string) $r['mes']] = $this->dinero($r['total']);
        }
        return $map;
    }

    private function normalizarMes(string $mes): string
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) === 1 ? $mes : date('Y-m');
    }

    private function etiquetaMes(string $mes): string
    {
        $anio = (int) substr($mes, 0, 4);
        $num  = (int) substr($mes, 5, 2);
        return self::MESES_LARGOS[$num - 1] . ' ' . $anio;
    }

    private function etiquetaMesCorta(string $mes): string
    {
        $anio = substr($mes, 0, 4);
        $num  = (int) substr($mes, 5, 2);
        return self::MESES_CORTOS[$num - 1] . ' ' . $anio;
    }
}
