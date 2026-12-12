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
    echo json_encode(['ok' => false, 'msg' => 'Sin permiso para editar metas']);
    exit;
}

$csrf = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'msg' => 'Token de seguridad inválido']);
    exit;
}

$usuario_id    = intval($_POST['usuario_id'] ?? 0);
$semana_inicio = trim($_POST['semana_inicio'] ?? '');
$meta_piezas   = intval($_POST['meta_piezas'] ?? 200);
$nota          = trim($_POST['nota'] ?? '');
$updated_by    = intval($_SESSION['admin_id'] ?? 0);

if ($usuario_id <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $semana_inicio)) {
    echo json_encode(['ok' => false, 'msg' => 'Datos inválidos']);
    exit;
}

if ($meta_piezas < 20 || $meta_piezas > 500) {
    echo json_encode(['ok' => false, 'msg' => 'La meta debe estar entre 20 y 500 piezas']);
    exit;
}

$stmt = $conexion->prepare("
    INSERT INTO produccion_metas_semanales (usuario_id, semana_inicio, meta_piezas, nota, updated_by)
    VALUES (?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE meta_piezas = VALUES(meta_piezas), nota = VALUES(nota), updated_by = VALUES(updated_by)
");
if (!$stmt) {
    echo json_encode(['ok' => false, 'msg' => 'Error SQL: ' . $conexion->error]);
    exit;
}
$stmt->bind_param('isisi', $usuario_id, $semana_inicio, $meta_piezas, $nota, $updated_by);

if ($stmt->execute()) {
    echo json_encode(['ok' => true, 'meta_piezas' => $meta_piezas]);
} else {
    echo json_encode(['ok' => false, 'msg' => 'Error al guardar meta: ' . $stmt->error]);
}
