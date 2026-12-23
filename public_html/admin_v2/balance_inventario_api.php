<?php
$modulo = 'balance_inventario';
require_once __DIR__ . '/includes/guard.php';
require_once __DIR__ . '/cron_corte_inventario.php';

date_default_timezone_set('America/Mexico_City');
$db = $conn ?? $conexion ?? $mysqli;
$db->query("SET time_zone = '-06:00'");
asegurarTablasBalanceInventario($db);

$hoy = date('Y-m-d');
$accion = $_GET['accion'] ?? 'detalle';
$fecha = $_GET['fecha'] ?? $hoy;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Fecha inválida']);
    exit;
}

// Acción: forzar corte manual de hoy
if ($accion === 'cerrar_hoy' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $out = calcularBalanceDia($db, $hoy, true);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'resumen' => $out['resumen']]);
    exit;
}

// Obtener fotografía del día (en vivo si es hoy, congelada si es fecha pasada)
if ($fecha === $hoy) {
    $calc = calcularBalanceDia($db, $hoy, false);
    $resumen = $calc['resumen'];
    $fotografia = $calc['detalle'];
    $esEnCurso = true;
} else {
    $stR = $db->prepare("SELECT * FROM inventario_cortes_diarios WHERE fecha = ? LIMIT 1");
    $stR->bind_param("s", $fecha);
    $stR->execute();
    $resumen = $stR->get_result()->fetch_assoc();

    $stD = $db->prepare("SELECT d.producto_id, d.producto_nombre, d.codigo_interno, d.stock_inicial, d.entradas_prod, d.salidas_venta, d.ajustes_netos, d.stock_final, COALESCE(p.bajo_pedido, 0) AS bajo_pedido, CASE WHEN d.entradas_prod > 0 OR EXISTS(SELECT 1 FROM produccion_asignaciones pa WHERE pa.producto_id = d.producto_id AND pa.deleted_at IS NULL AND (pa.estatus = 'Pendiente' OR DATE(pa.fecha_asignacion) = d.fecha)) THEN 1 ELSE 0 END AS en_produccion FROM inventario_cortes_detalle d LEFT JOIN productos p ON p.id = d.producto_id WHERE d.fecha = ? ORDER BY d.producto_nombre ASC");
    $stD->bind_param("s", $fecha);
    $stD->execute();
    $fotografia = $stD->get_result()->fetch_all(MYSQLI_ASSOC);
    $esEnCurso = false;
}

// Exportar CSV del detalle de un día
if ($accion === 'csv_detalle') {
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"balance_inventario_{$fecha}.csv\"");
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, ['Fecha', 'Codigo', 'Producto', 'Inv. Inicial', '(+) Produccion', '(-) Ventas', '(+/-) Ajustes', 'Inv. Final']);
    foreach ($fotografia as $f) {
        fputcsv($out, [
            $fecha, $f['codigo_interno'], $f['producto_nombre'],
            $f['stock_inicial'], $f['entradas_prod'], $f['salidas_venta'],
            $f['ajustes_netos'], $f['stock_final']
        ]);
    }
    fclose($out);
    exit;
}

// 2. Entradas de Producción del día
$stEnt = $db->prepare("
    SELECT TIME(COALESCE(pa.fecha_fin, pa.updated_at)) AS hora,
           p.nombre AS producto, pa.cantidad, COALESCE(u.nombre, 'Sin asignar') AS armador
    FROM produccion_asignaciones pa
    INNER JOIN productos p ON p.id = pa.producto_id
    LEFT JOIN usuarios u ON u.id = pa.usuario_id
    WHERE pa.estatus = 'Completado' AND pa.deleted_at IS NULL
      AND DATE(COALESCE(pa.fecha_fin, pa.updated_at)) = ?
    ORDER BY COALESCE(pa.fecha_fin, pa.updated_at) DESC
");
$stEnt->bind_param("s", $fecha);
$stEnt->execute();
$entradas = $stEnt->get_result()->fetch_all(MYSQLI_ASSOC);

// 3. Salidas de Ventas del día
$stSal = $db->prepare("
    SELECT TIME(v.fecha_venta) AS hora, v.folio_venta,
           COALESCE(c.nombre_negocio, 'Público General') AS cliente,
           p.nombre AS producto, vd.cantidad
    FROM ventas_detalle vd
    INNER JOIN ventas v ON v.id = vd.venta_id
    INNER JOIN productos p ON p.id = vd.producto_id
    LEFT JOIN clientes c ON c.id = v.cliente_id
    WHERE DATE(v.fecha_venta) = ?
    ORDER BY v.fecha_venta DESC, v.id DESC
");
$stSal->bind_param("s", $fecha);
$stSal->execute();
$salidas = $stSal->get_result()->fetch_all(MYSQLI_ASSOC);

// 4. Ajustes y Cancelaciones (folios borrados + auditoría de productos)
$stCanc = $db->prepare("
    SELECT TIME(fecha_eliminacion) AS hora, 'Folio cancelado' AS tipo,
           CONCAT(folio_venta, ' (', COALESCE(nombre_cliente, 'Cliente'), ') - ', COALESCE(motivo, 'Sin motivo')) AS detalle,
           total_piezas AS piezas, 'Sistema' AS usuario
    FROM folios_borrados
    WHERE DATE(fecha_eliminacion) = ?
    ORDER BY fecha_eliminacion DESC
");
$stCanc->bind_param("s", $fecha);
$stCanc->execute();
$cancelaciones = $stCanc->get_result()->fetch_all(MYSQLI_ASSOC);

$stAud = $db->prepare("
    SELECT TIME(fecha) AS hora, CONCAT('Auditoría: ', accion) AS tipo,
           CONCAT('Producto ID #', registro_id) AS detalle,
           0 AS piezas, COALESCE(usuario_nombre, 'Usuario') AS usuario
    FROM audit_log
    WHERE tabla = 'productos' AND DATE(fecha) = ?
    ORDER BY fecha DESC
    LIMIT 100
");
$stAud->bind_param("s", $fecha);
$stAud->execute();
$auditorias = $stAud->get_result()->fetch_all(MYSQLI_ASSOC);

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'fecha'       => $fecha,
    'en_curso'    => $esEnCurso,
    'resumen'     => $resumen,
    'fotografia'  => $fotografia,
    'entradas'    => $entradas,
    'salidas'     => $salidas,
    'ajustes'     => array_merge($cancelaciones, $auditorias),
], JSON_UNESCAPED_UNICODE);
