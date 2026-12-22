<?php
// admin_v2/exportar_finanzas_csv.php
// Exporta el reporte Finanzas a CSV con 4 secciones

require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401); die('No autorizado.');
}

require_once __DIR__ . '/../conexion.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
$nombre_usuario = $_SESSION['admin_nombre'] ?? 'N/A';

if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    http_response_code(403); die('Sin permiso.');
}

// ─── Rango de fechas ────────────────────────────────────────
$desde = trim($_GET['desde'] ?? '');
$hasta = trim($_GET['hasta'] ?? '');

if ($desde === '' || !strtotime($desde)) $desde = date('Y-m-01');
if ($hasta === '' || !strtotime($hasta)) $hasta = date('Y-m-d');
if (strtotime($desde) > strtotime($hasta)) { $tmp = $desde; $desde = $hasta; $hasta = $tmp; }

$dias = (strtotime($hasta) - strtotime($desde)) / 86400 + 1;

// ─── Headers de descarga ────────────────────────────────────
$fname = 'finanzas_' . $desde . '_a_' . $hasta . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $fname . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');

// BOM UTF-8 (Excel-friendly)
fwrite($out, "\xEF\xBB\xBF");

// Helper: escribir fila con escape
function csv_row($out, $arr) {
    fputcsv($out, $arr, ',', '"', '\\');
}

// ─── Info general ───────────────────────────────────────────
csv_row($out, ['REPORTE FINANZAS — Piñatas Bolita']);
csv_row($out, ['Generado', date('d/m/Y H:i')]);
csv_row($out, ['Periodo', $desde . ' — ' . $hasta . ' (' . $dias . ' días)']);
csv_row($out, ['Usuario', $nombre_usuario ?? 'N/A']);
csv_row($out, []);
csv_row($out, ['═══ RESUMEN ═══']);
csv_row($out, ['Concepto', 'Total']);

// ─── Ingresos totales ──────────────────────────────────────
$stmt = $conexion->prepare("SELECT COALESCE(SUM(monto),0) AS t, COUNT(*) AS n FROM pagos_recibidos WHERE deleted_at IS NULL AND (nota IS NULL OR nota <> 'Migración histórica') AND DATE(fecha_pago) BETWEEN ? AND ?");
$stmt->bind_param('ss', $desde, $hasta); $stmt->execute();
$r = $stmt->get_result()->fetch_assoc(); $stmt->close();
$ingresos = floatval($r['t']); $num_ing = intval($r['n']);
csv_row($out, ['Ingresos', number_format($ingresos, 2, '.', '') . ' (' . $num_ing . ' pagos)']);

// ─── Materiales producción ────────────────────────────────
$stmt = $conexion->prepare("SELECT COALESCE(SUM(mc.subtotal),0) AS t, COUNT(*) AS n FROM material_compras mc INNER JOIN inventario_materiales im ON im.id = mc.material_id WHERE mc.deleted_at IS NULL AND im.categoria_id NOT IN (14,15,16,17,18,19) AND DATE(mc.fecha_compra) BETWEEN ? AND ?");
$stmt->bind_param('ss', $desde, $hasta); $stmt->execute();
$r = $stmt->get_result()->fetch_assoc(); $stmt->close();
$mat_prod = floatval($r['t']); $num_mat = intval($r['n']);
csv_row($out, ['Materiales de producción', number_format($mat_prod, 2, '.', '') . ' (' . $num_mat . ' compras)']);

// ─── Gastos operativos ────────────────────────────────────
$stmt = $conexion->prepare("SELECT COALESCE(SUM(monto),0) AS t, COUNT(*) AS n FROM gastos_operativos WHERE deleted_at IS NULL AND fecha BETWEEN ? AND ?");
$stmt->bind_param('ss', $desde, $hasta); $stmt->execute();
$r = $stmt->get_result()->fetch_assoc(); $stmt->close();
$gastos_op = floatval($r['t']); $num_op = intval($r['n']);
csv_row($out, ['Gastos operativos', number_format($gastos_op, 2, '.', '') . ' (' . $num_op . ' movs)']);

// ─── Salarios ─────────────────────────────────────────────
$stmt = $conexion->prepare("SELECT COALESCE(SUM(monto_neto),0) AS t, COUNT(*) AS n FROM empleado_pagos WHERE deleted_at IS NULL AND fecha_pago BETWEEN ? AND ?");
$stmt->bind_param('ss', $desde, $hasta); $stmt->execute();
$r = $stmt->get_result()->fetch_assoc(); $stmt->close();
$salarios = floatval($r['t']); $num_sal = intval($r['n']);
csv_row($out, ['Salarios', number_format($salarios, 2, '.', '') . ' (' . $num_sal . ' pagos)']);

$total_gastos = $mat_prod + $gastos_op + $salarios;
$balance = $ingresos - $total_gastos;
$margen  = $ingresos > 0 ? round(($balance / $ingresos) * 100, 1) : 0;

csv_row($out, ['Total gastos', number_format($total_gastos, 2, '.', '')]);
csv_row($out, ['Balance', number_format($balance, 2, '.', '')]);
csv_row($out, ['Margen %', number_format($margen, 1, '.', '') . '%']);
csv_row($out, []);

// ─── SECCIÓN 1: Ingresos detallados ────────────────────────
csv_row($out, ['═══ INGRESOS DETALLADOS (' . $num_ing . ') ═══']);
csv_row($out, ['Fecha', 'Cliente', 'Monto', 'Método', 'Referencia', 'Nota']);

