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

$buscar      = trim($_GET['buscar'] ?? '');
$fecha_desde = trim($_GET['fecha_desde'] ?? '');
$fecha_hasta = trim($_GET['fecha_hasta'] ?? '');
$cat_id      = intval($_GET['cat_id'] ?? 0);
$proveedor   = trim($_GET['proveedor'] ?? '');
$tipo_doc    = trim($_GET['tipo_doc'] ?? '');

$where  = ['1=1'];
$params = [];
$types  = '';

if ($buscar !== '') {
    $where[]  = "(m.nombre_material LIKE ? OR c.proveedor LIKE ? OR c.nota LIKE ?)";
    $like     = '%' . $buscar . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
    $types   .= 'sss';
}
if ($fecha_desde !== '') {
    $where[]  = "DATE(c.fecha_compra) >= ?";
    $params[] = $fecha_desde;
    $types   .= 's';
}
if ($fecha_hasta !== '') {
    $where[]  = "DATE(c.fecha_compra) <= ?";
    $params[] = $fecha_hasta;
    $types   .= 's';
}
if ($cat_id > 0) {
    $where[]  = "m.categoria_id = ?";
    $params[] = $cat_id;
    $types   .= 'i';
}
if ($proveedor !== '') {
    $where[]  = "c.proveedor = ?";
    $params[] = $proveedor;
    $types   .= 's';
}
if ($tipo_doc !== '') {
    $where[]  = "c.tipo_documento = ?";
    $params[] = $tipo_doc;
    $types   .= 's';
}

$where_sql = 'WHERE ' . implode(' AND ', $where);

$sql = "
    SELECT c.fecha_compra, m.nombre_material, cat.nombre AS categoria_nombre,
           c.cantidad, c.unidad, c.precio_unitario, c.subtotal,
           c.proveedor, c.nota, u.nombre AS usuario_nombre,
           c.tipo_documento, c.folio_documento, c.fecha_documento, c.monto_documento
    FROM material_compras c
    LEFT JOIN inventario_materiales m ON c.material_id = m.id
    LEFT JOIN categorias_materiales cat ON m.categoria_id = cat.id
    LEFT JOIN usuarios u ON c.usuario_id = u.id
    $where_sql
    ORDER BY c.fecha_compra DESC, c.id DESC
";

$stmt = $conexion->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$res = $stmt->get_result();

$nombre = 'compras_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $nombre . '"');
header('Pragma: no-cache');
header('Expires: 0');

echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');
fputcsv($out, ['Fecha', 'Material', 'Categoria', 'Cantidad', 'Unidad', 'Precio Unitario', 'Subtotal', 'Proveedor', 'Nota', 'Registro por', 'Tipo Doc', 'Folio Doc', 'Fecha Doc', 'Monto Doc']);

$total = 0;
$num = 0;

while ($c = $res->fetch_assoc()) {
    fputcsv($out, [
        date('d/m/Y H:i', strtotime($c['fecha_compra'])),
        $c['nombre_material'] ?? 'Material eliminado',
        $c['categoria_nombre'] ?? '',
        number_format((float)$c['cantidad'], 2, '.', ''),
        $c['unidad'],
        number_format((float)$c['precio_unitario'], 2, '.', ''),
        number_format((float)$c['subtotal'], 2, '.', ''),
        $c['proveedor'] ?? '',
        $c['nota'] ?? '',
        $c['usuario_nombre'] ?? '',
        $c['tipo_documento'] ?? '',
        $c['folio_documento'] ?? '',
        $c['fecha_documento'] ? date('d/m/Y', strtotime($c['fecha_documento'])) : '',
        $c['monto_documento'] ? number_format((float)$c['monto_documento'], 2, '.', '') : '',
    ]);
    $total += (float)$c['subtotal'];
    $num++;
}

fputcsv($out, []);
fputcsv($out, ['TOTALES', $num . ' compras', '', '', '', '', number_format($total, 2, '.', ''), '', '', '']);

fclose($out);
$stmt->close();
$conexion->close();
exit;
