<?php
$modulo = 'reportes';
require_once __DIR__ . '/includes/guard.php';
if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/includes/session_init.php';
}
foreach (['conexion.php', '../conexion.php', 'config/conexion.php', 'includes/conexion.php'] as $p) {
    if (file_exists(__DIR__ . '/' . $p)) {
        require_once __DIR__ . '/' . $p;
        break;
    }
}
if (!isset($conexion) || !($conexion instanceof mysqli)) {
    http_response_code(500);
    exit('Sin conexion a BD');
}

$piso = '2026-09-03';
$hoy  = date('Y-m-d');
$seccion = $_GET['seccion'] ?? 'ventas';
$permitidas = ['resumen', 'ventas', 'pedidos', 'inventario', 'compras', 'produccion', 'ingresos', 'finanzas', 'por_cliente', 'gastos', 'armadores'];
$mercado = $_GET['mercado'] ?? 'todos';
if (!in_array($mercado, ['todos', 'nacional', 'exportacion'], true)) { $mercado = 'todos'; }
$sql_m_v = $mercado === 'nacional' ? ' AND v.cliente_id IN (SELECT id FROM clientes WHERE es_exportacion = 0) ' : ($mercado === 'exportacion' ? ' AND v.cliente_id IN (SELECT id FROM clientes WHERE es_exportacion = 1) ' : '');
$sql_m_p = $mercado === 'nacional' ? ' AND p.cliente_id IN (SELECT id FROM clientes WHERE es_exportacion = 0) ' : ($mercado === 'exportacion' ? ' AND p.cliente_id IN (SELECT id FROM clientes WHERE es_exportacion = 1) ' : '');
$sql_m_c = $mercado === 'nacional' ? ' AND c.es_exportacion = 0 ' : ($mercado === 'exportacion' ? ' AND c.es_exportacion = 1 ' : '');
if (!in_array($seccion, $permitidas, true)) {
    $seccion = 'ventas';
}

$desde = $_GET['desde'] ?? $piso;
$hasta = $_GET['hasta'] ?? $hoy;
$ts_d = strtotime($desde);
$ts_h = strtotime($hasta);
$fecha_inicio = ($ts_d !== false) ? max($piso, date('Y-m-d', $ts_d)) : $piso;
$fecha_fin    = ($ts_h !== false) ? max($fecha_inicio, date('Y-m-d', $ts_h)) : $hoy;

$filename = "reporte_{$seccion}_{$mercado}_{$fecha_inicio}_a_{$fecha_fin}.csv";
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");

