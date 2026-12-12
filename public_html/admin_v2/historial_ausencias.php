<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

require_once __DIR__ . '/../conexion.php';

$rol = $_SESSION['admin_rol'] ?? '';
if (!in_array($rol, ['superadmin', 'admin'], true)) {
    http_response_code(403);
    echo json_encode(['error' => 'Sin permiso']);
    exit;
}

$empleado_id = intval($_GET['empleado_id'] ?? 0);
if ($empleado_id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'ID invalido']);
    exit;
}

$stmt = $conexion->prepare("
    SELECT id, tipo, fecha_inicio, fecha_fin, porcentaje_pago, motivo, created_at
    FROM empleado_ausencias
    WHERE empleado_id = ?
      AND deleted_at IS NULL
    ORDER BY fecha_inicio DESC
    LIMIT 60
");
$stmt->bind_param('i', $empleado_id);
$stmt->execute();
$res = $stmt->get_result();

$ausencias = [];
while ($a = $res->fetch_assoc()) {
    $ausencias[] = [
        'id'                  => intval($a['id']),
        'tipo'                => $a['tipo'],
        'fecha_inicio'        => $a['fecha_inicio'],
        'fecha_fin'           => $a['fecha_fin'],
        'fecha_inicio_fmt'    => date('d/m/Y', strtotime($a['fecha_inicio'])),
        'fecha_fin_fmt'       => date('d/m/Y', strtotime($a['fecha_fin'])),
        'porcentaje_pago'     => floatval($a['porcentaje_pago']),
        'porcentaje_pago_fmt' => number_format(floatval($a['porcentaje_pago']), 0),
        'motivo'              => $a['motivo'],
    ];
}
$stmt->close();
$conexion->close();

echo json_encode(['ok' => true, 'ausencias' => $ausencias]);
