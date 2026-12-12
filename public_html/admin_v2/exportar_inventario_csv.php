<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401);
    exit('No autorizado');
}

require_once __DIR__ . '/../conexion.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if (!in_array($rol_usuario, ['superadmin', 'admin', 'inventario'], true)) {
    http_response_code(403);
    exit('Sin permiso');
}

$buscar       = trim($_GET['buscar'] ?? '');
$cat_id       = intval($_GET['cat_id'] ?? 0);
$stock_estado = $_GET['stock_estado'] ?? '';
$visible      = $_GET['visible'] ?? '';

$where  = ['p.deleted_at IS NULL'];
$params = [];
$types  = '';

if ($buscar !== '') {
    $where[]  = "(p.nombre LIKE ? OR p.codigo_interno LIKE ? OR p.codigo_comercial LIKE ? OR p.codigo_barras LIKE ?)";
    $like     = '%' . $buscar . '%';
    $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
    $types   .= 'ssss';
}
if ($cat_id > 0) {
    $where[]  = "EXISTS (SELECT 1 FROM producto_categoria pc WHERE pc.producto_id = p.id AND pc.categoria_id = ?)";
    $params[] = $cat_id;
    $types   .= 'i';
}
if ($stock_estado === 'sin')          $where[] = "p.cantidad_disponible = 0";
elseif ($stock_estado === 'critico')  $where[] = "p.cantidad_disponible BETWEEN 1 AND 5";
elseif ($stock_estado === 'ok')       $where[] = "p.cantidad_disponible > 5";

if ($visible === '1')       $where[] = "p.visible = 1";
elseif ($visible === '0')   $where[] = "p.visible = 0";

$where_sql = 'WHERE ' . implode(' AND ', $where);

$sql = "
    SELECT p.id, p.nombre, p.codigo_interno, p.codigo_comercial, p.codigo_barras,
           p.precio, p.precio_mayoreo, p.precio_distribuidor,
           p.cantidad_disponible, p.visible,
      (SELECT GROUP_CONCAT(c.nombre_categoria SEPARATOR ', ')
       FROM producto_categoria pc
       LEFT JOIN categorias c ON pc.categoria_id = c.id
       WHERE pc.producto_id = p.id) AS categorias_texto
    FROM productos p
    $where_sql
    ORDER BY p.nombre ASC
";

$stmt = $conexion->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$res = $stmt->get_result();

$nombre = 'inventario_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $nombre . '"');
header('Pragma: no-cache');
header('Expires: 0');

echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');
fputcsv($out, ['ID', 'Nombre', 'Cod. Interno', 'Cod. Comercial', 'Cod. Barras', 'Categorias', 'Precio', 'Mayoreo', 'Distribuidor', 'Stock', 'Visible en web']);

$total_piezas = 0;
$total_valor  = 0.0;
$num_filas    = 0;

while ($p = $res->fetch_assoc()) {
    fputcsv($out, [
        intval($p['id']),
        $p['nombre'],
        $p['codigo_interno'] ?? '',
        $p['codigo_comercial'] ?? '',
        $p['codigo_barras'] ?? '',
        $p['categorias_texto'] ?? '',
        number_format((float)$p['precio'], 2, '.', ''),
        number_format((float)$p['precio_mayoreo'], 2, '.', ''),
        number_format((float)$p['precio_distribuidor'], 2, '.', ''),
        intval($p['cantidad_disponible']),
        (int)$p['visible'] === 1 ? 'Si' : 'No',
    ]);
    $total_piezas += intval($p['cantidad_disponible']);
    $total_valor  += (float)$p['precio'] * intval($p['cantidad_disponible']);
    $num_filas++;
}

fputcsv($out, []);
fputcsv($out, ['TOTALES', $num_filas . ' productos', '', '', '', '', '', '', '', $total_piezas, '$' . number_format($total_valor, 2, '.', '')]);

fclose($out);
$stmt->close();
$conexion->close();
exit;
