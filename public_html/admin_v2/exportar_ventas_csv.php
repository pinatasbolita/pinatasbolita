<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401);
    exit('No autorizado');
}

require_once __DIR__ . '/../conexion.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    http_response_code(403);
    exit('Sin permiso');
}

// ─── Filtros (mismos que ventas.php) ────────────────────────
$buscar      = trim($_GET['buscar'] ?? '');
$fecha_desde = trim($_GET['fecha_desde'] ?? '');
$fecha_hasta = trim($_GET['fecha_hasta'] ?? '');
$cliente_id  = intval($_GET['cliente_id'] ?? 0);

$where  = [];
$params = [];
$types  = '';

if ($buscar !== '') {
    $where[]  = "(v.folio_venta LIKE ? OR c.nombre_negocio LIKE ?)";
    $like     = '%' . $buscar . '%';
    $params[] = $like;
    $params[] = $like;
    $types   .= 'ss';
}
if ($fecha_desde !== '') {
    $where[]  = "DATE(v.fecha_venta) >= ?";
    $params[] = $fecha_desde;
    $types   .= 's';
}
if ($fecha_hasta !== '') {
    $where[]  = "DATE(v.fecha_venta) <= ?";
    $params[] = $fecha_hasta;
    $types   .= 's';
}
if ($cliente_id > 0) {
    $where[]  = "v.cliente_id = ?";
    $params[] = $cliente_id;
    $types   .= 'i';
}

$where_sql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$sql = "
    SELECT v.folio_venta, v.fecha_venta, v.total_piezas, v.precio_de_venta,
           c.nombre_negocio AS nombre_cliente, c.contacto AS contacto_cliente
    FROM ventas v
    LEFT JOIN clientes c ON v.cliente_id = c.id
    $where_sql
    ORDER BY v.fecha_venta DESC
";

$stmt = $conexion->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$res = $stmt->get_result();

// ─── Nombre del archivo ────────────────────────────────────
$sufijo = date('Ymd_His');
$nombre = "ventas_$sufijo.csv";

// ─── Headers HTTP ──────────────────────────────────────────
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $nombre . '"');
header('Pragma: no-cache');
header('Expires: 0');

// BOM UTF-8 para que Excel abra bien los acentos
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');

// Encabezados
fputcsv($out, ['Fecha', 'Folio', 'Cliente', 'Contacto', 'Piezas', 'Total']);

$total_piezas = 0;
$total_monto  = 0.0;
$num_filas    = 0;

while ($v = $res->fetch_assoc()) {
    fputcsv($out, [
        date('d/m/Y H:i', strtotime($v['fecha_venta'])),
        $v['folio_venta'],
        $v['nombre_cliente'] ?? '—',
        $v['contacto_cliente'] ?? '',
        intval($v['total_piezas']),
        number_format((float)$v['precio_de_venta'], 2, '.', ''),
    ]);
    $total_piezas += intval($v['total_piezas']);
    $total_monto  += (float)$v['precio_de_venta'];
    $num_filas++;
}

// Fila de totales
fputcsv($out, []);
fputcsv($out, ['TOTALES', $num_filas . ' ventas', '', '', $total_piezas, number_format($total_monto, 2, '.', '')]);

fclose($out);
$stmt->close();
$conexion->close();
exit;
