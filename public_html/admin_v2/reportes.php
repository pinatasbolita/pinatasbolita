<?php
require_once __DIR__ . '/includes/guard.php';
// Módulo Reportes — admin_v2
// Espera: $conexion, $rol_usuario, $nombre_usuario, $modulo


if (!function_exists('formatoMoneda')) {
    function formatoMoneda($valor) {
        $v = floatval($valor);
        if (abs($v - round($v)) < 0.001) return number_format($v, 0, '.', ',');
        return number_format($v, 2, '.', ',');
    }
}

// Helper con signo antes del $ (-$X en vez de $-X) — fuera del if para que SIEMPRE se defina
if (!function_exists('formatoMonedaConSigno')) {
    function formatoMonedaConSigno($valor) {
        $v = floatval($valor);
        return ($v < 0 ? '-$' : '$') . formatoMoneda(abs($v));
    }
}

// ─── Filtros de fecha ───────────────────────────────────────
$rango = $_GET['rango'] ?? 'mes';   // 'hoy', 'semana', 'mes', 'año', 'custom'
$mercado = $_GET['mercado'] ?? 'todos'; // 'todos', 'nacional', 'exportacion'
if (!in_array($mercado, ['todos', 'nacional', 'exportacion'], true)) {
    $mercado = 'todos';
}
$sql_m_v = '';
$sql_m_va = '';
$sql_m_p = '';
$sql_m_pa = '';
$sql_m_c = '';
if ($mercado === 'nacional') {
    $sql_m_v  = " AND cliente_id IN (SELECT id FROM clientes WHERE es_exportacion = 0) ";
    $sql_m_va = " AND v.cliente_id IN (SELECT id FROM clientes WHERE es_exportacion = 0) ";
    $sql_m_p  = " AND cliente_id IN (SELECT id FROM clientes WHERE es_exportacion = 0) ";
    $sql_m_pa = " AND p.cliente_id IN (SELECT id FROM clientes WHERE es_exportacion = 0) ";
    $sql_m_c  = " AND c.es_exportacion = 0 ";
} elseif ($mercado === 'exportacion') {
    $sql_m_v  = " AND cliente_id IN (SELECT id FROM clientes WHERE es_exportacion = 1) ";
    $sql_m_va = " AND v.cliente_id IN (SELECT id FROM clientes WHERE es_exportacion = 1) ";
    $sql_m_p  = " AND cliente_id IN (SELECT id FROM clientes WHERE es_exportacion = 1) ";
    $sql_m_pa = " AND p.cliente_id IN (SELECT id FROM clientes WHERE es_exportacion = 1) ";
    $sql_m_c  = " AND c.es_exportacion = 1 ";
}
$mercado_qs = '&mercado=' . urlencode($mercado);
$desde = trim($_GET['desde'] ?? '');
$hasta = trim($_GET['hasta'] ?? '');

$hoy = date('Y-m-d');

switch ($rango) {
    case 'hoy':
        $fecha_inicio = $hoy;
        $fecha_fin    = $hoy;
        break;
    case 'semana':
        $fecha_inicio = date('Y-m-d', strtotime('monday this week'));
        $fecha_fin    = date('Y-m-d', strtotime('sunday this week'));
        break;
    case 'año':
        $fecha_inicio = date('Y-01-01');
        $fecha_fin    = date('Y-12-31');
        break;
    case 'custom':
        $fecha_inicio = $desde !== '' && strtotime($desde) ? $desde : date('Y-m-01');
        $fecha_fin    = $hasta !== '' && strtotime($hasta) ? $hasta : $hoy;
        break;
    case 'mes':
    default:
        $fecha_inicio = date('Y-m-01');
        $fecha_fin    = date('Y-m-t');
        break;
}

$fecha_inicio_sistema = '2026-09-03';
if ($fecha_inicio < $fecha_inicio_sistema) {
    $fecha_inicio = $fecha_inicio_sistema;
}
if ($fecha_fin < $fecha_inicio) {
    $fecha_fin = $fecha_inicio;
}

$rango_label = [
    'hoy'    => 'Hoy',
    'semana' => 'Esta semana',
    'mes'    => 'Este mes',
    'año'    => ($fecha_inicio === $fecha_inicio_sistema ? 'Este año (desde 03/09/2026)' : 'Este año'),
    'custom' => date('d/m/Y', strtotime($fecha_inicio)) . ' — ' . date('d/m/Y', strtotime($fecha_fin)),
];
$rango_label_actual = $rango_label[$rango] ?? 'Este mes';

// ─── Período anterior automático (para comparativa MoM / WoW / YoY) ───
switch ($rango) {
    case 'hoy':
        $prev_inicio = date('Y-m-d', strtotime($fecha_inicio . ' -1 day'));
        $prev_fin    = $prev_inicio;
        $prev_label  = 'vs. ayer';
        break;
    case 'semana':
        $prev_inicio = date('Y-m-d', strtotime($fecha_inicio . ' -7 days'));
        $prev_fin    = date('Y-m-d', strtotime($fecha_fin . ' -7 days'));
        $prev_label  = 'vs. sem. ant.';
        break;
    case 'año':
        $prev_inicio = date('Y-m-d', strtotime($fecha_inicio . ' -1 year'));
        $prev_fin    = date('Y-m-d', strtotime($fecha_fin . ' -1 year'));
        $prev_label  = 'vs. año ant.';
        break;
    case 'custom':
        $dias_diff   = max(1, (int)round((strtotime($fecha_fin) - strtotime($fecha_inicio)) / 86400) + 1);
        $prev_fin    = date('Y-m-d', strtotime($fecha_inicio . ' -1 day'));
        $prev_inicio = date('Y-m-d', strtotime($prev_fin . ' -' . ($dias_diff - 1) . ' days'));
        $prev_label  = 'vs. per. ant.';
        break;
    case 'mes':
    default:
        $prev_inicio = date('Y-m-01', strtotime($fecha_inicio . ' -1 month'));
        $prev_fin    = date('Y-m-t', strtotime($prev_inicio));
        $prev_label  = 'vs. mes ant.';
        break;
}

if (!function_exists('renderDeltaBadge')) {
    function renderDeltaBadge($actual, $anterior, $invertirColor = false, $etiqueta = '') {
        $a = floatval($actual);
        $b = floatval($anterior);
        if ($b <= 0.001) {
            return '<span class="text-[10px] font-semibold text-slate-400">Sin base ' . htmlspecialchars($etiqueta) . '</span>';
        }
        $pct = round((($a - $b) / $b) * 100, 1);
        $subio = $pct > 0;
        $igual = abs($pct) < 0.05;
        if ($igual) {
            return '<span class="text-[10px] font-bold text-slate-500 tabular-nums">= 0% ' . htmlspecialchars($etiqueta) . '</span>';
        }
        $esBueno = $invertirColor ? !$subio : $subio;
        $color = $esBueno ? 'color:#0891b2;' : 'color:#d90d98;';
        $flecha = $subio ? '▲ +' : '▼ ';
        return '<span class="text-[10px] font-extrabold tabular-nums" style="' . $color . '">' . $flecha . number_format($pct, 1) . '% <span class="font-medium text-slate-400">' . htmlspecialchars($etiqueta) . '</span></span>';
    }
}

// ─── KPIs de VENTAS ─────────────────────────────────────────
$kpi_ventas = ['total' => 0, 'num' => 0, 'piezas' => 0, 'ticket' => 0];

