<?php
if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/includes/session_init.php';
}
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'Método no permitido']);
    exit;
}

$rol_usuario = $_SESSION['admin_rol'] ?? $_SESSION['rol'] ?? '';
if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => 'Sin permiso']);
    exit;
}

$csrf = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => 'Token de seguridad inválido']);
    exit;
}

$accion     = trim($_POST['accion'] ?? '');
$usuario_id = intval($_POST['usuario_id'] ?? 0);
$fecha      = trim($_POST['fecha'] ?? '');
$motivo     = trim($_POST['motivo'] ?? 'No laborado');
$created_by = intval($_SESSION['admin_id'] ?? 0);

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
    echo json_encode(['ok' => false, 'msg' => 'Fecha inválida']);
    exit;
}

if ($accion === 'quitar') {
    $stmt = $conexion->prepare("DELETE FROM produccion_dias_no_laborados WHERE usuario_id = ? AND fecha = ?");
    $stmt->bind_param('is', $usuario_id, $fecha);
    $ok = $stmt->execute();
    echo json_encode(['ok' => $ok]);
    exit;
}

if ($motivo === '') $motivo = 'No laborado';
$motivo = mb_substr($motivo, 0, 100);

$stmt = $conexion->prepare("
    INSERT INTO produccion_dias_no_laborados (usuario_id, fecha, motivo, created_by)
    VALUES (?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE motivo = VALUES(motivo), created_by = VALUES(created_by)
");
$stmt->bind_param('issi', $usuario_id, $fecha, $motivo, $created_by);
if ($stmt->execute()) {
    echo json_encode(['ok' => true]);
} else {
    echo json_encode(['ok' => false, 'msg' => 'Error al guardar: ' . $stmt->error]);
}