if ($seccion === 'pedidos') {
    fputcsv($out, ['Producto', 'Codigo Interno', 'Pedidos Activos', 'Piezas Pendientes', 'Stock Actual', 'Faltante Fabricar', 'Monto Pendiente']);
    $stmt = $conexion->prepare("
        SELECT pr.nombre, pr.codigo_interno, COUNT(DISTINCT p.id) AS num_pedidos,
               COALESCE(SUM(pd.cantidad_pendiente), 0) AS pendientes,
               pr.cantidad_disponible AS stock_actual,
               GREATEST(0, COALESCE(SUM(pd.cantidad_pendiente), 0) - pr.cantidad_disponible) AS faltante,
               COALESCE(SUM(pd.cantidad_pendiente * pd.precio_unitario), 0) AS monto_pendiente
        FROM pedido_detalle pd
        INNER JOIN pedidos p ON p.id = pd.pedido_id
        INNER JOIN productos pr ON pr.id = pd.producto_id
        WHERE p.deleted_at IS NULL AND p.estado IN ('pendiente', 'parcial')
          AND pd.cantidad_pendiente > 0 AND DATE(p.fecha_pedido) BETWEEN ? AND ?
        GROUP BY pr.id, pr.nombre, pr.codigo_interno, pr.cantidad_disponible
        ORDER BY faltante DESC, pendientes DESC
    ");
    $stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [$r['nombre'], $r['codigo_interno'], $r['num_pedidos'], $r['pendientes'], $r['stock_actual'], $r['faltante'], number_format((float)$r['monto_pendiente'], 2, '.', '')]);
    }
    $stmt->close();
} elseif ($seccion === 'compras') {
    fputcsv($out, ['Fecha Compra', 'Material', 'Proveedor', 'Cantidad', 'Unidad', 'Precio Unitario', 'Subtotal']);
    $stmt = $conexion->prepare("
        SELECT DATE(mc.fecha_compra) AS fecha, im.nombre_material, mc.proveedor, mc.cantidad, mc.unidad, mc.precio_unitario, mc.subtotal
        FROM material_compras mc
        INNER JOIN inventario_materiales im ON im.id = mc.material_id
        WHERE mc.deleted_at IS NULL AND DATE(mc.fecha_compra) BETWEEN ? AND ?
        ORDER BY mc.fecha_compra DESC
    ");
    $stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [$r['fecha'], $r['nombre_material'], $r['proveedor'], $r['cantidad'], $r['unidad'], number_format((float)$r['precio_unitario'], 2, '.', ''), number_format((float)$r['subtotal'], 2, '.', '')]);
    }
    $stmt->close();
} elseif ($seccion === 'gastos') {
    fputcsv($out, ['Fecha', 'Concepto', 'Categoria', 'Monto']);
    $stmt = $conexion->prepare("
        SELECT fecha, concepto, categoria, monto
        FROM gastos_operativos
        WHERE deleted_at IS NULL AND fecha BETWEEN ? AND ?
        ORDER BY fecha DESC
    ");
    $stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [$r['fecha'], $r['concepto'], $r['categoria'], number_format((float)$r['monto'], 2, '.', '')]);
    }
    $stmt->close();
} elseif ($seccion === 'ingresos') {
    fputcsv($out, ['Fecha Pago', 'Cliente', 'Metodo Pago', 'Monto', 'Nota']);
    $stmt = $conexion->prepare("
        SELECT DATE(p.fecha_pago) AS fecha, COALESCE(c.nombre_negocio, '') AS cliente, p.metodo_pago, p.monto, COALESCE(p.nota, '') AS nota
        FROM pagos_recibidos p
        LEFT JOIN clientes c ON c.id = p.cliente_id
        WHERE p.deleted_at IS NULL {$sql_m_p} AND (p.nota IS NULL OR p.nota <> 'Migración histórica')
          AND DATE(p.fecha_pago) BETWEEN ? AND ?
        ORDER BY p.fecha_pago DESC
    ");
    $stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [$r['fecha'], $r['cliente'], $r['metodo_pago'], number_format((float)$r['monto'], 2, '.', ''), $r['nota']]);
    }
    $stmt->close();
} elseif ($seccion === 'inventario') {
    fputcsv($out, ['Codigo Interno', 'Producto', 'Stock Disponible', 'Precio Menudeo', 'Precio Mayoreo', 'Precio Distribuidor']);
    $res = $conexion->query("SELECT codigo_interno, nombre, cantidad_disponible, precio, precio_mayoreo, precio_distribuidor FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            fputcsv($out, [$r['codigo_interno'], $r['nombre'], $r['cantidad_disponible'], number_format((float)$r['precio'], 2, '.', ''), number_format((float)$r['precio_mayoreo'], 2, '.', ''), number_format((float)$r['precio_distribuidor'], 2, '.', '')]);
        }
    }
} elseif ($seccion === 'ventas' || $seccion === 'resumen') {
    fputcsv($out, ['Fecha', 'Folio', 'Cliente', 'Mercado', 'Piezas', 'Total Venta']);
    $stmt = $conexion->prepare("
        SELECT DATE(v.fecha_venta) AS fecha, v.folio_venta, COALESCE(c.nombre_negocio, '') AS cliente,
               CASE WHEN c.es_exportacion = 1 THEN 'Exportacion' ELSE 'Nacional' END AS mercado_cli,
               v.total_piezas, v.precio_de_venta
        FROM ventas v
        LEFT JOIN clientes c ON c.id = v.cliente_id
        WHERE DATE(v.fecha_venta) BETWEEN ? AND ? {$sql_m_v}
        ORDER BY v.fecha_venta DESC, v.id DESC
    ");
    $stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [$r['fecha'], $r['folio_venta'], $r['cliente'], $r['mercado_cli'], $r['total_piezas'], number_format((float)$r['precio_de_venta'], 2, '.', '')]);
    }
    $stmt->close();
} elseif ($seccion === 'por_cliente') {
    fputcsv($out, ['Cliente', 'Tipo', 'Mercado', 'Num Ventas', 'Total Ventas', 'Cobrado Folios', 'Pagos Otro Sistema', 'Saldo Real Folios', '% Cobrado']);
    $res = $conexion->query("
        SELECT c.nombre_negocio, c.tipo_cliente,
               CASE WHEN c.es_exportacion = 1 THEN 'Exportacion' ELSE 'Nacional' END AS mercado_cli,
               COALESCE(v_agg.num_ventas, 0) AS num_ventas,
               COALESCE(v_agg.total_ventas, 0) AS total_ventas,
               COALESCE(p_agg.total_pagos, 0) AS total_pagos,
               COALESCE(ps_agg.pagos_sin_folio, 0) AS pagos_sin_folio,
               COALESCE(s_agg.saldo_real, 0) AS saldo_real
        FROM clientes c
        LEFT JOIN (SELECT cliente_id, COUNT(*) AS num_ventas, COALESCE(SUM(precio_de_venta), 0) AS total_ventas FROM ventas GROUP BY cliente_id) v_agg ON v_agg.cliente_id = c.id
        LEFT JOIN (SELECT v.cliente_id, COALESCE(SUM(p.monto), 0) AS total_pagos FROM pagos_recibidos p INNER JOIN ventas v ON v.id = p.venta_id WHERE p.deleted_at IS NULL GROUP BY v.cliente_id) p_agg ON p_agg.cliente_id = c.id
        LEFT JOIN (SELECT p.cliente_id, COALESCE(SUM(p.monto), 0) AS pagos_sin_folio FROM pagos_recibidos p LEFT JOIN ventas v ON v.id = p.venta_id WHERE p.deleted_at IS NULL AND (p.venta_id IS NULL OR p.venta_id = 0 OR v.id IS NULL) GROUP BY p.cliente_id) ps_agg ON ps_agg.cliente_id = c.id
        LEFT JOIN (SELECT cliente_id, COALESCE(SUM(saldo_folio), 0) AS saldo_real FROM (SELECT v.cliente_id, GREATEST(0, v.precio_de_venta - COALESCE(SUM(p.monto), 0)) AS saldo_folio FROM ventas v LEFT JOIN pagos_recibidos p ON p.venta_id = v.id AND p.deleted_at IS NULL GROUP BY v.id, v.cliente_id, v.precio_de_venta) sf GROUP BY cliente_id) s_agg ON s_agg.cliente_id = c.id
        WHERE c.deleted_at IS NULL {$sql_m_c}
        HAVING total_ventas > 0 OR total_pagos > 0 OR pagos_sin_folio > 0
        ORDER BY total_ventas DESC, c.nombre_negocio ASC
    ");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $tv = (float)$r['total_ventas'];
            $tp = (float)$r['total_pagos'];
            $pct = $tv > 0 ? round(($tp / $tv) * 100, 1) : 0;
            fputcsv($out, [
                $r['nombre_negocio'], $r['tipo_cliente'], $r['mercado_cli'], $r['num_ventas'],
                number_format($tv, 2, '.', ''), number_format($tp, 2, '.', ''),
                number_format((float)$r['pagos_sin_folio'], 2, '.', ''),
                number_format((float)$r['saldo_real'], 2, '.', ''), $pct . '%'
            ]);
        }
    }
} else {
    fputcsv($out, ['Seccion', 'Mercado', 'Fecha Inicio', 'Fecha Fin', 'Generado']);
    fputcsv($out, [$seccion, $mercado, $fecha_inicio, $fecha_fin, date('Y-m-d H:i:s')]);
}

fclose($out);
exit;