$stmt = $conexion->prepare("
    SELECT COUNT(*) AS num, COALESCE(SUM(precio_de_venta), 0) AS total, COALESCE(SUM(total_piezas), 0) AS piezas
    FROM ventas
    WHERE DATE(fecha_venta) BETWEEN ? AND ? {$sql_m_v}
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$kpi_ventas['num']    = intval($row['num']);
$kpi_ventas['total']  = floatval($row['total']);
$kpi_ventas['piezas'] = intval($row['piezas']);
$kpi_ventas['ticket'] = $kpi_ventas['num'] > 0 ? $kpi_ventas['total'] / $kpi_ventas['num'] : 0;

// ─── Ventas por día (para gráfico de línea) ─────────────────
$ventas_por_dia = [];
$stmt = $conexion->prepare("
    SELECT DATE(fecha_venta) AS dia, COUNT(*) AS num, COALESCE(SUM(precio_de_venta), 0) AS total
    FROM ventas
    WHERE DATE(fecha_venta) BETWEEN ? AND ? {$sql_m_v}
    GROUP BY DATE(fecha_venta)
    ORDER BY dia ASC
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($v = $res->fetch_assoc()) {
    $ventas_por_dia[] = [
        'dia'   => $v['dia'],
        'label' => date('d/m', strtotime($v['dia'])),
        'num'   => intval($v['num']),
        'total' => floatval($v['total']),
    ];
}
$stmt->close();

// ─── Top 10 productos más vendidos ──────────────────────────
$top_productos = [];
$stmt = $conexion->prepare("
    SELECT p.id, p.nombre, SUM(vd.cantidad) AS piezas, SUM(vd.subtotal) AS monto
    FROM ventas_detalle vd
    INNER JOIN ventas v ON v.id = vd.venta_id
    LEFT JOIN productos p ON p.id = vd.producto_id
    WHERE DATE(v.fecha_venta) BETWEEN ? AND ? {$sql_m_va}
    GROUP BY vd.producto_id, p.nombre
    ORDER BY piezas DESC
    LIMIT 25
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($p = $res->fetch_assoc()) {
    $top_productos[] = [
        'nombre' => $p['nombre'] ?? 'Producto eliminado',
        'piezas' => intval($p['piezas']),
        'monto'  => floatval($p['monto']),
    ];
}
$stmt->close();

// ─── Top 10 clientes ────────────────────────────────────────
$top_clientes = [];
$stmt = $conexion->prepare("
    SELECT c.nombre_negocio, COUNT(v.id) AS num_ventas, COALESCE(SUM(v.precio_de_venta), 0) AS total
    FROM ventas v
    LEFT JOIN clientes c ON c.id = v.cliente_id
    WHERE DATE(v.fecha_venta) BETWEEN ? AND ? {$sql_m_va}
    GROUP BY v.cliente_id, c.nombre_negocio
    ORDER BY total DESC
    LIMIT 10
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($c = $res->fetch_assoc()) {
    $top_clientes[] = [
        'nombre' => $c['nombre_negocio'] ?? 'Cliente eliminado',
        'ventas' => intval($c['num_ventas']),
        'total'  => floatval($c['total']),
    ];
}
$stmt->close();

// ─── KPIs de INVENTARIO ─────────────────────────────────────
$kpi_inv = ['total' => 0, 'sin_stock' => 0, 'critico' => 0, 'valor' => 0];

$r = $conexion->query("SELECT COUNT(*) AS n FROM productos WHERE deleted_at IS NULL");
if ($r) $kpi_inv['total'] = intval($r->fetch_assoc()['n']);

$r = $conexion->query("SELECT COUNT(*) AS n FROM productos WHERE deleted_at IS NULL AND cantidad_disponible = 0");
if ($r) $kpi_inv['sin_stock'] = intval($r->fetch_assoc()['n']);

$r = $conexion->query("SELECT COUNT(*) AS n FROM productos WHERE deleted_at IS NULL AND cantidad_disponible BETWEEN 1 AND 5");
if ($r) $kpi_inv['critico'] = intval($r->fetch_assoc()['n']);

$r = $conexion->query("SELECT COALESCE(SUM(precio * cantidad_disponible), 0) AS v FROM productos WHERE deleted_at IS NULL");
if ($r) $kpi_inv['valor'] = floatval($r->fetch_assoc()['v']);

// ─── Top 10 productos con más stock ─────────────────────────
$top_stock = [];
$r = $conexion->query("
    SELECT nombre, cantidad_disponible, precio
    FROM productos
    WHERE deleted_at IS NULL
    ORDER BY cantidad_disponible DESC
    LIMIT 25
");
if ($r) {
    while ($p = $r->fetch_assoc()) {
        $top_stock[] = [
            'nombre' => $p['nombre'],
            'stock'  => intval($p['cantidad_disponible']),
            'valor'  => floatval($p['precio']) * intval($p['cantidad_disponible']),
        ];
    }
}

// ─── KPIs de COMPRAS ────────────────────────────────────────
$kpi_compras = ['total' => 0, 'num' => 0, 'ticket' => 0];

$stmt = $conexion->prepare("
    SELECT COUNT(*) AS num, COALESCE(SUM(mc.subtotal), 0) AS total
    FROM material_compras mc
    INNER JOIN inventario_materiales im ON im.id = mc.material_id
    WHERE mc.deleted_at IS NULL
      AND im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE(mc.fecha_compra) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$kpi_compras['num']    = intval($row['num']);
$kpi_compras['total']  = floatval($row['total']);
$kpi_compras['ticket'] = $kpi_compras['num'] > 0 ? $kpi_compras['total'] / $kpi_compras['num'] : 0;

// ─── Gasto por categoría de material ────────────────────────
$gasto_por_categoria = [];
$stmt = $conexion->prepare("
    SELECT cm.nombre AS categoria, COALESCE(SUM(mc.subtotal), 0) AS total
    FROM material_compras mc
    LEFT JOIN inventario_materiales im ON im.id = mc.material_id
    LEFT JOIN categorias_materiales cm ON cm.id = im.categoria_id
    WHERE mc.deleted_at IS NULL
      AND im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE(mc.fecha_compra) BETWEEN ? AND ?
    GROUP BY im.categoria_id, cm.nombre
    ORDER BY total DESC
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($c = $res->fetch_assoc()) {
    $gasto_por_categoria[] = [
        'nombre' => $c['categoria'] ?? 'Sin categoría',
        'total'  => floatval($c['total']),
    ];
}
$stmt->close();

// ─── Top 10 proveedores ─────────────────────────────────────
$top_proveedores = [];
$stmt = $conexion->prepare("
    SELECT mc.proveedor, COUNT(*) AS num, COALESCE(SUM(mc.subtotal), 0) AS total
    FROM material_compras mc
    INNER JOIN inventario_materiales im ON im.id = mc.material_id
    WHERE mc.deleted_at IS NULL
      AND im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE(mc.fecha_compra) BETWEEN ? AND ? AND mc.proveedor IS NOT NULL AND mc.proveedor != ''
    GROUP BY mc.proveedor
    ORDER BY total DESC
    LIMIT 10
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($p = $res->fetch_assoc()) {
    $top_proveedores[] = [
        'nombre' => $p['proveedor'],
        'compras' => intval($p['num']),
        'total'   => floatval($p['total']),
    ];
}
$stmt->close();


// ─── KPIs de FINANZAS ───────────────────────────────────────
// Ingresos (cash-flow, excluye migración histórica)
$fin_ingresos = ['total' => 0, 'num' => 0];
$stmt = $conexion->prepare("
    SELECT COUNT(*) AS num, COALESCE(SUM(monto), 0) AS total
    FROM pagos_recibidos
    WHERE deleted_at IS NULL
      AND (nota IS NULL OR nota <> 'Migración histórica')
      AND DATE(fecha_pago) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
$fin_ingresos['num']   = intval($row['num']);
$fin_ingresos['total'] = floatval($row['total']);

// Gastos de materiales de producción (excluye operativos 14-19)
$fin_mat_prod = ['total' => 0, 'num' => 0];
$stmt = $conexion->prepare("
    SELECT COUNT(*) AS num, COALESCE(SUM(mc.subtotal), 0) AS total
    FROM material_compras mc
    INNER JOIN inventario_materiales im ON im.id = mc.material_id
    WHERE mc.deleted_at IS NULL
      AND im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE(mc.fecha_compra) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
$fin_mat_prod['num']   = intval($row['num']);
$fin_mat_prod['total'] = floatval($row['total']);

// Gastos operativos
$fin_gastos_op = ['total' => 0, 'num' => 0];
$stmt = $conexion->prepare("
    SELECT COUNT(*) AS num, COALESCE(SUM(monto), 0) AS total
    FROM gastos_operativos
    WHERE deleted_at IS NULL
      AND fecha BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
$fin_gastos_op['num']   = intval($row['num']);
$fin_gastos_op['total'] = floatval($row['total']);

// Salarios pagados (por fecha_pago)
$fin_salarios = ['total' => 0, 'num' => 0];
$stmt = $conexion->prepare("
    SELECT COUNT(*) AS num, COALESCE(SUM(monto_neto), 0) AS total
    FROM empleado_pagos
    WHERE deleted_at IS NULL AND fecha_pago BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
$fin_salarios['num']   = intval($row['num']);
$fin_salarios['total'] = floatval($row['total']);

// Totales
$fin_total_gastos = $fin_mat_prod['total'] + $fin_gastos_op['total'] + $fin_salarios['total'];
$fin_balance      = $fin_ingresos['total'] - $fin_total_gastos;
$fin_margen       = $fin_ingresos['total'] > 0
    ? round(($fin_balance / $fin_ingresos['total']) * 100, 1)
    : 0;

// ─── Serie diaria: ingresos vs gastos ───────────────────────
$fin_serie = [];

$stmt = $conexion->prepare("
    SELECT DATE(fecha_pago) AS dia, COALESCE(SUM(monto), 0) AS total
    FROM pagos_recibidos
    WHERE deleted_at IS NULL
      AND (nota IS NULL OR nota <> 'Migración histórica')
      AND DATE(fecha_pago) BETWEEN ? AND ?
    GROUP BY DATE(fecha_pago)
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $d = $row['dia'];
    if (!isset($fin_serie[$d])) $fin_serie[$d] = ['ingresos' => 0, 'gastos' => 0];
    $fin_serie[$d]['ingresos'] += floatval($row['total']);
}
$stmt->close();

$stmt = $conexion->prepare("
    SELECT DATE(mc.fecha_compra) AS dia, COALESCE(SUM(mc.subtotal), 0) AS total
    FROM material_compras mc
    INNER JOIN inventario_materiales im ON im.id = mc.material_id
    WHERE mc.deleted_at IS NULL
      AND im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE(mc.fecha_compra) BETWEEN ? AND ?
    GROUP BY DATE(mc.fecha_compra)
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $d = $row['dia'];
    if (!isset($fin_serie[$d])) $fin_serie[$d] = ['ingresos' => 0, 'gastos' => 0];
    $fin_serie[$d]['gastos'] += floatval($row['total']);
}
$stmt->close();

$stmt = $conexion->prepare("
    SELECT fecha AS dia, COALESCE(SUM(monto), 0) AS total
    FROM gastos_operativos
    WHERE deleted_at IS NULL AND fecha BETWEEN ? AND ?
    GROUP BY fecha
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $d = $row['dia'];
    if (!isset($fin_serie[$d])) $fin_serie[$d] = ['ingresos' => 0, 'gastos' => 0];
    $fin_serie[$d]['gastos'] += floatval($row['total']);
}
$stmt->close();

$stmt = $conexion->prepare("
    SELECT fecha_pago AS dia, COALESCE(SUM(monto_neto), 0) AS total
    FROM empleado_pagos
    WHERE deleted_at IS NULL AND fecha_pago BETWEEN ? AND ?
    GROUP BY fecha_pago
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $d = $row['dia'];
    if (!isset($fin_serie[$d])) $fin_serie[$d] = ['ingresos' => 0, 'gastos' => 0];
    $fin_serie[$d]['gastos'] += floatval($row['total']);
}
$stmt->close();

ksort($fin_serie);
$fin_labels    = array_keys($fin_serie);
$fin_data_ing  = array_column($fin_serie, 'ingresos');
$fin_data_gas  = array_column($fin_serie, 'gastos');

// ═══════════════════════════════════════════════════════════════
// PACK FULL FINANZAS — Cálculos adicionales
// ═══════════════════════════════════════════════════════════════

// ─── Periodo anterior (mismo tamaño) ─────────────────────────
$dias_periodo    = (strtotime($fecha_fin) - strtotime($fecha_inicio)) / 86400 + 1;
$fecha_fin_ant   = date('Y-m-d', strtotime($fecha_inicio . ' -1 day'));
$fecha_inicio_ant= date('Y-m-d', strtotime($fecha_fin_ant . ' -' . ($dias_periodo - 1) . ' days'));

$prev_ingresos = 0;
$stmt = $conexion->prepare("SELECT COALESCE(SUM(monto),0) AS total FROM pagos_recibidos WHERE deleted_at IS NULL  AND (nota IS NULL OR nota <> 'Migración histórica') AND DATE(fecha_pago) BETWEEN ? AND ?");
$stmt->bind_param('ss', $fecha_inicio_ant, $fecha_fin_ant);
$stmt->execute();
$prev_ingresos = floatval($stmt->get_result()->fetch_assoc()['total']);
$stmt->close();

$prev_mat_prod = 0;
$stmt = $conexion->prepare("SELECT COALESCE(SUM(mc.subtotal),0) AS total FROM material_compras mc INNER JOIN inventario_materiales im ON im.id = mc.material_id WHERE mc.deleted_at IS NULL AND im.categoria_id NOT IN (14,15,16,17,18,19) AND DATE(mc.fecha_compra) BETWEEN ? AND ?");
$stmt->bind_param('ss', $fecha_inicio_ant, $fecha_fin_ant);
$stmt->execute();
$prev_mat_prod = floatval($stmt->get_result()->fetch_assoc()['total']);
$stmt->close();

$prev_gastos_op = 0;
$stmt = $conexion->prepare("SELECT COALESCE(SUM(monto),0) AS total FROM gastos_operativos WHERE deleted_at IS NULL AND fecha BETWEEN ? AND ?");
$stmt->bind_param('ss', $fecha_inicio_ant, $fecha_fin_ant);
$stmt->execute();
$prev_gastos_op = floatval($stmt->get_result()->fetch_assoc()['total']);
$stmt->close();

$prev_salarios = 0;
$stmt = $conexion->prepare("SELECT COALESCE(SUM(monto_neto),0) AS total FROM empleado_pagos WHERE deleted_at IS NULL AND fecha_pago BETWEEN ? AND ?");
$stmt->bind_param('ss', $fecha_inicio_ant, $fecha_fin_ant);
$stmt->execute();
$prev_salarios = floatval($stmt->get_result()->fetch_assoc()['total']);
$stmt->close();

$prev_total_gastos = $prev_mat_prod + $prev_gastos_op + $prev_salarios;
$prev_balance = $prev_ingresos - $prev_total_gastos;
$prev_margen  = $prev_ingresos > 0 ? round(($prev_balance / $prev_ingresos) * 100, 1) : 0;

if (!function_exists('calcDeltaPct')) {
    function calcDeltaPct($actual, $anterior) {
        if ($anterior == 0) return $actual > 0 ? 100.0 : 0.0;
        return round((($actual - $anterior) / abs($anterior)) * 100, 1);
    }
}
$delta_ingresos = calcDeltaPct($fin_ingresos['total'], $prev_ingresos);
$delta_gastos   = calcDeltaPct($fin_total_gastos, $prev_total_gastos);
$delta_balance  = calcDeltaPct($fin_balance, $prev_balance);
$delta_margen   = $fin_margen - $prev_margen;

// ─── Balance acumulado del año ───────────────────────────────
$anio_ref = date('Y', strtotime($fecha_fin));
$anio_ini = max($anio_ref . '-01-01', $fecha_inicio_sistema);
$anio_fin = $anio_ref . '-12-31';
$balance_anual = 0;
$stmt = $conexion->prepare("
    SELECT
      (SELECT COALESCE(SUM(monto),0) FROM pagos_recibidos WHERE deleted_at IS NULL  AND (nota IS NULL OR nota <> 'Migración histórica') AND DATE(fecha_pago) BETWEEN ? AND ?)
    - (SELECT COALESCE(SUM(mc.subtotal),0) FROM material_compras mc INNER JOIN inventario_materiales im ON im.id = mc.material_id WHERE mc.deleted_at IS NULL AND im.categoria_id NOT IN (14,15,16,17,18,19) AND DATE(mc.fecha_compra) BETWEEN ? AND ?)
    - (SELECT COALESCE(SUM(monto),0) FROM gastos_operativos WHERE deleted_at IS NULL AND fecha BETWEEN ? AND ?)
    - (SELECT COALESCE(SUM(monto_neto),0) FROM empleado_pagos WHERE deleted_at IS NULL AND fecha_pago BETWEEN ? AND ?) AS balance_anual
");
$stmt->bind_param('ssssssss', $anio_ini, $anio_fin, $anio_ini, $anio_fin, $anio_ini, $anio_fin, $anio_ini, $anio_fin);
$stmt->execute();
$balance_anual = floatval($stmt->get_result()->fetch_assoc()['balance_anual']);
$stmt->close();

// ─── Nómina por empleado (detalle) ───────────────────────────
$nomina_detalle = [];
$stmt = $conexion->prepare("
    SELECT e.id, e.nombre, e.apellido_paterno, e.apellido_materno,
           COUNT(*) AS num_pagos,
           COALESCE(SUM(ep.dias_trabajados),0) AS dias_total,
           COALESCE(SUM(ep.monto_bruto),0) AS bruto,
           COALESCE(SUM(ep.bono),0) AS bonos,
           COALESCE(SUM(ep.descuento),0) AS descuentos,
           COALESCE(SUM(ep.monto_neto),0) AS neto
    FROM empleado_pagos ep
    INNER JOIN empleados e ON e.id = ep.empleado_id
    WHERE ep.deleted_at IS NULL AND ep.fecha_pago BETWEEN ? AND ?
    GROUP BY e.id, e.nombre, e.apellido_paterno, e.apellido_materno
    ORDER BY neto DESC
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $nomina_detalle[] = $row;
$stmt->close();

// ─── Gastos op por categoría ─────────────────────────────────
$gastos_op_cat = [];
$stmt = $conexion->prepare("
    SELECT c.nombre, COUNT(*) AS num, COALESCE(SUM(go.monto),0) AS total
    FROM gastos_operativos go
    INNER JOIN gastos_operativos_categorias c ON c.id = go.categoria_id
    WHERE go.deleted_at IS NULL AND go.fecha BETWEEN ? AND ?
    GROUP BY c.id, c.nombre
    ORDER BY total DESC
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $gastos_op_cat[] = $row;
$stmt->close();
$total_gastos_op_cat = array_sum(array_column($gastos_op_cat, 'total'));

// ─── Top proveedores de materiales ───────────────────────────
$top_proveedores_fin = [];
$stmt = $conexion->prepare("
    SELECT COALESCE(NULLIF(mc.proveedor, ''), 'Sin proveedor') AS proveedor,
           COUNT(*) AS num, COALESCE(SUM(mc.subtotal),0) AS total
    FROM material_compras mc
    INNER JOIN inventario_materiales im ON im.id = mc.material_id
    WHERE mc.deleted_at IS NULL
      AND im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE(mc.fecha_compra) BETWEEN ? AND ?
    GROUP BY proveedor
    ORDER BY total DESC
    LIMIT 8
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $top_proveedores_fin[] = $row;
$stmt->close();

// ─── Tendencia 12 meses ──────────────────────────────────────
$tendencia_12m = [];
for ($i = 11; $i >= 0; $i--) {
    $mes_ref = date('Y-m', strtotime("-$i months", strtotime($fecha_fin)));
    $tendencia_12m[$mes_ref] = ['ingresos' => 0, 'gastos' => 0];
}
$mes_min = array_key_first($tendencia_12m);
$mes_max = array_key_last($tendencia_12m);

$stmt = $conexion->prepare("
    SELECT DATE_FORMAT(fecha_pago, '%Y-%m') AS mes, COALESCE(SUM(monto),0) AS total
    FROM pagos_recibidos
    WHERE deleted_at IS NULL AND (nota IS NULL OR nota <> 'Migración histórica')
      AND DATE_FORMAT(fecha_pago, '%Y-%m') BETWEEN ? AND ?
    GROUP BY mes
");
$stmt->bind_param('ss', $mes_min, $mes_max);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    if (isset($tendencia_12m[$row['mes']])) $tendencia_12m[$row['mes']]['ingresos'] = floatval($row['total']);
}
$stmt->close();

$stmt = $conexion->prepare("
    SELECT DATE_FORMAT(mc.fecha_compra, '%Y-%m') AS mes, COALESCE(SUM(mc.subtotal),0) AS total
    FROM material_compras mc
    INNER JOIN inventario_materiales im ON im.id = mc.material_id
    WHERE mc.deleted_at IS NULL AND im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE_FORMAT(mc.fecha_compra, '%Y-%m') BETWEEN ? AND ?
    GROUP BY mes
");
$stmt->bind_param('ss', $mes_min, $mes_max);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    if (isset($tendencia_12m[$row['mes']])) $tendencia_12m[$row['mes']]['gastos'] += floatval($row['total']);
}
$stmt->close();

$stmt = $conexion->prepare("
    SELECT DATE_FORMAT(fecha, '%Y-%m') AS mes, COALESCE(SUM(monto),0) AS total
    FROM gastos_operativos
    WHERE deleted_at IS NULL AND DATE_FORMAT(fecha, '%Y-%m') BETWEEN ? AND ?
    GROUP BY mes
");
$stmt->bind_param('ss', $mes_min, $mes_max);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    if (isset($tendencia_12m[$row['mes']])) $tendencia_12m[$row['mes']]['gastos'] += floatval($row['total']);
}
$stmt->close();

$stmt = $conexion->prepare("
    SELECT DATE_FORMAT(fecha_pago, '%Y-%m') AS mes, COALESCE(SUM(monto_neto),0) AS total
    FROM empleado_pagos
    WHERE deleted_at IS NULL AND DATE_FORMAT(fecha_pago, '%Y-%m') BETWEEN ? AND ?
    GROUP BY mes
");
$stmt->bind_param('ss', $mes_min, $mes_max);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    if (isset($tendencia_12m[$row['mes']])) $tendencia_12m[$row['mes']]['gastos'] += floatval($row['total']);
}
$stmt->close();

$tend_labels = array_keys($tendencia_12m);
$tend_ing    = array_column($tendencia_12m, 'ingresos');
$tend_gas    = array_column($tendencia_12m, 'gastos');

// ─── Métodos de pago ─────────────────────────────────────────
$metodos_pago = [];
$stmt = $conexion->prepare("
    SELECT metodo_pago, COUNT(*) AS num, COALESCE(SUM(monto),0) AS total
    FROM pagos_recibidos
    WHERE deleted_at IS NULL AND (nota IS NULL OR nota <> 'Migración histórica')
      AND DATE(fecha_pago) BETWEEN ? AND ?
    GROUP BY metodo_pago
    ORDER BY total DESC
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $metodos_pago[] = $row;
$stmt->close();

// ─── Promedios diarios (solo días transcurridos hasta hoy) ───
$fecha_fin_real     = ($fecha_fin > $hoy) ? $hoy : $fecha_fin;
$dias_transcurridos = max(1, (int)round((strtotime($fecha_fin_real) - strtotime($fecha_inicio)) / 86400) + 1);
$prom_ingreso_dia   = $fin_ingresos['total'] / $dias_transcurridos;
$prom_gasto_dia     = $fin_total_gastos / $dias_transcurridos;
$prom_balance_dia   = $prom_ingreso_dia - $prom_gasto_dia;

// ─── Top/peores días ─────────────────────────────────────────
$dias_ranking = [];
foreach ($fin_serie as $dia => $vals) {
    $dias_ranking[] = [
        'dia' => $dia,
        'ingresos' => $vals['ingresos'],
        'gastos' => $vals['gastos'],
        'balance' => $vals['ingresos'] - $vals['gastos']
    ];
}
usort($dias_ranking, function($a, $b) { return $b['balance'] <=> $a['balance']; });
$top_dias    = array_slice($dias_ranking, 0, 5);
$peores_dias = array_slice(array_reverse($dias_ranking), 0, 5);

// ─── Punto de equilibrio ─────────────────────────────────────
$gastos_fijos     = $fin_gastos_op['total'] + $fin_salarios['total'];
$margen_contrib   = $fin_ingresos['total'] > 0
    ? ($fin_ingresos['total'] - $fin_mat_prod['total']) / $fin_ingresos['total']
    : 0;
$punto_equilibrio = $margen_contrib > 0 ? round($gastos_fijos / $margen_contrib) : 0;
$ventas_reales    = $fin_ingresos['total'];
$sobre_equilibrio = $ventas_reales - $punto_equilibrio;

// ═══════════════════════════════════════════════════════════════
// REPORTE ARMADORES — Cálculos
// ═══════════════════════════════════════════════════════════════

// ─── KPIs globales ─────────────────────────────────────
$arm_kpis = [
    "total_tareas"      => 0,
    "total_piezas"      => 0,
    "completadas"       => 0,
    "pendientes"        => 0,
    "prom_dias"         => 0,
    "pct_cumplimiento"  => 0,
];
$stmt = $conexion->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(cantidad),0) AS piezas,
        SUM(CASE WHEN estatus = 'Completado' THEN 1 ELSE 0 END) AS completadas,
        SUM(CASE WHEN estatus = 'Pendiente' THEN 1 ELSE 0 END) AS pendientes,
        AVG(CASE WHEN estatus = 'Completado' AND fecha_fin IS NOT NULL THEN DATEDIFF(fecha_fin, fecha_asignacion) END) AS prom_dias
    FROM produccion_asignaciones
    WHERE deleted_at IS NULL AND DATE(fecha_asignacion) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
$arm_kpis['total_tareas'] = intval($row['total'] ?? 0);
$arm_kpis['total_piezas'] = intval($row['piezas'] ?? 0);
$arm_kpis['completadas']  = intval($row['completadas'] ?? 0);
$arm_kpis['pendientes']   = intval($row['pendientes'] ?? 0);
$arm_kpis['prom_dias']    = round(floatval($row['prom_dias'] ?? 0), 1);
$arm_kpis['pct_cumplimiento'] = $arm_kpis['total_tareas'] > 0
    ? round(($arm_kpis['completadas'] / $arm_kpis['total_tareas']) * 100, 1)
    : 0;

// ─── Ranking por armador ───────────────────────────────
$arm_ranking = [];
$stmt = $conexion->prepare("
    SELECT pa.usuario_id,
           COALESCE(u.nombre, 'Sin asignar') AS armador,
           COUNT(*) AS tareas,
           COALESCE(SUM(pa.cantidad),0) AS piezas,
           SUM(CASE WHEN pa.estatus = 'Completado' THEN 1 ELSE 0 END) AS completadas,
           SUM(CASE WHEN pa.estatus = 'Pendiente' THEN 1 ELSE 0 END) AS pendientes,
           AVG(CASE WHEN pa.estatus = 'Completado' AND pa.fecha_fin IS NOT NULL THEN DATEDIFF(pa.fecha_fin, pa.fecha_asignacion) END) AS prom_dias
    FROM produccion_asignaciones pa
    LEFT JOIN usuarios u ON u.id = pa.usuario_id
    WHERE pa.deleted_at IS NULL AND DATE(pa.fecha_asignacion) BETWEEN ? AND ?
    GROUP BY pa.usuario_id, u.nombre
    ORDER BY piezas DESC, tareas DESC
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $row['pct'] = intval($row['tareas']) > 0
        ? round((intval($row['completadas']) / intval($row['tareas'])) * 100, 1)
        : 0;
    $row['prom_dias'] = round(floatval($row['prom_dias'] ?? 0), 1);
    $arm_ranking[] = $row;
}
$stmt->close();

// ─── Tendencia semanal (últimas 8 semanas) ─────────────
$arm_tend = [];
for ($i = 7; $i >= 0; $i--) {
    $lunes = date('Y-m-d', strtotime("monday this week -$i week", strtotime($fecha_fin)));
    $dom   = date('Y-m-d', strtotime("sunday this week -$i week", strtotime($fecha_fin)));
    $arm_tend[$lunes] = ['inicio' => $lunes, 'fin' => $dom, 'piezas' => 0, 'tareas' => 0];
}
$arm_tend_min = array_key_first($arm_tend);
$arm_tend_max = date('Y-m-d', strtotime('sunday this week', strtotime($fecha_fin)));
$stmt = $conexion->prepare("
    SELECT YEARWEEK(fecha_asignacion, 1) AS yw,
           COALESCE(SUM(cantidad),0) AS piezas,
           COUNT(*) AS tareas
    FROM produccion_asignaciones
    WHERE deleted_at IS NULL AND DATE(fecha_asignacion) BETWEEN ? AND ?
    GROUP BY yw
");
$stmt->bind_param('ss', $arm_tend_min, $arm_tend_max);
$stmt->execute();
$res = $stmt->get_result();
$arm_tend_data = [];
while ($row = $res->fetch_assoc()) {
    $arm_tend_data[intval($row['yw'])] = ['piezas' => intval($row['piezas']), 'tareas' => intval($row['tareas'])];
}
$stmt->close();

foreach ($arm_tend as $lunes => $info) {
    $yw = intval(date('YW', strtotime($lunes)));
    if (isset($arm_tend_data[$yw])) {
        $arm_tend[$lunes]['piezas'] = $arm_tend_data[$yw]['piezas'];
        $arm_tend[$lunes]['tareas'] = $arm_tend_data[$yw]['tareas'];
    }
}
$arm_tend_labels  = [];
$arm_tend_piezas  = [];
$arm_tend_tareas  = [];
foreach ($arm_tend as $lunes => $info) {
    $arm_tend_labels[] = date('d/m', strtotime($lunes));
    $arm_tend_piezas[] = $info['piezas'];
    $arm_tend_tareas[] = $info['tareas'];
}

// ─── Alertas: pendientes viejas + armadores inactivos ─
$arm_pendientes_viejas = [];
$stmt = $conexion->prepare("
    SELECT pa.id, pa.cantidad, pa.prioridad, pa.fecha_asignacion,
           DATEDIFF(NOW(), pa.fecha_asignacion) AS dias,
           COALESCE(u.nombre, 'Sin asignar') AS armador,
           COALESCE(p.nombre, '—') AS producto
    FROM produccion_asignaciones pa
    LEFT JOIN usuarios u ON u.id = pa.usuario_id
    LEFT JOIN productos p ON p.id = pa.producto_id
    WHERE pa.deleted_at IS NULL AND pa.estatus = 'Pendiente'
      AND DATEDIFF(NOW(), pa.fecha_asignacion) >= 7
    ORDER BY dias DESC, pa.prioridad DESC
    LIMIT 10
");
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $arm_pendientes_viejas[] = $row;
$stmt->close();

$arm_inactivos = [];
$stmt = $conexion->query("
    SELECT u.id, u.nombre
    FROM usuarios u
    WHERE u.rol = 'armador' AND u.activo = 1 AND u.deleted_at IS NULL
      AND u.id NOT IN (
        SELECT DISTINCT usuario_id FROM produccion_asignaciones
        WHERE deleted_at IS NULL AND DATE(fecha_asignacion) BETWEEN '" . $fecha_inicio . "' AND '" . $fecha_fin . "'
      )
");
if ($stmt) { while ($row = $stmt->fetch_assoc()) $arm_inactivos[] = $row; }



// ─── KPIs de GASTOS (nomina + compras + operativos) ─────────
$kpi_gastos = [
    'nomina'      => ['total' => 0, 'num' => 0],
    'compras'     => ['total' => 0, 'num' => 0],
    'operativos'  => ['total' => 0, 'num' => 0],
    'total'       => 0,
    'num_total'   => 0,
];

// Control de inclusión de aguinaldos en Gastos (1 = incluir, 0 = excluir)
$incluir_aguinaldos = (($_GET['aguinaldos'] ?? '1') !== '0');
$kpi_gastos['aguinaldo'] = ['num' => 0, 'total' => 0];

// Nómina ordinaria y Aguinaldos separados (empleado_pagos.tipo_pago)
$stmt = $conexion->prepare("
    SELECT tipo_pago, COUNT(*) AS num, COALESCE(SUM(monto_neto), 0) AS total
    FROM empleado_pagos
    WHERE deleted_at IS NULL
      AND fecha_pago BETWEEN ? AND ?
    GROUP BY tipo_pago
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$resNom = $stmt->get_result();
while ($row = $resNom->fetch_assoc()) {
    if (($row['tipo_pago'] ?? 'nomina') === 'aguinaldo') {
        $kpi_gastos['aguinaldo']['num']   = intval($row['num']);
        $kpi_gastos['aguinaldo']['total'] = floatval($row['total']);
    } else {
        $kpi_gastos['nomina']['num']   = intval($row['num']);
        $kpi_gastos['nomina']['total'] = floatval($row['total']);
    }
}
$stmt->close();

// Compras (solo materiales de producción — excluye categorías 14-19)
$stmt = $conexion->prepare("
    SELECT COUNT(*) AS num, COALESCE(SUM(mc.subtotal), 0) AS total
    FROM material_compras mc
    INNER JOIN inventario_materiales im ON im.id = mc.material_id
    WHERE mc.deleted_at IS NULL
      AND im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE(mc.fecha_compra) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
$kpi_gastos['compras']['num']   = intval($row['num']);
$kpi_gastos['compras']['total'] = floatval($row['total']);

// Gastos operativos
$stmt = $conexion->prepare("
    SELECT COUNT(*) AS num, COALESCE(SUM(monto), 0) AS total
    FROM gastos_operativos
    WHERE deleted_at IS NULL
      AND fecha BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
$kpi_gastos['operativos']['num']   = intval($row['num']);
$kpi_gastos['operativos']['total'] = floatval($row['total']);

// Totales exactos al peso (evita diferencia de $1 por redondeo individual)
$ag_total_efectivo = $incluir_aguinaldos ? round($kpi_gastos['aguinaldo']['total']) : 0;
$ag_num_efectivo   = $incluir_aguinaldos ? $kpi_gastos['aguinaldo']['num'] : 0;

$kpi_gastos['total'] = round($kpi_gastos['nomina']['total'])
                     + $ag_total_efectivo
                     + round($kpi_gastos['compras']['total'])
                     + round($kpi_gastos['operativos']['total']);
// Total Gastos período anterior (para comparativa)
$kpi_gastos_prev = ['nomina' => 0.0, 'aguinaldo' => 0.0, 'compras' => 0.0, 'operativos' => 0.0, 'total' => 0.0];
$stGP = $conexion->prepare("SELECT tipo_pago, COALESCE(SUM(monto_neto),0) AS t FROM empleado_pagos WHERE deleted_at IS NULL AND fecha_pago BETWEEN ? AND ? GROUP BY tipo_pago");
if ($stGP) {
    $stGP->bind_param('ss', $prev_inicio, $prev_fin);
    $stGP->execute();
    $rGP = $stGP->get_result();
    while ($rg = $rGP->fetch_assoc()) {
        if (($rg['tipo_pago'] ?? 'nomina') === 'aguinaldo') $kpi_gastos_prev['aguinaldo'] = floatval($rg['t']);
        else $kpi_gastos_prev['nomina'] = floatval($rg['t']);
    }
    $stGP->close();
}
$stGP = $conexion->prepare("SELECT COALESCE(SUM(mc.subtotal),0) AS t FROM material_compras mc INNER JOIN inventario_materiales im ON im.id = mc.material_id WHERE mc.deleted_at IS NULL AND im.categoria_id NOT IN (14,15,16,17,18,19) AND DATE(mc.fecha_compra) BETWEEN ? AND ?");
if ($stGP) {
    $stGP->bind_param('ss', $prev_inicio, $prev_fin);
    $stGP->execute();
    $kpi_gastos_prev['compras'] = floatval($stGP->get_result()->fetch_assoc()['t'] ?? 0);
    $stGP->close();
}
$stGP = $conexion->prepare("SELECT COALESCE(SUM(monto),0) AS t FROM gastos_operativos WHERE deleted_at IS NULL AND fecha BETWEEN ? AND ?");
if ($stGP) {
    $stGP->bind_param('ss', $prev_inicio, $prev_fin);
    $stGP->execute();
    $kpi_gastos_prev['operativos'] = floatval($stGP->get_result()->fetch_assoc()['t'] ?? 0);
    $stGP->close();
}
$kpi_gastos_prev['total'] = round($kpi_gastos_prev['nomina'])
                          + ($incluir_aguinaldos ? round($kpi_gastos_prev['aguinaldo']) : 0)
                          + round($kpi_gastos_prev['compras'])
                          + round($kpi_gastos_prev['operativos']);

$kpi_gastos['num_total'] = $kpi_gastos['nomina']['num']
                         + $ag_num_efectivo
                         + $kpi_gastos['compras']['num']
                         + $kpi_gastos['operativos']['num'];

// ─── Gastos operativos por categoría (para tabla) ───────────
$gastos_op_por_cat = [];
$stmt = $conexion->prepare("
    SELECT gc.nombre AS categoria, 
           COUNT(go.id) AS num, 
           COALESCE(SUM(go.monto), 0) AS total
    FROM gastos_operativos go
    INNER JOIN gastos_operativos_categorias gc ON gc.id = go.categoria_id
    WHERE go.deleted_at IS NULL
      AND go.fecha BETWEEN ? AND ?
    GROUP BY gc.id, gc.nombre
    ORDER BY total DESC
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $gastos_op_por_cat[] = [
        'nombre' => $row['categoria'],
        'num'    => intval($row['num']),
        'total'  => floatval($row['total']),
    ];
}
$stmt->close();

// ─── Nómina por empleado (para tabla) ───────────────────────
$nomina_por_emp = [];
$stmt = $conexion->prepare("
    SELECT e.nombre, e.apellido_paterno,
           COUNT(ep.id) AS num_pagos,
           COALESCE(SUM(ep.monto_neto), 0) AS total
    FROM empleado_pagos ep
    INNER JOIN empleados e ON e.id = ep.empleado_id
    WHERE ep.deleted_at IS NULL
      AND ep.fecha_pago BETWEEN ? AND ?
      " . ($incluir_aguinaldos ? '' : "AND ep.tipo_pago = 'nomina'") . "
    GROUP BY e.id, e.nombre, e.apellido_paterno
    ORDER BY total DESC
    LIMIT 15
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $nomina_por_emp[] = [
        'nombre' => $row['nombre'] . ' ' . $row['apellido_paterno'],
        'num'    => intval($row['num_pagos']),
        'total'  => floatval($row['total']),
    ];
}
$stmt->close();

// ─── Compras por categoría (para tabla) ─────────────────────
$compras_por_cat = [];
$stmt = $conexion->prepare("
    SELECT cm.nombre AS categoria,
           COUNT(mc.id) AS num,
           COALESCE(SUM(mc.subtotal), 0) AS total
    FROM material_compras mc
    INNER JOIN inventario_materiales im ON im.id = mc.material_id
    INNER JOIN categorias_materiales cm ON cm.id = im.categoria_id
    WHERE mc.deleted_at IS NULL
      AND im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE(mc.fecha_compra) BETWEEN ? AND ?
    GROUP BY cm.id, cm.nombre
    ORDER BY total DESC
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $compras_por_cat[] = [
        'nombre' => $row['categoria'] ?? 'Sin categoría',
        'num'    => intval($row['num']),
        'total'  => floatval($row['total']),
    ];
}
$stmt->close();

// ─── Serie diaria de gastos ─────────────────────────────────
$gastos_serie = [];

// Nómina y Aguinaldos por día
$stmt = $conexion->prepare("
    SELECT fecha_pago AS dia, tipo_pago, COALESCE(SUM(monto_neto), 0) AS total
    FROM empleado_pagos
    WHERE deleted_at IS NULL AND fecha_pago BETWEEN ? AND ?
    GROUP BY fecha_pago, tipo_pago
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $d = $row['dia'];
    if (!isset($gastos_serie[$d])) $gastos_serie[$d] = ['nomina' => 0, 'aguinaldo' => 0, 'compras' => 0, 'operativos' => 0];
    if (($row['tipo_pago'] ?? 'nomina') === 'aguinaldo') {
        if ($incluir_aguinaldos) {
            $gastos_serie[$d]['aguinaldo'] += floatval($row['total']);
        }
    } else {
        $gastos_serie[$d]['nomina'] += floatval($row['total']);
    }
}
$stmt->close();

// Compras por día
$stmt = $conexion->prepare("
    SELECT DATE(mc.fecha_compra) AS dia, COALESCE(SUM(mc.subtotal), 0) AS total
    FROM material_compras mc
    INNER JOIN inventario_materiales im ON im.id = mc.material_id
    WHERE mc.deleted_at IS NULL
      AND im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE(mc.fecha_compra) BETWEEN ? AND ?
    GROUP BY DATE(mc.fecha_compra)
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $d = $row['dia'];
    if (!isset($gastos_serie[$d])) $gastos_serie[$d] = ['nomina' => 0, 'aguinaldo' => 0, 'compras' => 0, 'operativos' => 0];
    $gastos_serie[$d]['compras'] += floatval($row['total']);
}
$stmt->close();

// Operativos por día
$stmt = $conexion->prepare("
    SELECT fecha AS dia, COALESCE(SUM(monto), 0) AS total
    FROM gastos_operativos
    WHERE deleted_at IS NULL AND fecha BETWEEN ? AND ?
    GROUP BY fecha
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $d = $row['dia'];
    if (!isset($gastos_serie[$d])) $gastos_serie[$d] = ['nomina' => 0, 'aguinaldo' => 0, 'compras' => 0, 'operativos' => 0];
    $gastos_serie[$d]['operativos'] += floatval($row['total']);
}
$stmt->close();

ksort($gastos_serie);

$grafico_gastos = json_encode([
    'labels'     => array_keys($gastos_serie),
    'nomina'     => array_column($gastos_serie, 'nomina'),
    'aguinaldo'  => array_column($gastos_serie, 'aguinaldo'),
    'compras'    => array_column($gastos_serie, 'compras'),
    'operativos' => array_column($gastos_serie, 'operativos'),
], JSON_UNESCAPED_UNICODE);

// ─── KPIs de POR CLIENTE ────────────────────────────────────
$kpi_por_cliente = ['total_ventas' => 0, 'total_cobrado' => 0, 'saldo' => 0, 'num_clientes' => 0, 'pct_cobrado' => 0];

// Totales HISTÓRICOS (sin filtro de fecha, con toda la migración)
$r = $conexion->query("
    SELECT COALESCE(SUM(v.precio_de_venta), 0) AS ventas,
           COUNT(DISTINCT v.cliente_id) AS clientes
    FROM ventas v
    WHERE 1=1 {$sql_m_va}
");
$row = $r->fetch_assoc();
$kpi_por_cliente['total_ventas']  = floatval($row['ventas']);
$kpi_por_cliente['num_clientes']  = intval($row['clientes']);

// Pagos aplicados a folios vigentes del sistema (no mezclar con pagos de otro sistema / sin folio)
$r = $conexion->query("
    SELECT COALESCE(SUM(p.monto), 0) AS cobrado
    FROM pagos_recibidos p
    INNER JOIN ventas v ON v.id = p.venta_id
    WHERE p.deleted_at IS NULL {$sql_m_va}
");
$kpi_por_cliente['total_cobrado'] = floatval($r->fetch_assoc()['cobrado']);

$rSin = $conexion->query("
    SELECT COALESCE(SUM(p.monto), 0) AS sin_folio
    FROM pagos_recibidos p
    LEFT JOIN ventas v ON v.id = p.venta_id
    WHERE p.deleted_at IS NULL {$sql_m_pa} AND (p.venta_id IS NULL OR p.venta_id = 0 OR v.id IS NULL)
");
$kpi_por_cliente['pagos_sin_folio'] = floatval($rSin->fetch_assoc()['sin_folio']);

// Saldo real folio por folio (idéntico al módulo de Ventas y Aging)
$rSal = $conexion->query("
    SELECT COALESCE(SUM(saldo_folio), 0) AS saldo_real FROM (
        SELECT GREATEST(0, v.precio_de_venta - COALESCE(SUM(p.monto), 0)) AS saldo_folio
        FROM ventas v
        LEFT JOIN pagos_recibidos p ON p.venta_id = v.id AND p.deleted_at IS NULL
        WHERE 1=1 {$sql_m_va}
        GROUP BY v.id, v.precio_de_venta
    ) t
");
$kpi_por_cliente['saldo'] = floatval($rSal->fetch_assoc()['saldo_real']);
$kpi_por_cliente['pct_cobrado'] = $kpi_por_cliente['total_ventas'] > 0
    ? round(($kpi_por_cliente['total_cobrado'] / $kpi_por_cliente['total_ventas']) * 100, 1)
    : 0;

// ─── Cartera Vencida (Aging por antigüedad de folio con saldo > 0) ───
$aging_cxc = [
    '0_15'  => ['folios' => 0, 'monto' => 0.0],
    '16_30' => ['folios' => 0, 'monto' => 0.0],
    'mas30' => ['folios' => 0, 'monto' => 0.0],
    'total' => 0.0,
];
$rAg = $conexion->query("
    SELECT
        v.id,
        DATEDIFF(CURDATE(), DATE(v.fecha_venta)) AS dias,
        (v.precio_de_venta - COALESCE(SUM(pr.monto), 0)) AS saldo_folio
    FROM ventas v
    LEFT JOIN pagos_recibidos pr ON pr.venta_id = v.id AND pr.deleted_at IS NULL
    WHERE 1=1 {$sql_m_va}
    GROUP BY v.id, v.precio_de_venta, v.fecha_venta
    HAVING saldo_folio > 0.01
");
if ($rAg) {
    while ($ra = $rAg->fetch_assoc()) {
        $dias = max(0, intval($ra['dias']));
        $s    = round(floatval($ra['saldo_folio']), 2);
        $aging_cxc['total'] += $s;
        if ($dias <= 15) {
            $aging_cxc['0_15']['folios']++;
            $aging_cxc['0_15']['monto'] += $s;
        } elseif ($dias <= 30) {
            $aging_cxc['16_30']['folios']++;
            $aging_cxc['16_30']['monto'] += $s;
        } else {
            $aging_cxc['mas30']['folios']++;
            $aging_cxc['mas30']['monto'] += $s;
        }
    }
}

// ─── Lista de clientes: ventas vs pagos en el período ───────
$clientes_cxc = [];
$stmt = $conexion->prepare("
    SELECT c.id, c.nombre_negocio, c.tipo_cliente,
        COALESCE(v_agg.num_ventas, 0) AS num_ventas,
        COALESCE(v_agg.total_ventas, 0) AS total_ventas,
        COALESCE(p_agg.num_pagos, 0) AS num_pagos,
        COALESCE(p_agg.total_pagos, 0) AS total_pagos,
        COALESCE(ps_agg.pagos_sin_folio, 0) AS pagos_sin_folio,
        COALESCE(s_agg.saldo_real, 0) AS saldo_real
    FROM clientes c
    LEFT JOIN (
        SELECT cliente_id, COUNT(*) AS num_ventas, COALESCE(SUM(precio_de_venta), 0) AS total_ventas
        FROM ventas
        GROUP BY cliente_id
    ) v_agg ON v_agg.cliente_id = c.id
    LEFT JOIN (
        SELECT v.cliente_id, COUNT(p.id) AS num_pagos, COALESCE(SUM(p.monto), 0) AS total_pagos
        FROM pagos_recibidos p
        INNER JOIN ventas v ON v.id = p.venta_id
        WHERE p.deleted_at IS NULL
        GROUP BY v.cliente_id
    ) p_agg ON p_agg.cliente_id = c.id
    LEFT JOIN (
        SELECT p.cliente_id, COALESCE(SUM(p.monto), 0) AS pagos_sin_folio
        FROM pagos_recibidos p
        LEFT JOIN ventas v ON v.id = p.venta_id
        WHERE p.deleted_at IS NULL AND (p.venta_id IS NULL OR p.venta_id = 0 OR v.id IS NULL)
        GROUP BY p.cliente_id
    ) ps_agg ON ps_agg.cliente_id = c.id
    LEFT JOIN (
        SELECT cliente_id, COALESCE(SUM(saldo_folio), 0) AS saldo_real
        FROM (
            SELECT v.cliente_id, GREATEST(0, v.precio_de_venta - COALESCE(SUM(p.monto), 0)) AS saldo_folio
            FROM ventas v
            LEFT JOIN pagos_recibidos p ON p.venta_id = v.id AND p.deleted_at IS NULL
            GROUP BY v.id, v.cliente_id, v.precio_de_venta
        ) sf
        GROUP BY cliente_id
    ) s_agg ON s_agg.cliente_id = c.id
    WHERE c.deleted_at IS NULL {$sql_m_c}
    ORDER BY total_ventas DESC, c.nombre_negocio ASC
");
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $ventas    = floatval($row['total_ventas']);
    $pagos     = floatval($row['total_pagos']);
    $sin_folio = floatval($row['pagos_sin_folio']);
    $saldo     = floatval($row['saldo_real']);
    if ($ventas <= 0 && $pagos <= 0 && $sin_folio <= 0) continue;
    $pct = $ventas > 0 ? round(($pagos / $ventas) * 100, 1) : 0;
    $clientes_cxc[] = [
        'id'              => intval($row['id']),
        'nombre'          => $row['nombre_negocio'],
        'tipo'            => $row['tipo_cliente'],
        'num_ventas'      => intval($row['num_ventas']),
        'total_ventas'    => $ventas,
        'num_pagos'       => intval($row['num_pagos']),
        'total_pagos'     => $pagos,
        'pagos_sin_folio' => $sin_folio,
        'saldo'           => $saldo,
        'pct_cobrado'     => $pct,
    ];
}
$stmt->close();

$grafico_cxc = json_encode([
    'labels' => array_map(function($c) { return $c['nombre']; }, array_slice($clientes_cxc, 0, 10)),
    'ventas' => array_map(function($c) { return $c['total_ventas']; }, array_slice($clientes_cxc, 0, 10)),
    'pagos'  => array_map(function($c) { return $c['total_pagos']; }, array_slice($clientes_cxc, 0, 10)),
], JSON_UNESCAPED_UNICODE);
// ─── Datos para gráficos (JSON) ─────────────────────────────
$grafico_ventas_dias = json_encode([
    'labels' => array_column($ventas_por_dia, 'label'),
    'montos' => array_column($ventas_por_dia, 'total'),
    'nums'   => array_column($ventas_por_dia, 'num'),
], JSON_UNESCAPED_UNICODE);

$grafico_top_productos = json_encode([
    'labels' => array_column($top_productos, 'nombre'),
    'piezas' => array_column($top_productos, 'piezas'),
], JSON_UNESCAPED_UNICODE);

$grafico_gasto_categorias = json_encode([
    'labels' => array_column($gasto_por_categoria, 'nombre'),
    'montos' => array_column($gasto_por_categoria, 'total'),
], JSON_UNESCAPED_UNICODE);

// ─── Sección activa (tabs) ──────────────────────────────────
$seccion = $_GET['seccion'] ?? 'resumen';
if (!in_array($seccion, ['resumen', 'ventas', 'pedidos', 'inventario', 'compras', 'produccion', 'ingresos', 'finanzas', 'por_cliente', 'gastos', 'armadores'], true)) $seccion = 'ventas';
// ─── KPIs de PRODUCCIÓN ─────────────────────────────────────
$kpi_produccion = ['piezas' => 0, 'tareas' => 0, 'armadores' => 0, 'promedio' => 0];

$stmt = $conexion->prepare("
    SELECT
        COUNT(*) AS tareas,
        COALESCE(SUM(cantidad), 0) AS piezas,
        COUNT(DISTINCT usuario_id) AS armadores
    FROM produccion_asignaciones
    WHERE estatus = 'Completado'
      AND deleted_at IS NULL
      AND producto_id NOT IN (274, 188)
      AND DATE(fecha_fin) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$kpi_produccion['tareas']    = intval($row['tareas']);
$kpi_produccion['piezas']    = intval($row['piezas']);
$kpi_produccion['armadores'] = intval($row['armadores']);
$kpi_produccion['promedio']  = $kpi_produccion['tareas'] > 0 ? round($kpi_produccion['piezas'] / $kpi_produccion['tareas']) : 0;

// ─── Top 25 productos más producidos ────────────────────────
$top_producidos = [];
$stmt = $conexion->prepare("
    SELECT
        p.id,
        p.nombre,
        p.img,
        COUNT(pa.id) AS tareas,
        COALESCE(SUM(pa.cantidad), 0) AS piezas
    FROM produccion_asignaciones pa
    INNER JOIN productos p ON p.id = pa.producto_id
    WHERE pa.estatus = 'Completado'
      AND pa.deleted_at IS NULL
      AND DATE(pa.fecha_fin) BETWEEN ? AND ?
      AND pa.producto_id NOT IN (274, 188)
    GROUP BY p.id, p.nombre, p.img
    ORDER BY piezas DESC, tareas DESC
    LIMIT 25
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $top_producidos[] = [
        'id'     => intval($row['id']),
        'nombre' => $row['nombre'],
        'img'    => $row['img'],
        'tareas' => intval($row['tareas']),
        'piezas' => intval($row['piezas']),
    ];
}
$stmt->close();
// ─── KPIs de INGRESOS ───────────────────────────────────────
$kpi_ingresos = ['total' => 0, 'num' => 0, 'ticket' => 0, 'clientes' => 0];

$stmt = $conexion->prepare("
    SELECT
        COUNT(*) AS num,
        COALESCE(SUM(monto), 0) AS total,
        COUNT(DISTINCT cliente_id) AS clientes
    FROM pagos_recibidos
    WHERE deleted_at IS NULL
      AND DATE(fecha_pago) BETWEEN ? AND ?
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$kpi_ingresos['num']      = intval($row['num']);
$kpi_ingresos['total']    = floatval($row['total']);
$kpi_ingresos['clientes'] = intval($row['clientes']);
$kpi_ingresos['ticket']   = $kpi_ingresos['num'] > 0 ? $kpi_ingresos['total'] / $kpi_ingresos['num'] : 0;

// ─── Top 10 clientes con más pagos ──────────────────────────
$top_clientes_ingresos = [];
$stmt = $conexion->prepare("
    SELECT
        c.id,
        c.nombre_negocio AS nombre,
        COUNT(p.id) AS pagos,
        COALESCE(SUM(p.monto), 0) AS total
    FROM pagos_recibidos p
    INNER JOIN clientes c ON c.id = p.cliente_id
    WHERE p.deleted_at IS NULL
      AND DATE(p.fecha_pago) BETWEEN ? AND ?
    GROUP BY c.id, c.nombre_negocio
    ORDER BY total DESC
    LIMIT 10
");
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $top_clientes_ingresos[] = [
        'nombre' => $row['nombre'],
        'pagos'  => intval($row['pagos']),
        'total'  => floatval($row['total']),
    ];
}
$stmt->close();
?>

<!-- Header -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
    <div class="pb-no-print"><div>
        <h2 class="text-xl font-black text-slate-900 flex items-center gap-2">
            <i class="fa-solid fa-chart-line text-slate-500"></i>
            Reportes
        </h2>
        <p class="text-xs text-slate-500 mt-0.5">
            Período: <strong class="text-slate-700"><?= htmlspecialchars($rango_label_actual) ?></strong>
        </p>
    </div></div>
    <style>
@media print {
    @page { margin: 8mm; }
    header, aside, nav, form, #tabs-scroll, .pb-no-print, button, a[href*="exportar_"] { display: none !important; }
    body, main, .pb-print-area { width: 100% !important; max-width: 100% !important; margin: 0 !important; padding: 0 !important; background: #fff !important; }
    .pb-print-header { display: flex !important; align-items: center !important; justify-content: space-between !important; gap: 16px !important; width: 100% !important; margin-bottom: 12px !important; padding-bottom: 10px !important; border-bottom: 2px solid #6a0973 !important; }
    .grid { gap: 8px !important; margin-bottom: 10px !important; }
    .rounded-2xl { padding: 10px 12px !important; box-shadow: none !important; }
    .grid > .rounded-2xl { break-inside: avoid; page-break-inside: avoid; }
    table { width: 100% !important; border-collapse: collapse !important; }
    thead { display: table-header-group; }
    tr { break-inside: avoid; page-break-inside: avoid; }
    .shadow-sm, .shadow { box-shadow: none !important; }
}
</style>
<div class="pb-print-header hidden items-center justify-between gap-4 border-b-2 pb-3 mb-4" style="border-color:#6a0973;">
    <div class="flex items-center gap-3 min-w-0">
        <img src="../logo-pinatas-bolita-final.png" alt="Piñatas Bolita" style="height:44px; width:auto; object-fit:contain; flex-shrink:0;">
        <div class="min-w-0">
            <div class="text-lg font-black leading-tight" style="color:#6a0973;">Piñatas Bolita — Reporte Ejecutivo</div>
            <div class="text-xs text-slate-600 mt-0.5">Período: <strong><?= htmlspecialchars($rango_label_actual) ?></strong> (<?= htmlspecialchars($fecha_inicio) ?> al <?= htmlspecialchars($fecha_fin) ?>)</div>
        </div>
    </div>
    <div class="text-right text-[11px] leading-snug text-slate-600 shrink-0">
        <div>Impreso: <strong class="text-slate-800"><?= date('d/m/Y H:i') ?></strong></div>
        <div>Sección: <strong style="color:#d90d98;"><?= htmlspecialchars(strtoupper($seccion)) ?></strong></div>
        <div>Mercado: <strong class="text-slate-800"><?= $mercado === 'nacional' ? 'Solo Nacional' : ($mercado === 'exportacion' ? 'Solo Exportación' : 'Todos') ?></strong></div>
    </div>
</div>
<div class="pb-no-print flex items-center gap-2.5 shrink-0">
        <button type="button" onclick="window.print()"
                class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold text-white transition whitespace-nowrap shadow-sm"
                style="background-color:#6a0973;"
                onmouseover="this.style.backgroundColor='#520759'"
                onmouseout="this.style.backgroundColor='#6a0973'">
            <i class="fa-solid fa-print"></i>
            <span>Imprimir / PDF</span>
        </button>
        <a href="exportar_reporte_csv.php?seccion=<?= urlencode($seccion) ?>&desde=<?= urlencode($fecha_inicio) ?>&hasta=<?= urlencode($fecha_fin) ?>&mercado=<?= urlencode($mercado) ?>"
       class="shrink-0 inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-emerald-600 text-white hover:bg-emerald-700 transition shadow-sm whitespace-nowrap">
        <i class="fa-solid fa-file-csv"></i> Exportar CSV
    </a>
    </div>
</div>

<!-- Filtros de rango -->
<form method="GET" action="index.php" class="pb-no-print bg-white p-4 rounded-2xl shadow-sm border border-slate-200 mb-5">
    <input type="hidden" name="modulo" value="reportes">
    <input type="hidden" name="seccion" value="<?= htmlspecialchars($seccion) ?>">
    <input type="hidden" name="rango" id="filtro-rango" value="<?= htmlspecialchars($rango) ?>">
    <input type="hidden" name="mercado" id="filtro-mercado" value="<?= htmlspecialchars($mercado) ?>">

    <div class="flex flex-wrap items-center gap-2 mb-3">
        <?php
        $chips_rango = [
            ['hoy',    'Hoy',         'bg-emerald-600 text-white',  'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'],
            ['semana', 'Esta semana', 'bg-indigo-600 text-white',   'bg-indigo-50 text-indigo-700 hover:bg-indigo-100'],
            ['mes',    'Este mes',    'bg-pink-600 text-white',     'bg-pink-50 text-pink-700 hover:bg-pink-100'],
            ['año',    'Este año',    'bg-purple-600 text-white',   'bg-purple-50 text-purple-700 hover:bg-purple-100'],
            ['custom', 'Personalizado','bg-slate-800 text-white',   'bg-slate-100 text-slate-700 hover:bg-slate-200'],
        ];
        foreach ($chips_rango as $c):
            $val = $c[0]; $lbl = $c[1];
            $activo = ($rango === $val);
        ?>
            <button type="button"
                    onclick="document.getElementById('filtro-rango').value='<?= $val ?>'; this.form.submit();"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $activo ? $c[2] : $c[3] ?>">
                <?= $lbl ?>
            </button>
        <?php endforeach; ?>

        <span class="hidden sm:inline-block w-px h-5 bg-slate-200 mx-1"></span>

        <?php
        $chips_mercado = [
            ['todos',       'Todos',            'bg-slate-800 text-white',   'bg-slate-100 text-slate-600 hover:bg-slate-200'],
            ['nacional',    'Solo Nacional',    'text-white',                'bg-cyan-50 text-cyan-800 hover:bg-cyan-100'],
            ['exportacion', 'Solo Exportación', 'text-white',                'bg-fuchsia-50 text-fuchsia-800 hover:bg-fuchsia-100'],
        ];
        foreach ($chips_mercado as $cm):
            $mVal = $cm[0]; $mLbl = $cm[1];
            $mAct = ($mercado === $mVal);
            $mStyle = '';
            if ($mAct && $mVal === 'nacional')    $mStyle = 'style="background-color:#09cddb;"';
            if ($mAct && $mVal === 'exportacion') $mStyle = 'style="background-color:#6a0973;"';
        ?>
            <button type="button"
                    <?= $mStyle ?>
                    onclick="document.getElementById('filtro-mercado').value='<?= $mVal ?>'; this.form.submit();"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $mAct ? $cm[2] : $cm[3] ?>">
                <?= $mLbl ?>
            </button>
        <?php endforeach; ?>
    </div>

    <?php if ($rango === 'custom'): ?>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
            <div>
                <label class="block font-bold text-slate-600 mb-1">Desde</label>
                <input type="date" name="desde" value="<?= htmlspecialchars($fecha_inicio) ?>"
                       class="w-full border border-slate-200 rounded-lg px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Hasta</label>
                <input type="date" name="hasta" value="<?= htmlspecialchars($fecha_fin) ?>"
                       class="w-full border border-slate-200 rounded-lg px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
            </div>
            <div class="flex items-end">
                <button type="submit"
                        class="w-full px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-lg transition">
                    <i class="fa-solid fa-filter"></i> Aplicar rango
                </button>
            </div>
        </div>
    <?php endif; ?>
</form>

<!-- Tabs de sección y Exportar CSV -->
<div class="pb-no-print flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 mb-5">
    <div id="tabs-scroll" class="flex flex-wrap items-center gap-2 bg-white p-2 rounded-2xl shadow-sm border border-slate-200 flex-1 min-w-0">
        <?php $_act = ($seccion === 'resumen'); ?>
        <a data-activo="<?= $_act ? '1' : '0' ?>" href="index.php?modulo=reportes&seccion=resumen&rango=<?= urlencode($rango) ?><?= $mercado_qs ?><?= $rango === 'custom' ? '&desde=' . urlencode($fecha_inicio) . '&hasta=' . urlencode($fecha_fin) : '' ?>"
           class="px-3 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5 transition <?= $_act ? 'text-white' : 'text-slate-600 hover:bg-slate-100' ?> whitespace-nowrap"
           <?= $_act ? 'style="background-color:#d90d98;"' : '' ?>>
            <i class="fa-solid fa-gauge-high"></i> Resumen
        </a>
        <?php $_act = ($seccion === 'ventas'); ?>
        <a data-activo="<?= $_act ? '1' : '0' ?>" href="index.php?modulo=reportes&seccion=ventas&rango=<?= urlencode($rango) ?><?= $mercado_qs ?><?= $rango === 'custom' ? '&desde=' . urlencode($fecha_inicio) . '&hasta=' . urlencode($fecha_fin) : '' ?>"
           class="px-3 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap <?= $_act ? 'bg-pink-600 text-white' : 'text-slate-600 hover:bg-slate-100' ?>">
            <i class="fa-solid fa-cart-shopping mr-1"></i> Ventas
        </a>
        <?php $_act = ($seccion === 'pedidos'); ?>
        <a data-activo="<?= $_act ? '1' : '0' ?>" href="index.php?modulo=reportes&seccion=pedidos&rango=<?= urlencode($rango) ?><?= $mercado_qs ?><?= $rango === 'custom' ? '&desde=' . urlencode($fecha_inicio) . '&hasta=' . urlencode($fecha_fin) : '' ?>"
           class="px-3 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap <?= $_act ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100' ?>">
            <i class="fa-solid fa-clipboard-list mr-1"></i> Pedidos
        </a>
        <?php $_act = ($seccion === 'inventario'); ?>
        <a data-activo="<?= $_act ? '1' : '0' ?>" href="index.php?modulo=reportes&seccion=inventario&rango=<?= urlencode($rango) ?><?= $mercado_qs ?><?= $rango === 'custom' ? '&desde=' . urlencode($fecha_inicio) . '&hasta=' . urlencode($fecha_fin) : '' ?>"
           class="px-3 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap <?= $_act ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100' ?>">
            <i class="fa-solid fa-boxes-stacked mr-1"></i> Inventario
        </a>
        <?php $_act = ($seccion === 'compras'); ?>
        <a data-activo="<?= $_act ? '1' : '0' ?>" href="index.php?modulo=reportes&seccion=compras&rango=<?= urlencode($rango) ?><?= $mercado_qs ?><?= $rango === 'custom' ? '&desde=' . urlencode($fecha_inicio) . '&hasta=' . urlencode($fecha_fin) : '' ?>"
           class="px-3 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap <?= $_act ? 'bg-emerald-600 text-white' : 'text-slate-600 hover:bg-slate-100' ?>">
            <i class="fa-solid fa-money-bill-wave mr-1"></i> Compras
        </a>
        <?php $_act = ($seccion === 'produccion'); ?>
        <a data-activo="<?= $_act ? '1' : '0' ?>" href="index.php?modulo=reportes&seccion=produccion&rango=<?= urlencode($rango) ?><?= $mercado_qs ?><?= $rango === 'custom' ? '&desde=' . urlencode($fecha_inicio) . '&hasta=' . urlencode($fecha_fin) : '' ?>"
           class="px-3 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap <?= $_act ? 'bg-purple-600 text-white' : 'text-slate-600 hover:bg-slate-100' ?>">
            <i class="fa-solid fa-industry mr-1"></i> Producción
        </a>
        <?php $_act = ($seccion === 'ingresos'); ?>
        <a data-activo="<?= $_act ? '1' : '0' ?>" href="index.php?modulo=reportes&seccion=ingresos&rango=<?= urlencode($rango) ?><?= $mercado_qs ?><?= $rango === 'custom' ? '&desde=' . urlencode($fecha_inicio) . '&hasta=' . urlencode($fecha_fin) : '' ?>"
           class="px-3 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap <?= $_act ? 'bg-amber-600 text-white' : 'text-slate-600 hover:bg-slate-100' ?>">
            <i class="fa-solid fa-hand-holding-dollar mr-1"></i> Ingresos
        </a>
        <?php $_act = ($seccion === 'finanzas'); ?>
        <a data-activo="<?= $_act ? '1' : '0' ?>" href="index.php?modulo=reportes&seccion=finanzas&rango=<?= urlencode($rango) ?><?= $mercado_qs ?><?= $rango === 'custom' ? '&desde=' . urlencode($fecha_inicio) . '&hasta=' . urlencode($fecha_fin) : '' ?>"
           class="px-3 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap <?= $_act ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' ?>">
            <i class="fa-solid fa-scale-balanced mr-1"></i> Finanzas
        </a>
        <?php $_act = ($seccion === 'por_cliente'); ?>
        <a data-activo="<?= $_act ? '1' : '0' ?>" href="index.php?modulo=reportes&seccion=por_cliente&rango=<?= urlencode($rango) ?><?= $mercado_qs ?><?= $rango === 'custom' ? '&desde=' . urlencode($fecha_inicio) . '&hasta=' . urlencode($fecha_fin) : '' ?>"
           class="px-3 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap <?= $_act ? 'bg-slate-800 text-white' : 'text-slate-600 hover:bg-slate-100' ?>">
            <i class="fa-solid fa-users-between-lines mr-1"></i> Por Cliente
        </a>
        <?php $_act = ($seccion === 'gastos'); ?>
        <a data-activo="<?= $_act ? '1' : '0' ?>" href="index.php?modulo=reportes&seccion=gastos&rango=<?= urlencode($rango) ?><?= $mercado_qs ?><?= $rango === 'custom' ? '&desde=' . urlencode($fecha_inicio) . '&hasta=' . urlencode($fecha_fin) : '' ?>"
           class="px-3 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap <?= $_act ? 'bg-rose-500 text-white' : 'text-slate-600 hover:bg-slate-100' ?>">
            <i class="fa-solid fa-money-bill-trend-up mr-1"></i> Gastos
        </a>
        <?php $_act = ($seccion === 'armadores'); ?>
        <a data-activo="<?= $_act ? '1' : '0' ?>" href="index.php?modulo=reportes&seccion=armadores&rango=<?= urlencode($rango) ?><?= $mercado_qs ?><?= $rango === 'custom' ? '&desde=' . urlencode($fecha_inicio) . '&hasta=' . urlencode($fecha_fin) : '' ?>"
           class="px-3 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap <?= $_act ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100' ?>">
            <i class="fa-solid fa-hammer mr-1"></i> Armadores
        </a>
    </div>
</div>

<?php if ($seccion === 'resumen'): ?>
    <?php
        $v_tot   = floatval($kpi_ventas['total'] ?? 0);
        $v_pzs   = intval($kpi_ventas['piezas'] ?? 0);
        $v_num   = intval($kpi_ventas['num'] ?? 0);
        $p_pzs   = intval($kpi_produccion['piezas'] ?? 0);
        $p_tar   = intval($kpi_produccion['tareas'] ?? 0);

        $g_nom   = round(floatval($kpi_gastos['nomina']['total'] ?? 0));
        $g_ag    = $incluir_aguinaldos ? round(floatval($kpi_gastos['aguinaldo']['total'] ?? 0)) : 0;
        $g_com   = round(floatval($kpi_gastos['compras']['total'] ?? 0));
        $g_op    = round(floatval($kpi_gastos['operativos']['total'] ?? 0));
        $g_tot   = round(floatval($kpi_gastos['total'] ?? 0));

        $utilidad_neta = $v_tot - $g_tot;
        $margen_neto   = $v_tot > 0 ? round(($utilidad_neta / $v_tot) * 100, 1) : 0;

        // Costo unitario real por piñata (Nómina ordinaria + Compras de insumos / Piezas producidas)
        $costo_prod_directo = $g_nom + $g_com;
        $costo_unitario     = $p_pzs > 0 ? ($costo_prod_directo / $p_pzs) : 0;
        $precio_prom_pz     = $v_pzs > 0 ? ($v_tot / $v_pzs) : 0;
        $margen_unit_pesos  = $precio_prom_pz - $costo_unitario;
        $margen_unit_pct    = $precio_prom_pz > 0 ? round(($margen_unit_pesos / $precio_prom_pz) * 100, 1) : 0;

        // Punto de equilibrio (piezas necesarias para cubrir gastos totales al precio promedio)
        $pzs_equilibrio = $precio_prom_pz > 0 ? (int)ceil($g_tot / $precio_prom_pz) : 0;
        $avance_eq_pct  = $pzs_equilibrio > 0 ? min(100, round(($v_pzs / $pzs_equilibrio) * 100, 1)) : 0;
    ?>

    <!-- 6 KPIs Directivos -->
    <div class="grid grid-cols-2 lg:grid-cols-3 gap-4 mb-5">
        <div class="bg-white p-5 rounded-2xl border border-slate-200">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Ventas del período</span>
                <i class="fa-solid fa-bag-shopping text-xs" style="color:#d90d98;"></i>
            </div>
            <div class="text-2xl font-black tabular-nums" style="color:#d90d98;">$<?= formatoMoneda($v_tot) ?></div>
            <div class="text-[11px] text-slate-500 mt-1"><?= number_format($v_num) ?> ventas · <?= number_format($v_pzs) ?> piñatas</div>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Gastos totales</span>
                <i class="fa-solid fa-money-bill-trend-up text-xs" style="color:#6a0973;"></i>
            </div>
            <div class="text-2xl font-black text-slate-900 tabular-nums">$<?= formatoMoneda($g_tot) ?></div>
            <div class="text-[11px] text-slate-500 mt-1 flex items-center justify-between">
                <span><?= $incluir_aguinaldos ? 'Incluye aguinaldos' : 'Sin aguinaldos' ?></span>
                <?= renderDeltaBadge($g_tot, $kpi_gastos_prev['total'] ?? 0, true, $prev_label ?? '') ?>
            </div>
        </div>

        <div class="bg-white p-5 rounded-2xl border-2 <?= $utilidad_neta >= 0 ? 'border-slate-900' : 'border-rose-500' ?>">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Utilidad operativa</span>
                <span class="text-[10px] font-black px-2 py-0.5 rounded bg-slate-100 text-slate-700 tabular-nums">Margen <?= $margen_neto ?>%</span>
            </div>
            <div class="text-2xl font-black tabular-nums" style="color:<?= $utilidad_neta >= 0 ? '#0891b2' : '#d90d98' ?>;"><?= formatoMonedaConSigno($utilidad_neta) ?></div>
            <div class="text-[11px] text-slate-500 mt-1">Ventas menos gastos totales</div>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Costo unitario real</span>
                <i class="fa-solid fa-calculator text-xs" style="color:#6a0973;"></i>
            </div>
            <div class="text-2xl font-black tabular-nums" style="color:#6a0973;">$<?= formatoMoneda($costo_unitario) ?> <span class="text-xs font-bold text-slate-400">/ pz</span></div>
            <div class="text-[11px] text-slate-500 mt-1">Precio prom: <strong>$<?= formatoMoneda($precio_prom_pz) ?></strong> · Margen: <strong style="color:#0891b2;"><?= $margen_unit_pct ?>%</strong></div>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Producción terminada</span>
                <i class="fa-solid fa-industry text-xs" style="color:#0891b2;"></i>
            </div>
            <div class="text-2xl font-black tabular-nums" style="color:#0891b2;"><?= number_format($p_pzs) ?> <span class="text-xs font-bold text-slate-400">piezas</span></div>
            <div class="text-[11px] text-slate-500 mt-1"><?= number_format($p_tar) ?> tareas · <?= intval($kpi_produccion['armadores'] ?? 0) ?> armadores</div>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Cartera por cobrar</span>
                <i class="fa-solid fa-clock-rotate-left text-xs" style="color:#c7990f;"></i>
            </div>
            <div class="text-2xl font-black text-slate-900 tabular-nums">$<?= formatoMoneda($aging_cxc['total'] ?? 0) ?></div>
            <div class="text-[11px] mt-1">Crítico (+30d): <strong style="color:#d90d98;">$<?= formatoMoneda($aging_cxc['mas30']['monto'] ?? 0) ?></strong> (<?= intval($aging_cxc['mas30']['folios'] ?? 0) ?> folios)</div>
        </div>
    </div>

    <!-- P&L Simplificado + Punto de Equilibrio -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-5">
        <div class="lg:col-span-2 bg-white p-5 rounded-2xl border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-3">Estado de resultados simplificado (P&amp;L)</h3>
            <table class="w-full text-xs">
                <tbody class="divide-y divide-slate-100">
                    <tr>
                        <td class="py-2.5 font-bold text-slate-800">(+) Ingresos por ventas del período</td>
                        <td class="py-2.5 text-right font-black tabular-nums" style="color:#0891b2;">$<?= formatoMoneda($v_tot) ?></td>
                    </tr>
                    <tr>
                        <td class="py-2.5 text-slate-600">(-) Compras de insumos de producción</td>
                        <td class="py-2.5 text-right font-bold text-slate-700 tabular-nums">-$<?= formatoMoneda($g_com) ?></td>
                    </tr>
                    <tr>
                        <td class="py-2.5 text-slate-600">(-) Nómina ordinaria</td>
                        <td class="py-2.5 text-right font-bold text-slate-700 tabular-nums">-$<?= formatoMoneda($g_nom) ?></td>
                    </tr>
                    <?php if ($g_ag > 0): ?>
                    <tr>
                        <td class="py-2.5 text-slate-600">(-) Aguinaldos</td>
                        <td class="py-2.5 text-right font-bold tabular-nums" style="color:#c7990f;">-$<?= formatoMoneda($g_ag) ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr>
                        <td class="py-2.5 text-slate-600">(-) Gastos operativos</td>
                        <td class="py-2.5 text-right font-bold text-slate-700 tabular-nums">-$<?= formatoMoneda($g_op) ?></td>
                    </tr>
                    <tr class="bg-slate-50">
                        <td class="py-3 px-2 font-black text-slate-900">(=) Resultado neto del período</td>
                        <td class="py-3 px-2 text-right text-sm font-black tabular-nums" style="color:<?= $utilidad_neta >= 0 ? '#0891b2' : '#d90d98' ?>;"><?= formatoMonedaConSigno($utilidad_neta) ?></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="bg-white p-5 rounded-2xl border border-slate-200 flex flex-col justify-between">
            <div>
                <h3 class="font-black text-base mb-2" style="color:#d90d98;">Punto de equilibrio</h3>
                <p class="text-[13px] text-slate-600 mb-4 leading-snug">Piñatas necesarias al precio promedio actual (<strong class="text-slate-900">$<?= formatoMoneda($precio_prom_pz) ?></strong>) para cubrir los gastos totales del período.</p>
                <div class="flex items-baseline justify-between mb-2">
                    <span class="text-3xl font-black tabular-nums" style="color:#d90d98;"><?= number_format($v_pzs) ?></span>
                    <span class="text-[13px] font-bold text-slate-600 tabular-nums">Meta: <?= number_format($pzs_equilibrio) ?> pz</span>
                </div>
                <div class="w-full h-3.5 bg-slate-100 rounded-full overflow-hidden">
                    <div class="h-full rounded-full" style="width:<?= $avance_eq_pct ?>%; background-color:#d90d98;"></div>
                </div>
                <div class="text-xs font-extrabold mt-2.5" style="color:#d90d98;">
                    <?= $avance_eq_pct >= 100 ? 'Punto de equilibrio superado (' . number_format($v_pzs - $pzs_equilibrio) . ' pz arriba)' : 'Avance del ' . $avance_eq_pct . '% (faltan ' . number_format(max(0, $pzs_equilibrio - $v_pzs)) . ' pz)' ?>
                </div>
            </div>
            <div class="mt-4 pt-3 border-t border-slate-100 text-[11px] text-slate-500">
                Costo directo: Nómina ordinaria + Compras / Piezas producidas.
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($seccion === 'pedidos') { include __DIR__ . '/reportes_pedidos.php'; } ?>

<?php if ($seccion === 'ventas'): ?>

    <!-- KPIs Ventas -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Total vendido</span>
                <i class="fa-solid fa-dollar-sign text-emerald-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-emerald-600 num">$<?= formatoMoneda($kpi_ventas['total']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider"># Ventas</span>
                <i class="fa-solid fa-receipt text-pink-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi_ventas['num']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Piezas vendidas</span>
                <i class="fa-solid fa-box text-indigo-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-indigo-600 num"><?= number_format($kpi_ventas['piezas']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Ticket promedio</span>
                <i class="fa-solid fa-chart-line text-amber-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-amber-600 num">$<?= formatoMoneda($kpi_ventas['ticket']) ?></div>
        </div>
    </div>

    <!-- Gráfico: Ventas por día -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-black text-slate-900 text-sm">📈 Ventas por día</h3>
            <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider"><?= htmlspecialchars($rango_label_actual) ?></span>
        </div>
        <div style="height: 320px; position: relative;">
            <canvas id="grafico-ventas-dias"></canvas>
        </div>
    </div>

    <!-- Gráfico: Top productos -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">🏆 Top 25 productos más vendidos</h3>
            <div style="height: 700px; position: relative;">
                <canvas id="grafico-top-productos"></canvas>
            </div>
        </div>

        <!-- Top clientes (tabla) -->
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">👑 Top 10 clientes</h3>
            <?php if (empty($top_clientes)): ?>
                <div class="text-center text-slate-400 py-12">
                    <i class="fa-solid fa-users text-3xl mb-2 block"></i>
                    <p class="text-xs">Sin ventas en este período</p>
                </div>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($top_clientes as $i => $c): ?>
                        <div class="flex items-center gap-3">
                            <span class="w-6 h-6 rounded-full <?= $i === 0 ? 'bg-amber-100 text-amber-700' : ($i === 1 ? 'bg-slate-200 text-slate-600' : ($i === 2 ? 'bg-orange-100 text-orange-700' : 'bg-slate-50 text-slate-400')) ?> text-[10px] font-black flex items-center justify-center shrink-0">
                                <?= $i + 1 ?>
                            </span>
                            <div class="flex-1 min-w-0">
                                <div class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($c['nombre']) ?></div>
                                <div class="text-[10px] text-slate-400"><?= $c['ventas'] ?> venta<?= $c['ventas'] === 1 ? '' : 's' ?></div>
                            </div>
                            <div class="text-xs font-extrabold text-emerald-600 num">$<?= formatoMoneda($c['total']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php endif; ?>

<?php if ($seccion === 'inventario'): ?>

    <!-- KPIs Inventario -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Productos totales</span>
                <i class="fa-solid fa-boxes-stacked text-pink-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi_inv['total']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Sin stock</span>
                <i class="fa-solid fa-circle-xmark text-red-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-red-600 num"><?= number_format($kpi_inv['sin_stock']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Stock crítico</span>
                <i class="fa-solid fa-triangle-exclamation text-amber-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-amber-600 num"><?= number_format($kpi_inv['critico']) ?></div>
            <div class="text-[10px] text-slate-400 mt-1">1 a 5 piezas</div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Valor inventario</span>
                <i class="fa-solid fa-dollar-sign text-emerald-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-emerald-600 num">$<?= formatoMoneda($kpi_inv['valor']) ?></div>
        </div>
    </div>

    <!-- Top productos con más stock -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
        <h3 class="font-black text-slate-900 text-sm mb-4">📦 Top 25 productos con más stock</h3>
        <?php if (empty($top_stock)): ?>
            <div class="text-center text-slate-400 py-12">
                <i class="fa-solid fa-box text-3xl mb-2 block"></i>
                <p class="text-xs">Sin productos registrados</p>
            </div>
        <?php else: ?>
            <div style="height: 700px; position: relative;">
                <canvas id="grafico-top-stock"></canvas>
            </div>
        <?php endif; ?>
    </div>

<?php endif; ?>

<?php if ($seccion === 'compras'): ?>

    <!-- KPIs Compras -->
    <div class="grid grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Total comprado</span>
                <i class="fa-solid fa-money-bill-wave text-emerald-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-emerald-600 num">$<?= formatoMoneda($kpi_compras['total']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider"># Compras</span>
                <i class="fa-solid fa-receipt text-indigo-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-indigo-600 num"><?= number_format($kpi_compras['num']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Ticket promedio</span>
                <i class="fa-solid fa-chart-line text-pink-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-pink-600 num">$<?= formatoMoneda($kpi_compras['ticket']) ?></div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
        <!-- Gráfico: Gasto por categoría -->
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">📊 Gasto por categoría de material</h3>
            <?php if (empty($gasto_por_categoria)): ?>
                <div class="text-center text-slate-400 py-12">
                    <i class="fa-solid fa-chart-pie text-3xl mb-2 block"></i>
                    <p class="text-xs">Sin compras en este período</p>
                </div>
            <?php else: ?>
                <div style="height: 350px; position: relative;">
                    <canvas id="grafico-gasto-categorias"></canvas>
                </div>
            <?php endif; ?>
        </div>

        <!-- Top proveedores -->
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">🚚 Top 10 proveedores</h3>
            <?php if (empty($top_proveedores)): ?>
                <div class="text-center text-slate-400 py-12">
                    <i class="fa-solid fa-truck text-3xl mb-2 block"></i>
                    <p class="text-xs">Sin compras en este período</p>
                </div>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($top_proveedores as $i => $p): ?>
                        <div class="flex items-center gap-3">
                            <span class="w-6 h-6 rounded-full bg-slate-100 text-slate-500 text-[10px] font-black flex items-center justify-center shrink-0">
                                <?= $i + 1 ?>
                            </span>
                            <div class="flex-1 min-w-0">
                                <div class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($p['nombre']) ?></div>
                                <div class="text-[10px] text-slate-400"><?= $p['compras'] ?> compra<?= $p['compras'] === 1 ? '' : 's' ?></div>
                            </div>
                            <div class="text-xs font-extrabold text-emerald-600 num">$<?= formatoMoneda($p['total']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php endif; ?>


<?php if ($seccion === 'produccion'): ?>

    <!-- KPIs de Producción -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Piezas producidas</span>
                <i class="fa-solid fa-industry text-purple-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-purple-600 num"><?= number_format($kpi_produccion['piezas']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Tareas completadas</span>
                <i class="fa-solid fa-circle-check text-emerald-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-emerald-600 num"><?= number_format($kpi_produccion['tareas']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Armadores activos</span>
                <i class="fa-solid fa-users text-indigo-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-indigo-600 num"><?= number_format($kpi_produccion['armadores']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Promedio por tarea</span>
                <i class="fa-solid fa-chart-simple text-amber-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-amber-600 num"><?= number_format($kpi_produccion['promedio']) ?></div>
        </div>
    </div>

    <!-- Top 25 productos más producidos -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
        <h3 class="font-black text-slate-900 text-sm mb-4">🏭 Top 25 productos más producidos</h3>
        <?php if (empty($top_producidos)): ?>
            <div class="text-center text-slate-400 py-12">
                <i class="fa-solid fa-industry text-3xl mb-2 block"></i>
                <p class="text-xs">Sin producción completada en este período</p>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b border-slate-200">
                        <tr>
                            <th class="text-left py-2 px-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider w-12">#</th>
                            <th class="text-left py-2 px-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Producto</th>
                            <th class="text-right py-2 px-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Piezas</th>
                            <th class="text-right py-2 px-3 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Tareas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($top_producidos as $i => $p): ?>
                            <tr class="hover:bg-slate-50 transition">
                                <td class="py-2 px-3">
                                    <span class="w-6 h-6 rounded-full <?= $i === 0 ? 'bg-amber-100 text-amber-700' : ($i === 1 ? 'bg-slate-200 text-slate-600' : ($i === 2 ? 'bg-orange-100 text-orange-700' : 'bg-slate-50 text-slate-400')) ?> text-[10px] font-black inline-flex items-center justify-center">
                                        <?= $i + 1 ?>
                                    </span>
                                </td>
                                <td class="py-2 px-3 text-xs font-bold text-slate-800"><?= htmlspecialchars($p['nombre']) ?></td>
                                <td class="py-2 px-3 text-right text-xs font-black text-purple-600 num"><?= number_format($p['piezas']) ?></td>
                                <td class="py-2 px-3 text-right text-xs text-slate-500 num"><?= number_format($p['tareas']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php endif; ?>

<?php if ($seccion === 'ingresos'): ?>

    <!-- KPIs de Ingresos -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Total recibido</span>
                <i class="fa-solid fa-hand-holding-dollar text-amber-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-amber-600 num">$<?= formatoMoneda($kpi_ingresos['total']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Pagos recibidos</span>
                <i class="fa-solid fa-receipt text-emerald-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-emerald-600 num"><?= number_format($kpi_ingresos['num']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Ticket promedio</span>
                <i class="fa-solid fa-chart-line text-indigo-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-indigo-600 num">$<?= formatoMoneda($kpi_ingresos['ticket']) ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Clientes</span>
                <i class="fa-solid fa-users text-pink-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-pink-600 num"><?= number_format($kpi_ingresos['clientes']) ?></div>
        </div>
    </div>

    <!-- Top 10 clientes que más pagaron -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
        <h3 class="font-black text-slate-900 text-sm mb-4">👑 Top 10 clientes (por monto pagado)</h3>
        <?php if (empty($top_clientes_ingresos)): ?>
            <div class="text-center text-slate-400 py-12">
                <i class="fa-solid fa-users text-3xl mb-2 block"></i>
                <p class="text-xs">Sin pagos en este período</p>
            </div>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach ($top_clientes_ingresos as $i => $c): ?>
                    <div class="flex items-center gap-3">
                        <span class="w-6 h-6 rounded-full <?= $i === 0 ? 'bg-amber-100 text-amber-700' : ($i === 1 ? 'bg-slate-200 text-slate-600' : ($i === 2 ? 'bg-orange-100 text-orange-700' : 'bg-slate-50 text-slate-400')) ?> text-[10px] font-black flex items-center justify-center shrink-0">
                            <?= $i + 1 ?>
                        </span>
                        <div class="flex-1 min-w-0">
                            <div class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($c['nombre']) ?></div>
                            <div class="text-[10px] text-slate-400"><?= $c['pagos'] ?> pago<?= $c['pagos'] === 1 ? '' : 's' ?></div>
                        </div>
                        <div class="text-sm font-black text-amber-600 num shrink-0">$<?= formatoMoneda($c['total']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

<?php endif; ?>
<?php if ($seccion === 'finanzas'): ?>
    <!-- ═══════════════════════════════════════════════════════════
         PACK FULL FINANZAS
         ═══════════════════════════════════════════════════════════ -->

    <!-- KPIs Finanzas con comparativa -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Ingresos</span>
                <i class="fa-solid fa-arrow-trend-up text-emerald-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-emerald-600 num">$<?= formatoMoneda($fin_ingresos['total']) ?></div>
            <div class="flex items-center justify-between text-[10px] mt-1">
                <span class="text-slate-400"><?= number_format($fin_ingresos['num']) ?> pago<?= $fin_ingresos['num'] === 1 ? '' : 's' ?></span>
                <?php if ($prev_ingresos > 0): ?>
                    <span class="font-bold <?= $delta_ingresos >= 0 ? 'text-emerald-600' : 'text-rose-600' ?>">
                        <i class="fa-solid fa-arrow-<?= $delta_ingresos >= 0 ? 'up' : 'down' ?>"></i>
                        <?= number_format(abs($delta_ingresos), 1) ?>%
                    </span>
                <?php endif; ?>
            </div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Gastos totales</span>
                <i class="fa-solid fa-arrow-trend-down text-rose-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-rose-600 num">$<?= formatoMoneda($fin_total_gastos) ?></div>
            <div class="flex items-center justify-between text-[10px] mt-1">
                <span class="text-slate-400"><?= number_format($fin_mat_prod['num'] + $fin_gastos_op['num'] + $fin_salarios['num']) ?> movimientos</span>
                <?php if ($prev_total_gastos > 0): ?>
                    <span class="font-bold <?= $delta_gastos <= 0 ? 'text-emerald-600' : 'text-rose-600' ?>">
                        <i class="fa-solid fa-arrow-<?= $delta_gastos >= 0 ? 'up' : 'down' ?>"></i>
                        <?= number_format(abs($delta_gastos), 1) ?>%
                    </span>
                <?php endif; ?>
            </div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Balance</span>
                <i class="fa-solid fa-scale-balanced <?= $fin_balance >= 0 ? 'text-emerald-500' : 'text-rose-500' ?>"></i>
            </div>
            <div class="text-xl md:text-2xl font-black <?= $fin_balance >= 0 ? 'text-emerald-600' : 'text-rose-600' ?> num"><?= formatoMonedaConSigno($fin_balance) ?></div>
            <div class="flex items-center justify-between text-[10px] mt-1">
                <span class="text-slate-400">vs periodo anterior</span>
                <?php if ($prev_balance != 0): ?>
                    <span class="font-bold <?= $delta_balance >= 0 ? 'text-emerald-600' : 'text-rose-600' ?>">
                        <i class="fa-solid fa-arrow-<?= $delta_balance >= 0 ? 'up' : 'down' ?>"></i>
                        <?= number_format(abs($delta_balance), 1) ?>%
                    </span>
                <?php endif; ?>
            </div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Margen</span>
                <i class="fa-solid fa-percent text-indigo-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black <?= $fin_margen >= 0 ? 'text-emerald-600' : 'text-rose-600' ?> num"><?= number_format($fin_margen, 1) ?>%</div>
            <div class="flex items-center justify-between text-[10px] mt-1">
                <span class="text-slate-400">periodo anterior: <?= number_format($prev_margen, 1) ?>%</span>
                <?php if ($prev_ingresos > 0): ?>
                    <span class="font-bold <?= $delta_margen >= 0 ? 'text-emerald-600' : 'text-rose-600' ?>">
                        <?= ($delta_margen >= 0 ? '+' : '') . number_format($delta_margen, 1) ?>pp
                    </span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- KPIs secundarios: balance anual + promedios diarios -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="bg-slate-900 p-5 rounded-2xl shadow-sm text-white">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-300 uppercase tracking-wider">Balance acumulado <?= $anio_ref ?></span>
                <i class="fa-solid fa-calendar text-slate-300"></i>
            </div>
            <div class="text-xl md:text-2xl font-black num text-white" style="color:#fff !important"><?= formatoMonedaConSigno($balance_anual) ?></div>
            <div class="text-[10px] text-slate-400 mt-1"><?= ['01'=>'Ene','02'=>'Feb','03'=>'Mar','04'=>'Abr','05'=>'May','06'=>'Jun','07'=>'Jul','08'=>'Ago','09'=>'Sep','10'=>'Oct','11'=>'Nov','12'=>'Dic'][substr($anio_ini,5,2)] ?? 'Ene' ?> — <?= ['01'=>'Ene','02'=>'Feb','03'=>'Mar','04'=>'Abr','05'=>'May','06'=>'Jun','07'=>'Jul','08'=>'Ago','09'=>'Sep','10'=>'Oct','11'=>'Nov','12'=>'Dic'][date('m', strtotime($fecha_fin))] ?? 'Dic' ?></div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Ingreso / día</span>
                <i class="fa-solid fa-coins text-emerald-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-emerald-600 num">$<?= formatoMoneda($prom_ingreso_dia) ?></div>
            <div class="text-[10px] text-slate-400 mt-1">Promedio en <?= number_format($dias_transcurridos) ?> días</div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Gasto / día</span>
                <i class="fa-solid fa-fire text-rose-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-rose-600 num">$<?= formatoMoneda($prom_gasto_dia) ?></div>
            <div class="text-[10px] text-slate-400 mt-1">Promedio en <?= number_format($dias_transcurridos) ?> días</div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Balance / día</span>
                <i class="fa-solid fa-balance-scale <?= $prom_balance_dia >= 0 ? 'text-emerald-500' : 'text-rose-500' ?>"></i>
            </div>
            <div class="text-xl md:text-2xl font-black <?= $prom_balance_dia >= 0 ? 'text-emerald-600' : 'text-rose-600' ?> num">$<?= formatoMoneda($prom_balance_dia) ?></div>
            <div class="text-[10px] text-slate-400 mt-1">Promedio diario neto</div>
        </div>
    </div>

    <!-- Desglose + Gráfico diario -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">Desglose de gastos</h3>
            <div class="space-y-3">
                <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                    <span class="text-xs text-slate-600">Materiales de producción</span>
                    <span class="text-sm font-black text-slate-800 num">$<?= formatoMoneda($fin_mat_prod['total']) ?></span>
                </div>
                <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                    <span class="text-xs text-slate-600">Gastos operativos</span>
                    <span class="text-sm font-black text-slate-800 num">$<?= formatoMoneda($fin_gastos_op['total']) ?></span>
                </div>
                <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                    <span class="text-xs text-slate-600">Salarios pagados</span>
                    <span class="text-sm font-black text-slate-800 num">$<?= formatoMoneda($fin_salarios['total']) ?></span>
                </div>
                <div class="flex items-center justify-between pt-2">
                    <span class="text-xs font-bold text-rose-600 uppercase tracking-wider">Total gastos</span>
                    <span class="text-base font-black text-rose-600 num">$<?= formatoMoneda($fin_total_gastos) ?></span>
                </div>
            </div>
        </div>

        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">Ingresos vs Gastos por día</h3>
            <?php if (empty($fin_serie)): ?>
                <div class="text-center text-slate-400 py-12">
                    <i class="fa-solid fa-chart-column text-3xl mb-2 block"></i>
                    <p class="text-xs">Sin movimientos en este periodo</p>
                </div>
            <?php else: ?>
                <div style="height: 320px; position: relative;">
                    <canvas id="grafico-finanzas-serie"></canvas>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Tendencia 12 meses -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-black text-slate-900 text-sm">📈 Tendencia 12 meses</h3>
            <span class="text-[10px] text-slate-400">Ingresos vs Gastos por mes</span>
        </div>
        <div style="height: 320px; position: relative;">
            <canvas id="grafico-finanzas-tendencia"></canvas>
        </div>
    </div>

    <!-- Grid: Nómina detalle + Gastos por categoría -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">👥 Nómina por empleado</h3>
            <?php if (empty($nomina_detalle)): ?>
                <div class="text-center text-slate-400 py-8">
                    <i class="fa-solid fa-users text-2xl mb-2 block"></i>
                    <p class="text-xs">Sin pagos de nómina en este periodo</p>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="text-left text-[10px] text-slate-400 uppercase tracking-wider border-b border-slate-100">
                                <th class="py-2">Empleado</th>
                                <th class="py-2 text-center">Días</th>
                                <th class="py-2 text-right">Bruto</th>
                                <th class="py-2 text-right">Desc.</th>
                                <th class="py-2 text-right">Neto</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                        <?php foreach ($nomina_detalle as $e): ?>
                            <tr class="hover:bg-slate-50/70">
                                <td class="py-2 font-bold text-slate-800"><?= htmlspecialchars(trim($e['nombre'] . ' ' . $e['apellido_paterno'] . ' ' . $e['apellido_materno'])) ?></td>
                                <td class="py-2 text-center text-slate-500"><?= number_format($e['dias_total']) ?></td>
                                <td class="py-2 text-right text-slate-600 num">$<?= formatoMoneda($e['bruto']) ?></td>
                                <td class="py-2 text-right <?= floatval($e['descuentos']) > 0 ? 'text-rose-500' : 'text-slate-300' ?> num"><?= floatval($e['descuentos']) > 0 ? '-$' . formatoMoneda($e['descuentos']) : '—' ?></td>
                                <td class="py-2 text-right font-black text-slate-800 num">$<?= formatoMoneda($e['neto']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot class="border-t-2 border-slate-200">
                            <tr>
                                <td class="py-2 font-black text-slate-700" colspan="2">Total</td>
                                <td class="py-2 text-right font-black text-slate-700 num">$<?= formatoMoneda(array_sum(array_column($nomina_detalle, 'bruto'))) ?></td>
                                <td class="py-2 text-right font-black text-rose-500 num">-$<?= formatoMoneda(array_sum(array_column($nomina_detalle, 'descuentos'))) ?></td>
                                <td class="py-2 text-right font-black text-emerald-600 num">$<?= formatoMoneda(array_sum(array_column($nomina_detalle, 'neto'))) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">📊 Gastos operativos por categoría</h3>
            <?php if (empty($gastos_op_cat)): ?>
                <div class="text-center text-slate-400 py-8">
                    <i class="fa-solid fa-receipt text-2xl mb-2 block"></i>
                    <p class="text-xs">Sin gastos operativos en este periodo</p>
                </div>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($gastos_op_cat as $i => $cat):
                        $pct = $total_gastos_op_cat > 0 ? round(($cat['total'] / $total_gastos_op_cat) * 100, 1) : 0;
                    ?>
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($cat['nombre']) ?></span>
                                <div class="text-right">
                                    <span class="text-xs font-black text-slate-800 num">$<?= formatoMoneda($cat['total']) ?></span>
                                    <span class="text-[10px] text-slate-400 ml-1"><?= number_format($pct, 1) ?>%</span>
                                </div>
                            </div>
                            <div class="h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                <div class="h-full bg-gradient-to-r from-rose-400 to-rose-500" style="width: <?= $pct ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Grid: Top proveedores + Métodos de pago -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">🚚 Top proveedores de materiales</h3>
            <?php if (empty($top_proveedores_fin)): ?>
                <div class="text-center text-slate-400 py-8">
                    <i class="fa-solid fa-truck text-2xl mb-2 block"></i>
                    <p class="text-xs">Sin compras en este periodo</p>
                </div>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($top_proveedores_fin as $i => $p): ?>
                        <div class="flex items-center gap-3">
                            <span class="w-6 h-6 rounded-full <?= $i === 0 ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-500' ?> text-[10px] font-black flex items-center justify-center shrink-0"><?= $i + 1 ?></span>
                            <div class="flex-1 min-w-0">
                                <div class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($p['proveedor']) ?></div>
                                <div class="text-[10px] text-slate-400"><?= number_format($p['num']) ?> compra<?= $p['num'] === 1 ? '' : 's' ?></div>
                            </div>
                            <div class="text-sm font-black text-slate-700 num">$<?= formatoMoneda($p['total']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">💳 Métodos de pago (ingresos)</h3>
            <?php if (empty($metodos_pago)): ?>
                <div class="text-center text-slate-400 py-8">
                    <i class="fa-solid fa-credit-card text-2xl mb-2 block"></i>
                    <p class="text-xs">Sin pagos en este periodo</p>
                </div>
            <?php else: ?>
                <div class="space-y-3">
                    <?php
                    $metodos_label = ['efectivo' => ['Efectivo', 'fa-money-bill', 'text-emerald-500', 'from-emerald-400 to-emerald-500'],
                                      'transferencia' => ['Transferencia', 'fa-building-columns', 'text-indigo-500', 'from-indigo-400 to-indigo-500'],
                                      'cheque' => ['Cheque', 'fa-money-check', 'text-amber-500', 'from-amber-400 to-amber-500'],
                                      'tarjeta' => ['Tarjeta', 'fa-credit-card', 'text-purple-500', 'from-purple-400 to-purple-500'],
                                      'otro' => ['Otro', 'fa-circle-question', 'text-slate-500', 'from-slate-400 to-slate-500']];
                    foreach ($metodos_pago as $m):
                        $label = $metodos_label[$m['metodo_pago']] ?? [$m['metodo_pago'], 'fa-circle', 'text-slate-500', 'from-slate-400 to-slate-500'];
                        $pct = $fin_ingresos['total'] > 0 ? round(($m['total'] / $fin_ingresos['total']) * 100, 1) : 0;
                    ?>
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-xs font-bold text-slate-700">
                                    <i class="fa-solid <?= $label[1] ?> <?= $label[2] ?> mr-1"></i>
                                    <?= htmlspecialchars($label[0]) ?>
                                    <span class="text-[10px] text-slate-400 font-normal ml-1"><?= number_format($m['num']) ?> pago<?= $m['num'] === 1 ? '' : 's' ?></span>
                                </span>
                                <div class="text-right">
                                    <span class="text-xs font-black text-slate-800 num">$<?= formatoMoneda($m['total']) ?></span>
                                    <span class="text-[10px] text-slate-400 ml-1"><?= number_format($pct, 1) ?>%</span>
                                </div>
                            </div>
                            <div class="h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                <div class="h-full bg-gradient-to-r <?= $label[3] ?>" style="width: <?= $pct ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Grid: Top días + Peores días -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-emerald-100">
            <h3 class="font-black text-emerald-700 text-sm mb-4">🏆 Top 5 mejores días (balance)</h3>
            <?php if (empty($top_dias)): ?>
                <p class="text-xs text-slate-400 text-center py-4">Sin datos</p>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($top_dias as $i => $d): ?>
                        <div class="flex items-center justify-between text-xs">
                            <div class="flex items-center gap-2">
                                <span class="w-5 h-5 rounded-full bg-emerald-100 text-emerald-700 text-[10px] font-black flex items-center justify-center"><?= $i + 1 ?></span>
                                <span class="font-bold text-slate-700"><?= date('d/m', strtotime($d['dia'])) ?></span>
                                <span class="text-slate-400 text-[10px]">(<?= date('D', strtotime($d['dia'])) ?>)</span>
                            </div>
                            <div class="text-right">
                                <div class="font-black text-emerald-600 num">+$<?= formatoMoneda($d['balance']) ?></div>
                                <div class="text-[10px] text-slate-400">Ing $<?= formatoMoneda($d['ingresos']) ?> / Gas $<?= formatoMoneda($d['gastos']) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="bg-white p-5 rounded-2xl shadow-sm border border-rose-100">
            <h3 class="font-black text-rose-700 text-sm mb-4">⚠️ Top 5 peores días (balance)</h3>
            <?php if (empty($peores_dias)): ?>
                <p class="text-xs text-slate-400 text-center py-4">Sin datos</p>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($peores_dias as $i => $d): ?>
                        <div class="flex items-center justify-between text-xs">
                            <div class="flex items-center gap-2">
                                <span class="w-5 h-5 rounded-full bg-rose-100 text-rose-700 text-[10px] font-black flex items-center justify-center"><?= $i + 1 ?></span>
                                <span class="font-bold text-slate-700"><?= date('d/m', strtotime($d['dia'])) ?></span>
                                <span class="text-slate-400 text-[10px]">(<?= date('D', strtotime($d['dia'])) ?>)</span>
                            </div>
                            <div class="text-right">
                                <div class="font-black <?= $d['balance'] >= 0 ? 'text-emerald-600' : 'text-rose-600' ?> num"><?= $d['balance'] >= 0 ? '+' : '' ?>$<?= formatoMoneda($d['balance']) ?></div>
                                <div class="text-[10px] text-slate-400">Ing $<?= formatoMoneda($d['ingresos']) ?> / Gas $<?= formatoMoneda($d['gastos']) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Punto de equilibrio + Export -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-5">
        <div class="lg:col-span-2 bg-gradient-to-br from-indigo-50 to-white p-5 rounded-2xl shadow-sm border border-indigo-100">
            <div class="flex items-center gap-2 mb-3">
                <div class="w-8 h-8 rounded-full bg-indigo-100 text-indigo-600 flex items-center justify-center">
                    <i class="fa-solid fa-bullseye text-sm"></i>
                </div>
                <h3 class="font-black text-slate-900 text-sm">Punto de equilibrio</h3>
            </div>
            <div class="grid grid-cols-3 gap-4">
                <div>
                    <div class="text-[10px] text-slate-400 uppercase tracking-wider font-bold mb-1">Gastos fijos</div>
                    <div class="text-lg font-black text-rose-600 num">$<?= formatoMoneda($gastos_fijos) ?></div>
                </div>
                <div>
                    <div class="text-[10px] text-slate-400 uppercase tracking-wider font-bold mb-1">Ventas mínimas</div>
                    <div class="text-lg font-black text-indigo-600 num">$<?= formatoMoneda($punto_equilibrio) ?></div>
                </div>
                <div>
                    <div class="text-[10px] text-slate-400 uppercase tracking-wider font-bold mb-1">Sobrante</div>
                    <div class="text-lg font-black <?= $sobre_equilibrio >= 0 ? 'text-emerald-600' : 'text-rose-600' ?> num"><?= $sobre_equilibrio >= 0 ? '+' : '-' ?>$<?= formatoMoneda(abs($sobre_equilibrio)) ?></div>
                </div>
            </div>
            <p class="text-[10px] text-slate-400 mt-3 italic">* Estimado con base en gastos fijos (gastos op + salarios) y margen de contribución (ingresos - materiales) del periodo.</p>
        </div>

        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex flex-col justify-center">
            <h3 class="font-black text-slate-900 text-sm mb-3">📥 Exportar</h3>
            <a href="exportar_finanzas_csv.php?desde=<?= urlencode($fecha_inicio) ?>&hasta=<?= urlencode($fecha_fin) ?>"
               class="block text-center px-4 py-2.5 bg-emerald-50 hover:bg-emerald-500 text-emerald-700 hover:text-white font-bold text-xs rounded-xl transition mb-2">
                <i class="fa-solid fa-file-csv mr-1"></i> Descargar CSV
            </a>
            </div>
    </div>

<?php endif; ?>



<?php if ($seccion === 'armadores'): ?>


    <!-- ═══════════════════════════════════════════════════════════
         REPORTE ARMADORES
         ═══════════════════════════════════════════════════════════ -->

    <!-- KPIs Armadores -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Tareas completadas</span>
                <i class="fa-solid fa-circle-check text-emerald-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-emerald-600 num"><?= number_format($arm_kpis['completadas']) ?> / <?= number_format($arm_kpis['total_tareas']) ?></div>
            <div class="text-[10px] text-slate-400 mt-1"><?= number_format($arm_kpis['pendientes']) ?> pendientes</div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Piezas armadas</span>
                <i class="fa-solid fa-boxes-stacked text-indigo-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-indigo-600 num"><?= number_format($arm_kpis['total_piezas']) ?></div>
            <div class="text-[10px] text-slate-400 mt-1">En el periodo seleccionado</div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Días promedio / tarea</span>
                <i class="fa-solid fa-clock text-amber-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black text-amber-600 num"><?= number_format($arm_kpis['prom_dias'], 1) ?></div>
            <div class="text-[10px] text-slate-400 mt-1">Desde asignación hasta fin</div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">% Cumplimiento</span>
                <i class="fa-solid fa-bullseye text-pink-500"></i>
            </div>
            <div class="text-xl md:text-2xl font-black <?= $arm_kpis['pct_cumplimiento'] >= 90 ? 'text-emerald-600' : ($arm_kpis['pct_cumplimiento'] >= 70 ? 'text-amber-600' : 'text-rose-600') ?> num"><?= number_format($arm_kpis['pct_cumplimiento'], 1) ?>%</div>
            <div class="text-[10px] text-slate-400 mt-1">Completadas / Asignadas</div>
        </div>
    </div>

    <!-- Ranking por armador -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
        <h3 class="font-black text-slate-900 text-sm mb-4">🏆 Ranking por armador</h3>
        <?php if (empty($arm_ranking)): ?>
            <div class="text-center text-slate-400 py-8">
                <i class="fa-solid fa-users-slash text-2xl mb-2 block"></i>
                <p class="text-xs">Sin asignaciones en este periodo</p>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead>
                        <tr class="text-left text-[10px] text-slate-400 uppercase tracking-wider border-b border-slate-100">
                            <th class="py-2 w-8">#</th>
                            <th class="py-2">Armador</th>
                            <th class="py-2 text-center">Asign.</th>
                            <th class="py-2 text-center">Compl.</th>
                            <th class="py-2 text-center">                            <th class="py-2 text-right">Piezas</th>
                            <th class="py-2 text-center hidden md:table-cell">Días prom.</th>
                            <th class="py-2 w-40">Progreso</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                    <?php foreach ($arm_ranking as $i => $a): ?>
                        <tr class="hover:bg-slate-50/70">
                            <td class="py-3"><span class="w-6 h-6 rounded-full <?= $i === 0 ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-500' ?> text-[10px] font-black flex items-center justify-center"><?= $i + 1 ?></span></td>
                            <td class="py-3 font-bold text-slate-800"><?= htmlspecialchars($a['armador']) ?></td>
                            <td class="py-3 text-center text-slate-500 num"><?= intval($a['tareas']) ?></td>
                            <td class="py-3 text-center text-emerald-600 font-bold num"><?= intval($a['completadas']) ?></td>
                            <td class="py-3 text-center font-black <?= $a['pct'] >= 90 ? 'text-emerald-600' : ($a['pct'] >= 70 ? 'text-amber-600' : 'text-rose-600') ?> num"><?= number_format($a['pct'], 0) ?>%</td>
                            <td class="py-3 text-right font-black text-indigo-600 num"><?= number_format($a['piezas']) ?></td>
                            <td class="py-3 text-center text-slate-500 hidden md:table-cell num"><?= number_format($a['prom_dias'], 1) ?></td>
                            <td class="py-3">
                                <div class="h-2 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full rounded-full <?= $a['pct'] >= 90 ? 'bg-emerald-500' : ($a['pct'] >= 70 ? 'bg-amber-500' : 'bg-rose-500') ?>" style="width: <?= $a['pct'] ?>%"></div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Gráficos: tendencia + piezas por armador -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">📈 Tendencia — últimas 8 semanas</h3>
            <div style="height: 320px; position: relative;">
                <canvas id="grafico-arm-tendencia"></canvas>
            </div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">📊 Piezas por armador</h3>
            <div style="height: 320px; position: relative;">
                <canvas id="grafico-arm-piezas"></canvas>
            </div>
        </div>
    </div>

    <!-- Alertas -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-rose-100">
            <h3 class="font-black text-rose-700 text-sm mb-4">⚠️ Pendientes con más de 7 días</h3>
            <?php if (empty($arm_pendientes_viejas)): ?>
                <div class="text-center text-slate-400 py-6">
                    <i class="fa-solid fa-circle-check text-2xl text-emerald-400 mb-2 block"></i>
                    <p class="text-xs">Sin pendientes viejas. ¡Todo al día!</p>
                </div>
            <?php else: ?>
                <div class="space-y-2 max-h-80 overflow-y-auto">
                <?php foreach ($arm_pendientes_viejas as $p): ?>
                    <div class="flex items-center gap-3 text-xs border-b border-slate-50 pb-2">
                        <span class="w-10 h-10 rounded-full <?= intval($p['dias']) >= 30 ? 'bg-rose-100 text-rose-700' : (intval($p['dias']) >= 14 ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-600') ?> font-black flex items-center justify-center flex-col shrink-0">
                            <span class="text-sm leading-none"><?= intval($p['dias']) ?></span>
                            <span class="text-[8px] leading-none mt-0.5">días</span>
                        </span>
                        <div class="flex-1 min-w-0">
                            <div class="font-bold text-slate-800 truncate"><?= htmlspecialchars($p['producto']) ?></div>
                            <div class="text-[10px] text-slate-400"><?= htmlspecialchars($p['armador']) ?> · <?= intval($p['cantidad']) ?> pz · <?= htmlspecialchars($p['prioridad']) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-700 text-sm mb-4">💤 Armadores sin actividad en el periodo</h3>
            <?php if (empty($arm_inactivos)): ?>
                <div class="text-center text-slate-400 py-6">
                    <i class="fa-solid fa-fire text-2xl text-emerald-400 mb-2 block"></i>
                    <p class="text-xs">Todos los armadores activos tuvieron trabajo</p>
                </div>
            <?php else: ?>
                <div class="space-y-2">
                <?php foreach ($arm_inactivos as $u): ?>
                    <div class="flex items-center gap-2 text-xs">
                        <i class="fa-solid fa-user-slash text-slate-400"></i>
                        <span class="font-bold text-slate-700"><?= htmlspecialchars($u['nombre']) ?></span>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>


<?php endif; ?>
<?php if ($seccion === 'por_cliente'): ?>

    <!-- KPIs Por Cliente -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Ventas históricas</span>
                <i class="fa-solid fa-cart-shopping text-pink-500"></i>
            </div>
            <div class="text-2xl font-black text-pink-600 num">$<?= formatoMoneda($kpi_por_cliente['total_ventas']) ?></div>
            <div class="text-[10px] text-slate-400 mt-1"><?= number_format($kpi_por_cliente['num_clientes']) ?> cliente<?= $kpi_por_cliente['num_clientes'] === 1 ? '' : 's' ?> con actividad</div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Cobrado</span>
                <i class="fa-solid fa-hand-holding-dollar text-emerald-500"></i>
            </div>
            <div class="text-2xl font-black text-emerald-600 num">$<?= formatoMoneda($kpi_por_cliente['total_cobrado']) ?></div>
            <div class="text-[10px] text-slate-400 mt-1">Pagos recibidos (sin migracion)</div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Saldo pendiente</span>
                <i class="fa-solid fa-scale-unbalanced <?= $kpi_por_cliente['saldo'] > 0 ? 'text-rose-500' : 'text-slate-400' ?>"></i>
            </div>
            <div class="text-2xl font-black <?= $kpi_por_cliente['saldo'] > 0 ? 'text-rose-600' : 'text-slate-600' ?> num">$<?= formatoMoneda($kpi_por_cliente['saldo']) ?></div>
            <div class="text-[10px] text-slate-400 mt-1">Ventas - Cobrado</div>
        </div>
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">% Cobrado</span>
                <i class="fa-solid fa-percent text-indigo-500"></i>
            </div>
            <div class="text-2xl font-black <?= $kpi_por_cliente['pct_cobrado'] >= 90 ? 'text-emerald-600' : ($kpi_por_cliente['pct_cobrado'] >= 50 ? 'text-amber-600' : 'text-rose-600') ?> num"><?= number_format($kpi_por_cliente['pct_cobrado'], 1) ?>%</div>
            <div class="text-[10px] text-slate-400 mt-1"><?= $kpi_por_cliente['pct_cobrado'] >= 90 ? 'Excelente' : ($kpi_por_cliente['pct_cobrado'] >= 50 ? 'Regular' : 'Bajo') ?></div>
        </div>
    </div>

    <?php
        // Calcular Pareto 80/20 sobre $clientes_cxc (ya ordenado por ventas DESC)
        $pareto_ids = [];
        $pareto_total_v = 0.0;
        foreach ($clientes_cxc as $pc) { $pareto_total_v += floatval($pc['total_ventas'] ?? $pc['ventas'] ?? 0); }
        $pareto_acum = 0.0;
        foreach ($clientes_cxc as $pc) {
            if ($pareto_total_v <= 0) break;
            $v_cli = floatval($pc['total_ventas'] ?? $pc['ventas'] ?? 0);
            if ($v_cli <= 0) continue;
            $pareto_ids[intval($pc['id'] ?? 0)] = true;
            $pareto_acum += $v_cli;
            if (($pareto_acum / $pareto_total_v) >= 0.80) break;
        }
        $pareto_num = count($pareto_ids);
        $pareto_tot_cli = max(1, count($clientes_cxc));
        $pareto_pct_cli = round(($pareto_num / $pareto_tot_cli) * 100, 1);
    ?>

    <!-- Cartera Vencida (Aging) + Resumen Pareto 80/20 -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-5">
        <div class="lg:col-span-2 bg-white p-5 rounded-2xl border border-slate-200">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-black text-slate-900 text-sm">Cartera vencida por antigüedad (Aging)</h3>
                <span class="text-[11px] font-bold text-slate-400">Folios con saldo pendiente</span>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-[10px] font-bold text-slate-500 uppercase">0 – 15 días</div>
                    <div class="text-lg font-black tabular-nums mt-0.5" style="color:#0891b2;">$<?= formatoMoneda($aging_cxc['0_15']['monto']) ?></div>
                    <div class="text-[10px] text-slate-400"><?= $aging_cxc['0_15']['folios'] ?> folio<?= $aging_cxc['0_15']['folios'] === 1 ? '' : 's' ?></div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-[10px] font-bold text-slate-500 uppercase">16 – 30 días</div>
                    <div class="text-lg font-black tabular-nums mt-0.5" style="color:#c7990f;">$<?= formatoMoneda($aging_cxc['16_30']['monto']) ?></div>
                    <div class="text-[10px] text-slate-400"><?= $aging_cxc['16_30']['folios'] ?> folio<?= $aging_cxc['16_30']['folios'] === 1 ? '' : 's' ?></div>
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-[10px] font-bold text-slate-500 uppercase">+30 días (crítico)</div>
                    <div class="text-lg font-black tabular-nums mt-0.5" style="color:#d90d98;">$<?= formatoMoneda($aging_cxc['mas30']['monto']) ?></div>
                    <div class="text-[10px] text-slate-400"><?= $aging_cxc['mas30']['folios'] ?> folio<?= $aging_cxc['mas30']['folios'] === 1 ? '' : 's' ?></div>
                </div>
            </div>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-slate-200 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-2">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Concentración Pareto 80/20</span>
                    <i class="fa-solid fa-crown text-xs" style="color:#c7990f;"></i>
                </div>
                <div class="text-2xl font-black text-slate-900 tabular-nums"><?= $pareto_num ?> <span class="text-sm font-bold text-slate-400">clientes</span></div>
                <p class="text-xs text-slate-600 mt-1">Representan el <strong style="color:#6a0973;"><?= $pareto_pct_cli ?>%</strong> de tu cartera y generan el <strong>80%</strong> de tus ventas totales.</p>
            </div>
            <div class="mt-3 pt-2.5 border-t border-slate-100 text-[10px] font-bold text-slate-400">
                Identificados con etiqueta <span class="px-1.5 py-0.5 rounded text-white" style="background-color:#d90d98;">Top 80%</span> en la tabla.
            </div>
        </div>
    </div>

    <!-- Grafico: Top 10 clientes ventas vs pagos -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
        <h3 class="font-black text-slate-900 text-sm mb-4">Top 10 clientes - Ventas vs Cobrado</h3>
        <?php if (empty($clientes_cxc)): ?>
            <div class="text-center text-slate-400 py-12">
                <i class="fa-solid fa-chart-column text-3xl mb-2 block"></i>
                <p class="text-xs">Sin actividad en este periodo</p>
            </div>
        <?php else: ?>
            <div style="height: 320px; position: relative;">
                <canvas id="grafico-cxc-top"></canvas>
            </div>
        <?php endif; ?>
    </div>

    <!-- Tabla de clientes -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200">
                    <tr class="text-left text-[10px] font-extrabold text-slate-500 uppercase tracking-wider">
                        <th class="px-3 py-3">Cliente</th>
                        <th class="px-3 py-3 hidden md:table-cell">Tipo</th>
                        <th class="px-3 py-3 text-center">#V</th>
                        <th class="px-3 py-3 text-right">Ventas</th>
                        <th class="px-3 py-3 text-center">#P</th>
                        <th class="px-3 py-3 text-right">Cobrado</th>
                        <th class="px-3 py-3 text-right">Saldo</th>
                        <th class="px-3 py-3 text-center">%</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($clientes_cxc)): ?>
                        <tr>
                            <td colspan="8" class="px-4 py-12 text-center text-slate-400">
                                <i class="fa-solid fa-users-slash text-3xl mb-2 block"></i>
                                Sin clientes con actividad en el periodo
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($clientes_cxc as $c): 
                            $saldo = $c['saldo'];
                            $pct   = $c['pct_cobrado'];
                            if ($saldo > 0) {
                                $color_saldo = 'text-rose-600';
                                $icono_saldo = 'fa-circle-exclamation';
                            } elseif ($saldo < 0) {
                                $color_saldo = 'text-emerald-600';
                                $icono_saldo = 'fa-arrow-up';
                            } else {
                                $color_saldo = 'text-slate-500';
                                $icono_saldo = 'fa-check';
                            }
                        ?>
                            <tr class="hover:bg-slate-50 transition">
                                <td class="px-3 py-3">
                                    <div class="font-bold text-slate-800 flex items-center gap-1.5"><span><?= htmlspecialchars($c['nombre']) ?></span><?php if (!empty($pareto_ids[intval($c['id'] ?? 0)])): ?><span class="px-1.5 py-0.5 rounded text-[9px] font-extrabold text-white shrink-0" style="background-color:#d90d98;">Top 80%</span><?php endif; ?></div>
                                </td>
                                <td class="px-3 py-3 hidden md:table-cell">
                                    <span class="inline-flex px-2 py-0.5 rounded-md text-[10px] font-bold <?= $c['tipo'] === 'distribuidor' ? 'bg-indigo-50 text-indigo-700' : 'bg-amber-50 text-amber-700' ?>">
                                        <?= ucfirst($c['tipo']) ?>
                                    </span>
                                </td>
                                <td class="px-3 py-3 text-center text-slate-500"><?= $c['num_ventas'] ?></td>
                                <td class="px-3 py-3 text-right font-bold text-pink-600 num">$<?= formatoMoneda($c['total_ventas']) ?></td>
                                <td class="px-3 py-3 text-center text-slate-500"><?= $c['num_pagos'] ?></td>
                                <td class="px-3 py-3 text-right font-bold text-emerald-600 num">$<?= formatoMoneda($c['total_pagos']) ?><?php if (!empty($c['pagos_sin_folio']) && $c['pagos_sin_folio'] > 0): ?><div class="text-[10px] font-normal text-slate-400">+ $<?= formatoMoneda($c['pagos_sin_folio']) ?> otro sist.</div><?php endif; ?></td>
                                <td class="px-3 py-3 text-right font-black <?= $color_saldo ?> num">
                                    <i class="fa-solid <?= $icono_saldo ?> text-[9px]"></i> $<?= formatoMoneda(abs($saldo)) ?>
                                </td>
                                <td class="px-3 py-3 text-center">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold <?= $pct >= 90 ? 'bg-emerald-100 text-emerald-700' : ($pct >= 50 ? 'bg-amber-100 text-amber-700' : 'bg-rose-100 text-rose-700') ?>">
                                        <?= number_format($pct, 0) ?>%
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php endif; ?>


<?php if ($seccion === 'gastos'): ?>

    <!-- Barra de control Gastos (Switch Aguinaldos) -->
    <?php
        $baseUrlGastos = 'index.php?modulo=reportes&seccion=gastos&rango=' . urlencode($rango)
            . ($rango === 'custom' ? '&desde=' . urlencode($fecha_inicio) . '&hasta=' . urlencode($fecha_fin) : '');
        $totG = max(1, floatval($kpi_gastos['total']));
        $pctNom = round((round($kpi_gastos['nomina']['total']) / $totG) * 100, 1);
        $pctAg  = $incluir_aguinaldos ? round((round($kpi_gastos['aguinaldo']['total']) / $totG) * 100, 1) : 0;
        $pctCom = round((round($kpi_gastos['compras']['total']) / $totG) * 100, 1);
        $pctOp  = round((round($kpi_gastos['operativos']['total']) / $totG) * 100, 1);
    ?>
    <div class="bg-white px-4 py-3 rounded-2xl border border-slate-200 mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2 text-xs text-slate-600">
            <i class="fa-solid fa-sliders" style="color:#6a0973;"></i>
            <span class="font-bold text-slate-800">Desglose de egresos:</span>
            <span>Nómina ordinaria separada de aguinaldos para medir el gasto operativo real.</span>
        </div>
        <div class="flex items-center gap-1.5 bg-slate-100 p-1 rounded-xl">
            <a href="<?= $baseUrlGastos ?>&aguinaldos=1"
               class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $incluir_aguinaldos ? 'text-white' : 'text-slate-600 hover:text-slate-900' ?>"
               <?= $incluir_aguinaldos ? 'style="background-color:#d90d98;"' : '' ?>>
                Con aguinaldos
            </a>
            <a href="<?= $baseUrlGastos ?>&aguinaldos=0"
               class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= !$incluir_aguinaldos ? 'text-white' : 'text-slate-600 hover:text-slate-900' ?>"
               <?= !$incluir_aguinaldos ? 'style="background-color:#6a0973;"' : '' ?>>
                Sin aguinaldos
            </a>
        </div>
    </div>

    <!-- KPIs Gastos -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4 mb-5">
        <div class="bg-white p-4 rounded-2xl border border-slate-200">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Nómina ordinaria</span>
                <span class="text-[10px] font-black px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 tabular-nums"><?= $pctNom ?>%</span>
            </div>
            <div class="text-xl font-black tabular-nums" style="color:#6a0973;">$<?= formatoMoneda($kpi_gastos['nomina']['total']) ?></div>
            <div class="text-[10px] text-slate-400 mt-1"><?= number_format($kpi_gastos['nomina']['num']) ?> pago<?= $kpi_gastos['nomina']['num'] === 1 ? '' : 's' ?></div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200 <?= !$incluir_aguinaldos ? 'opacity-50' : '' ?>">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Aguinaldos</span>
                <span class="text-[10px] font-black px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 tabular-nums"><?= $incluir_aguinaldos ? $pctAg . '%' : 'Excluido' ?></span>
            </div>
            <div class="text-xl font-black tabular-nums" style="color:#c7990f;">$<?= formatoMoneda($kpi_gastos['aguinaldo']['total']) ?></div>
            <div class="text-[10px] text-slate-400 mt-1"><?= number_format($kpi_gastos['aguinaldo']['num']) ?> pago<?= $kpi_gastos['aguinaldo']['num'] === 1 ? '' : 's' ?></div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Compras insumos</span>
                <span class="text-[10px] font-black px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 tabular-nums"><?= $pctCom ?>%</span>
            </div>
            <div class="text-xl font-black tabular-nums" style="color:#0891b2;">$<?= formatoMoneda($kpi_gastos['compras']['total']) ?></div>
            <div class="text-[10px] text-slate-400 mt-1"><?= number_format($kpi_gastos['compras']['num']) ?> compra<?= $kpi_gastos['compras']['num'] === 1 ? '' : 's' ?></div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Gastos operativos</span>
                <span class="text-[10px] font-black px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 tabular-nums"><?= $pctOp ?>%</span>
            </div>
            <div class="text-xl font-black tabular-nums" style="color:#d90d98;">$<?= formatoMoneda($kpi_gastos['operativos']['total']) ?></div>
            <div class="text-[10px] text-slate-400 mt-1"><?= number_format($kpi_gastos['operativos']['num']) ?> movimiento<?= $kpi_gastos['operativos']['num'] === 1 ? '' : 's' ?></div>
        </div>
        <div class="bg-white p-4 rounded-2xl border-2 border-slate-900 col-span-2 lg:col-span-1">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">TOTAL GASTOS</span>
                <i class="fa-solid fa-money-bill-trend-up text-slate-900 text-xs"></i>
            </div>
            <div class="text-xl font-black text-slate-900 tabular-nums">$<?= formatoMoneda($kpi_gastos['total']) ?></div>
            <div class="text-[10px] text-slate-400 mt-1 flex items-center justify-between gap-1"><span><?= number_format($kpi_gastos['num_total']) ?> mov.</span><?= renderDeltaBadge($kpi_gastos['total'], $kpi_gastos_prev['total'], true, $prev_label) ?></div>
        </div>
    </div>

    <!-- Gráfico por día (barras apiladas) -->
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
        <h3 class="font-black text-slate-900 text-sm mb-4">Gastos por día (apilado por tipo)</h3>
        <?php if (empty($gastos_serie)): ?>
            <div class="text-center text-slate-400 py-12">
                <i class="fa-solid fa-chart-column text-3xl mb-2 block"></i>
                <p class="text-xs">Sin gastos en este período</p>
            </div>
        <?php else: ?>
            <div style="height: 320px; position: relative;">
                <canvas id="grafico-gastos-serie"></canvas>
            </div>
        <?php endif; ?>
    </div>

    <!-- 3 columnas: Top nómina, compras por cat, gastos op por cat -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-5">

        <!-- Top 15 empleados con más nómina -->
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">Top 15 nómina</h3>
            <?php if (empty($nomina_por_emp)): ?>
                <div class="text-center text-slate-400 py-8">
                    <i class="fa-solid fa-users-slash text-2xl mb-2 block"></i>
                    <p class="text-xs">Sin nómina en el período</p>
                </div>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($nomina_por_emp as $i => $e): ?>
                        <div class="flex items-center gap-2">
                            <span class="w-5 h-5 rounded-full bg-slate-100 text-slate-500 text-[9px] font-black flex items-center justify-center shrink-0"><?= $i+1 ?></span>
                            <div class="flex-1 min-w-0">
                                <div class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($e['nombre']) ?></div>
                                <div class="text-[10px] text-slate-400"><?= $e['num'] ?> pago<?= $e['num'] === 1 ? '' : 's' ?></div>
                            </div>
                            <div class="text-xs font-extrabold text-purple-600 num shrink-0">$<?= formatoMoneda($e['total']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Compras por categoría -->
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">Compras por categoría</h3>
            <?php if (empty($compras_por_cat)): ?>
                <div class="text-center text-slate-400 py-8">
                    <i class="fa-solid fa-box text-2xl mb-2 block"></i>
                    <p class="text-xs">Sin compras en el período</p>
                </div>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($compras_por_cat as $i => $e): ?>
                        <div class="flex items-center gap-2">
                            <span class="w-5 h-5 rounded-full bg-slate-100 text-slate-500 text-[9px] font-black flex items-center justify-center shrink-0"><?= $i+1 ?></span>
                            <div class="flex-1 min-w-0">
                                <div class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($e['nombre']) ?></div>
                                <div class="text-[10px] text-slate-400"><?= $e['num'] ?> compra<?= $e['num'] === 1 ? '' : 's' ?></div>
                            </div>
                            <div class="text-xs font-extrabold text-emerald-600 num shrink-0">$<?= formatoMoneda($e['total']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Gastos operativos por categoría -->
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
            <h3 class="font-black text-slate-900 text-sm mb-4">Gastos operativos por categoría</h3>
            <?php if (empty($gastos_op_por_cat)): ?>
                <div class="text-center text-slate-400 py-8">
                    <i class="fa-solid fa-receipt text-2xl mb-2 block"></i>
                    <p class="text-xs">Sin gastos operativos</p>
                </div>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($gastos_op_por_cat as $i => $e): ?>
                        <div class="flex items-center gap-2">
                            <span class="w-5 h-5 rounded-full bg-slate-100 text-slate-500 text-[9px] font-black flex items-center justify-center shrink-0"><?= $i+1 ?></span>
                            <div class="flex-1 min-w-0">
                                <div class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($e['nombre']) ?></div>
                                <div class="text-[10px] text-slate-400"><?= $e['num'] ?> movimiento<?= $e['num'] === 1 ? '' : 's' ?></div>
                            </div>
                            <div class="text-xs font-extrabold text-rose-600 num shrink-0">$<?= formatoMoneda($e['total']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    </div>

<?php endif; ?>


<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<script>
    // Color palette
    const PALETA = ['#ec4899', '#8b5cf6', '#6366f1', '#10b981', '#f59e0b', '#ef4444', '#14b8a6', '#f97316', '#a855f7', '#06b6d4'];

    // Configuración global
    Chart.defaults.font.family = "'Inter', 'Poppins', sans-serif";
    Chart.defaults.font.size = 11;
    Chart.defaults.color = '#64748b';

    <?php if ($seccion === 'ventas'): ?>

        // ═══ Gráfico 1: Ventas por día (línea) ═══
        const dataVentas = <?= $grafico_ventas_dias ?>;
        if (dataVentas.labels.length > 0) {
            new Chart(document.getElementById('grafico-ventas-dias'), {
                type: 'line',
                data: {
                    labels: dataVentas.labels,
                    datasets: [{
                        label: 'Total vendido ($)',
                        data: dataVentas.montos,
                        borderColor: '#ec4899',
                        backgroundColor: 'rgba(236, 72, 153, 0.1)',
                        tension: 0.35,
                        fill: true,
                        pointRadius: 4,
                        pointBackgroundColor: '#ec4899',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => '$' + Number(ctx.parsed.y).toLocaleString('es-MX')
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: (v) => '$' + Number(v).toLocaleString('es-MX')
                            },
                            grid: { color: '#f1f5f9' }
                        },
                        x: { grid: { display: false } }
                    }
                }
            });
        }

        // ═══ Gráfico 2: Top productos (barras horizontales) ═══
        const dataTop = <?= $grafico_top_productos ?>;
        if (dataTop.labels.length > 0) {
            new Chart(document.getElementById('grafico-top-productos'), {
                type: 'bar',
                data: {
                    labels: dataTop.labels,
                    datasets: [{
                        label: 'Piezas vendidas',
                        data: dataTop.piezas,
                        backgroundColor: PALETA.slice(0, dataTop.labels.length),
                        borderRadius: 6,
                        borderSkipped: false,
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => ctx.parsed.x + ' piezas'
                            }
                        }
                    },
                    scales: {
                        x: { beginAtZero: true, grid: { color: '#f1f5f9' } },
                        y: {
                            grid: { display: false },
                            ticks: { font: { size: 10 } }
                        }
                    }
                }
            });
        }

    <?php endif; ?>

    <?php if ($seccion === 'inventario'): ?>

        // ═══ Gráfico: Top 10 con más stock ═══
        <?php if (!empty($top_stock)): ?>
            const dataStock = <?= json_encode([
                'labels' => array_column($top_stock, 'nombre'),
                'stocks' => array_column($top_stock, 'stock'),
            ], JSON_UNESCAPED_UNICODE) ?>;

            new Chart(document.getElementById('grafico-top-stock'), {
                type: 'bar',
                data: {
                    labels: dataStock.labels,
                    datasets: [{
                        label: 'Stock',
                        data: dataStock.stocks,
                        backgroundColor: '#6366f1',
                        borderRadius: 6,
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { beginAtZero: true, grid: { color: '#f1f5f9' } },
                        y: {
                            grid: { display: false },
                            ticks: { font: { size: 10 } }
                        }
                    }
                }
            });
        <?php endif; ?>

    <?php endif; ?>

    <?php if ($seccion === 'compras'): ?>

        // ═══ Gráfico: Gasto por categoría (doughnut) ═══
        <?php if (!empty($gasto_por_categoria)): ?>
            const dataGasto = <?= $grafico_gasto_categorias ?>;

            new Chart(document.getElementById('grafico-gasto-categorias'), {
                type: 'doughnut',
                data: {
                    labels: dataGasto.labels,
                    datasets: [{
                        data: dataGasto.montos,
                        backgroundColor: PALETA,
                        borderWidth: 2,
                        borderColor: '#fff',
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                padding: 12,
                                boxWidth: 12,
                                boxHeight: 12,
                                font: { size: 10, weight: '600' }
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => ctx.label + ': $' + Number(ctx.parsed).toLocaleString('es-MX')
                            }
                        }
                    }
                }
            });
        <?php endif; ?>

    <?php endif; ?>
    <?php if ($seccion === 'finanzas'): ?>
        const canvasFin = document.getElementById('grafico-finanzas-serie');
        const dataFin = {
            labels: <?= json_encode($fin_labels, JSON_UNESCAPED_UNICODE) ?>,
            ingresos: <?= json_encode($fin_data_ing, JSON_UNESCAPED_UNICODE) ?>,
            gastos: <?= json_encode($fin_data_gas, JSON_UNESCAPED_UNICODE) ?>
        };
        if (canvasFin && dataFin.labels.length > 0) {
            new Chart(canvasFin, {
                type: 'bar',
                data: {
                    labels: dataFin.labels,
                    datasets: [
                        { label: 'Ingresos', data: dataFin.ingresos, backgroundColor: '#10b981', borderRadius: 4 },
                        { label: 'Gastos',   data: dataFin.gastos,   backgroundColor: '#ef4444', borderRadius: 4 }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { padding: 12, boxWidth: 12, boxHeight: 12, font: { size: 10, weight: '600' } }
                        },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => ctx.dataset.label + ': $' + Number(ctx.parsed.y).toLocaleString('es-MX')
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: { callback: (v) => '$' + Number(v).toLocaleString('es-MX') }
                        }
                    }
                }
            });
        }
    <?php endif; ?>

        // Gráfico de tendencia 12 meses
        const canvasTend = document.getElementById('grafico-finanzas-tendencia');
        if (canvasTend) {
            const dataTend = {
                labels: <?= json_encode($tend_labels, JSON_UNESCAPED_UNICODE) ?>,
                ingresos: <?= json_encode($tend_ing, JSON_UNESCAPED_UNICODE) ?>,
                gastos: <?= json_encode($tend_gas, JSON_UNESCAPED_UNICODE) ?>
            };
            new Chart(canvasTend, {
                type: 'bar',
                data: {
                    labels: dataTend.labels.map(m => {
                        const [y, mm] = m.split('-');
                        return ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'][parseInt(mm)-1] + ' ' + y.slice(2);
                    }),
                    datasets: [
                        { label: 'Ingresos', data: dataTend.ingresos, backgroundColor: '#10b981', borderRadius: 6 },
                        { label: 'Gastos',   data: dataTend.gastos,   backgroundColor: '#ef4444', borderRadius: 6 }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { padding: 12, boxWidth: 12, boxHeight: 12, font: { size: 10, weight: '600' } }
                        },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => ctx.dataset.label + ': $' + Number(ctx.parsed.y).toLocaleString('es-MX')
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: { callback: (v) => '$' + Number(v).toLocaleString('es-MX') }
                        }
                    }
                }
            });
        }


    <?php if ($seccion === 'armadores'): ?>
        const canvasArmTend = document.getElementById('grafico-arm-tendencia');
        if (canvasArmTend) {
            new Chart(canvasArmTend, {
                type: 'line',
                data: {
                    labels: <?= json_encode($arm_tend_labels, JSON_UNESCAPED_UNICODE) ?>,
                    datasets: [{
                        label: 'Piezas armadas',
                        data: <?= json_encode($arm_tend_piezas, JSON_UNESCAPED_UNICODE) ?>,
                        borderColor: '#6366f1',
                        backgroundColor: 'rgba(99,102,241,0.1)',
                        tension: 0.3, fill: true, pointRadius: 5,
                        pointBackgroundColor: '#6366f1'
                    }]
                },
                options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
            });
        }
        const canvasArmPiezas = document.getElementById('grafico-arm-piezas');
        if (canvasArmPiezas) {
            const armLabels = <?= json_encode(array_column($arm_ranking, 'armador'), JSON_UNESCAPED_UNICODE) ?>;
            const armPiezas = <?= json_encode(array_map('intval', array_column($arm_ranking, 'piezas')), JSON_UNESCAPED_UNICODE) ?>;
            const armCompl  = <?= json_encode(array_map('intval', array_column($arm_ranking, 'completadas')), JSON_UNESCAPED_UNICODE) ?>;
            new Chart(canvasArmPiezas, {
                type: 'bar',
                data: {
                    labels: armLabels,
                    datasets: [
                        { label: 'Piezas', data: armPiezas, backgroundColor: '#6366f1', borderRadius: 6 },
                        { label: 'Tareas completadas', data: armCompl, backgroundColor: '#10b981', borderRadius: 6 }
                    ]
                },
                options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { padding: 12, boxWidth: 12, boxHeight: 12, font: { size: 10, weight: '600' } } } }, scales: { y: { beginAtZero: true } } }
            });
        }
    <?php endif; ?>

    <?php if ($seccion === 'por_cliente'): ?>
        const canvasCxC = document.getElementById('grafico-cxc-top');
        const dataCxC = <?= $grafico_cxc ?>;
        if (canvasCxC && dataCxC.labels.length > 0) {
            new Chart(canvasCxC, {
                type: 'bar',
                data: {
                    labels: dataCxC.labels,
                    datasets: [
                        { label: 'Ventas', data: dataCxC.ventas, backgroundColor: '#ec4899', borderRadius: 4 },
                        { label: 'Cobrado', data: dataCxC.pagos,  backgroundColor: '#10b981', borderRadius: 4 }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { padding: 12, boxWidth: 12, boxHeight: 12, font: { size: 10, weight: '600' } }
                        },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => ctx.dataset.label + ': $' + Number(ctx.parsed.y).toLocaleString('es-MX')
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: { callback: (v) => '$' + Number(v).toLocaleString('es-MX') }
                        }
                    }
                }
            });
        }
    <?php endif; ?>

    <?php if ($seccion === 'gastos'): ?>
        const canvasGastos = document.getElementById('grafico-gastos-serie');
        const dataGastos = <?= $grafico_gastos ?>;
        if (canvasGastos && dataGastos.labels.length > 0) {
            new Chart(canvasGastos, {
                type: 'bar',
                data: {
                    labels: dataGastos.labels,
                    datasets: [
                        { label: 'Nómina ordinaria', data: dataGastos.nomina,            backgroundColor: '#6a0973', borderRadius: 3 },
                        { label: 'Aguinaldos',       data: dataGastos.aguinaldo || [],   backgroundColor: '#c7990f', borderRadius: 3 },
                        { label: 'Compras insumos',  data: dataGastos.compras,           backgroundColor: '#09cddb', borderRadius: 3 },
                        { label: 'Gastos operativos',data: dataGastos.operativos,        backgroundColor: '#d90d98', borderRadius: 3 }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                            align: 'end',
                            labels: { padding: 14, boxWidth: 12, boxHeight: 12, font: { size: 11, weight: '600' } }
                        },
                        tooltip: {
                            mode: 'index',
                            intersect: false,
                            callbacks: {
                                label: (ctx) => ctx.dataset.label + ': $' + Math.round(Number(ctx.parsed.y)).toLocaleString('es-MX'),
                                footer: (items) => {
                                    const sum = items.reduce((a, b) => a + Number(b.parsed.y || 0), 0);
                                    return 'Total del día: $' + Math.round(sum).toLocaleString('es-MX');
                                }
                            }
                        }
                    },
                    scales: {
                        x: { stacked: true, grid: { display: false } },
                        y: {
                            stacked: true,
                            beginAtZero: true,
                            grace: '15%',
                            ticks: { callback: (v) => '$' + Number(v).toLocaleString('es-MX') }
                        }
                    }
                }
            });
        }
    <?php endif; ?>
</script>
