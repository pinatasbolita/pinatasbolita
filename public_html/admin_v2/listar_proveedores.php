<?php
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

require_once __DIR__ . '/../conexion.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if (!in_array($rol_usuario, ['superadmin', 'admin', 'inventario'], true)) {
    http_response_code(403);
    echo json_encode(['error' => 'Sin permiso']);
    exit;
}

$solo_activos = ($_GET['activos'] ?? '1') === '1';

$sql = "
    SELECT p.id, p.nombre, p.contacto, p.telefono, p.email, p.activo,
           p.direccion, p.notas, p.sirve_todas,
           COUNT(c.id) AS total_compras,
           COALESCE(SUM(c.subtotal), 0) AS total_gastado
    FROM proveedores p
    LEFT JOIN material_compras c ON c.proveedor_id = p.id
    WHERE p.deleted_at IS NULL
";
if ($solo_activos) {
    $sql .= " AND p.activo = 1";
}
$sql .= " GROUP BY p.id
          ORDER BY p.nombre ASC";

$res = $conexion->query($sql);
$proveedores = [];
if ($res) {
    while ($r = $res->fetch_assoc()) {
        // Cargar categorías del proveedor
        $cats = [];
        $stmt_cat = $conexion->prepare("
            SELECT c.id, c.nombre
            FROM proveedor_categoria pc
            LEFT JOIN categorias_materiales c ON c.id = pc.categoria_id
            WHERE pc.proveedor_id = ?
            ORDER BY c.nombre ASC
        ");
        $pid = intval($r['id']);
        $stmt_cat->bind_param('i', $pid);
        $stmt_cat->execute();
        $res_cat = $stmt_cat->get_result();
        while ($cc = $res_cat->fetch_assoc()) {
            if ($cc['id']) $cats[] = ['id' => intval($cc['id']), 'nombre' => $cc['nombre']];
        }
        $stmt_cat->close();

        $proveedores[] = [
            'id'             => $pid,
            'nombre'         => $r['nombre'],
            'contacto'       => $r['contacto'],
            'telefono'       => $r['telefono'],
            'email'          => $r['email'],
            'direccion'      => $r['direccion'],
            'notas'          => $r['notas'],
            'activo'         => intval($r['activo']),
            'sirve_todas'    => intval($r['sirve_todas']),
            'categorias'     => $cats,
            'total_compras'  => intval($r['total_compras']),
            'total_gastado'  => floatval($r['total_gastado']),
        ];
    }
}

$conexion->close();

echo json_encode([
    'ok'          => true,
    'proveedores' => $proveedores,
]);
