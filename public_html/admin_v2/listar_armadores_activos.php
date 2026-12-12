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
if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    http_response_code(403);
    echo json_encode(['error' => 'Sin permiso']);
    exit;
}

$origen_id = intval($_GET['origen_id'] ?? 0);

$sql = "
    SELECT u.id, u.nombre,
           (SELECT COUNT(*) FROM produccion_asignaciones pa
            WHERE pa.usuario_id = u.id AND pa.estatus = 'Pendiente') AS carga_actual
    FROM usuarios u
    WHERE u.rol = 'armador' AND u.activo = 1 AND u.deleted_at IS NULL
";
if ($origen_id > 0) {
    $sql .= " AND u.id != ?";
}
$sql .= " ORDER BY carga_actual ASC, u.nombre ASC";

$stmt = $conexion->prepare($sql);
if ($origen_id > 0) {
    $stmt->bind_param('i', $origen_id);
}
$stmt->execute();
$res = $stmt->get_result();

$armadores = [];
while ($a = $res->fetch_assoc()) {
    $armadores[] = [
        'id'          => intval($a['id']),
        'nombre'      => $a['nombre'],
        'inicial'     => mb_strtoupper(mb_substr($a['nombre'], 0, 1)),
        'carga_actual' => intval($a['carga_actual']),
    ];
}
$stmt->close();
$conexion->close();

echo json_encode(['ok' => true, 'armadores' => $armadores]);