$stmt = $conexion->prepare("
    SELECT pr.fecha_pago, pr.monto, pr.metodo_pago, pr.referencia, pr.nota,
           COALESCE(NULLIF(c.nombre_negocio,''), c.nombre_responsable, '—') AS cliente
    FROM pagos_recibidos pr
    LEFT JOIN clientes c ON c.id = pr.cliente_id
    WHERE pr.deleted_at IS NULL
      AND (pr.nota IS NULL OR pr.nota <> 'Migración histórica')
      AND DATE(pr.fecha_pago) BETWEEN ? AND ?
    ORDER BY pr.fecha_pago ASC
");
$stmt->bind_param('ss', $desde, $hasta); $stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    csv_row($out, [
        date('d/m/Y', strtotime($row['fecha_pago'])),
        trim($row['cliente']) ?: '—',
        number_format(floatval($row['monto']), 2, '.', ''),
        $row['metodo_pago'] ?? '',
        $row['referencia'] ?? '',
        $row['nota'] ?? ''
    ]);
}
$stmt->close();
csv_row($out, []);

// ─── SECCIÓN 2: Materiales producción ─────────────────────
csv_row($out, ['═══ MATERIALES DE PRODUCCIÓN (' . $num_mat . ') ═══']);
csv_row($out, ['Fecha', 'Material', 'Proveedor', 'Cantidad', 'Unidad', 'Precio Unit.', 'Subtotal']);

$stmt = $conexion->prepare("
    SELECT mc.fecha_compra, mc.cantidad, mc.unidad, mc.precio_unitario, mc.subtotal, mc.proveedor,
           COALESCE(im.nombre_material, '—') AS material
    FROM material_compras mc
    INNER JOIN inventario_materiales im ON im.id = mc.material_id
    WHERE mc.deleted_at IS NULL
      AND im.categoria_id NOT IN (14,15,16,17,18,19)
      AND DATE(mc.fecha_compra) BETWEEN ? AND ?
    ORDER BY mc.fecha_compra ASC
");
$stmt->bind_param('ss', $desde, $hasta); $stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    csv_row($out, [
        date('d/m/Y', strtotime($row['fecha_compra'])),
        $row['material'],
        $row['proveedor'] ?? '',
        number_format(floatval($row['cantidad']), 2, '.', ''),
        $row['unidad'] ?? '',
        number_format(floatval($row['precio_unitario']), 2, '.', ''),
        number_format(floatval($row['subtotal']), 2, '.', '')
    ]);
}
$stmt->close();
csv_row($out, []);

// ─── SECCIÓN 3: Gastos operativos ─────────────────────────
csv_row($out, ['═══ GASTOS OPERATIVOS (' . $num_op . ') ═══']);
csv_row($out, ['Fecha', 'Categoría', 'Concepto', 'Proveedor', 'Referencia', 'Monto']);

$stmt = $conexion->prepare("
    SELECT go.fecha, go.concepto, go.proveedor, go.referencia, go.monto,
           COALESCE(goc.nombre, '—') AS categoria
    FROM gastos_operativos go
    LEFT JOIN gastos_operativos_categorias goc ON goc.id = go.categoria_id
    WHERE go.deleted_at IS NULL
      AND go.fecha BETWEEN ? AND ?
    ORDER BY go.fecha ASC
");
$stmt->bind_param('ss', $desde, $hasta); $stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    csv_row($out, [
        date('d/m/Y', strtotime($row['fecha'])),
        $row['categoria'],
        $row['concepto'] ?? '',
        $row['proveedor'] ?? '',
        $row['referencia'] ?? '',
        number_format(floatval($row['monto']), 2, '.', '')
    ]);
}
$stmt->close();
csv_row($out, []);

// ─── SECCIÓN 4: Nómina detallada ──────────────────────────
csv_row($out, ['═══ NÓMINA (' . $num_sal . ') ═══']);
csv_row($out, ['Fecha pago', 'Empleado', 'Días', 'Bruto', 'Bono', 'Descuento', 'Neto', 'Método']);

$stmt = $conexion->prepare("
    SELECT ep.fecha_pago, ep.dias_trabajados, ep.monto_bruto, ep.bono, ep.descuento, ep.monto_neto, ep.metodo_pago,
           CONCAT(e.nombre, ' ', COALESCE(e.apellido_paterno,''), ' ', COALESCE(e.apellido_materno,'')) AS empleado
    FROM empleado_pagos ep
    INNER JOIN empleados e ON e.id = ep.empleado_id
    WHERE ep.deleted_at IS NULL
      AND ep.fecha_pago BETWEEN ? AND ?
    ORDER BY ep.fecha_pago ASC, e.nombre ASC
");
$stmt->bind_param('ss', $desde, $hasta); $stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    csv_row($out, [
        date('d/m/Y', strtotime($row['fecha_pago'])),
        trim($row['empleado']),
        intval($row['dias_trabajados']),
        number_format(floatval($row['monto_bruto']), 2, '.', ''),
        number_format(floatval($row['bono']), 2, '.', ''),
        number_format(floatval($row['descuento']), 2, '.', ''),
        number_format(floatval($row['monto_neto']), 2, '.', ''),
        $row['metodo_pago'] ?? ''
    ]);
}
$stmt->close();

csv_row($out, []);
csv_row($out, ['_Fin del reporte_', 'Generado por Piñatas Bolita Admin v2']);

fclose($out);
$conexion->close();
exit;
