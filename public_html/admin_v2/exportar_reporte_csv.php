<?php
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
$permitidas = ['ventas', 'pedidos', 'inventario', 'compras', 'produccion', 'ingresos', 'finanzas', 'por_cliente', 'gastos', 'armadores'];
if (!in_array($seccion, $permitidas, true)) {
    $seccion = 'ventas';
}

$desde = $_GET['desde'] ?? $piso;
$hasta = $_GET['hasta'] ?? $hoy;
$ts_d = strtotime($desde);
$ts_h = strtotime($hasta);
$fecha_inicio = ($ts_d !== false) ? max($piso, date('Y-m-d', $ts_d)) : $piso;
$fecha_fin    = ($ts_h !== false) ? max($fecha_inicio, date('Y-m-d', $ts_h)) : $hoy;

$filename = "reporte_{$seccion}_{$fecha_inicio}_a_{$fecha_fin}.csv";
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
        WHERE p.deleted_at IS NULL AND (p.nota IS NULL OR p.nota <> 'Migración histórica')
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
} else {
    fputcsv($out, ['Seccion', 'Fecha Inicio', 'Fecha Fin', 'Generado']);
    fputcsv($out, [$seccion, $fecha_inicio, $fecha_fin, date('Y-m-d H:i:s')]);
}

fclose($out);
exit;
