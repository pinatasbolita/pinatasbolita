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
if (!in_array($rol_usuario, ['superadmin', 'admin', 'inventario', 'armador'], true)) {
    http_response_code(403);
    echo json_encode(['error' => 'Sin permiso']);
    exit;
}

$sql = "
    SELECT c.id, c.nombre,
           COUNT(m.id) AS total_materiales
    FROM categorias_materiales c
    LEFT JOIN inventario_materiales m
           ON m.categoria_id = c.id AND m.deleted_at IS NULL
    WHERE c.deleted_at IS NULL
    GROUP BY c.id, c.nombre
    ORDER BY c.nombre ASC
";

$res = $conexion->query($sql);
$categorias = [];
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $categorias[] = [
            'id'               => intval($r['id']),
            'nombre'           => $r['nombre'],
            'total_materiales' => intval($r['total_materiales']),
        ];
    }
}

$conexion->close();

echo json_encode([
    'ok'         => true,
    'categorias' => $categorias,
]);
