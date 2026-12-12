<?php
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../auditoria.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if (!in_array($rol_usuario, ['superadmin', 'admin', 'inventario', 'armador'], true)) {
    http_response_code(403);
    echo json_encode(['error' => 'Sin permiso']);
    exit;
}

// CSRF
if (!isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['error' => 'CSRF invalido']);
    exit;
}

$id    = intval($_POST['id'] ?? 0);
$campo = $_POST['campo'] ?? '';
$valor = intval($_POST['valor'] ?? 0);

if ($id <= 0 || !in_array($campo, ['urgente', 'comprar'], true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Parámetros inválidos']);
    exit;
}

$valor = $valor > 0 ? 1 : 0;

// Datos actuales (para auditoría)
$stmt = $conexion->prepare("SELECT urgente, comprar, nombre_material FROM inventario_materiales WHERE id = ? AND deleted_at IS NULL");
$stmt->bind_param('i', $id);
$stmt->execute();
$antes = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$antes) {
    http_response_code(404);
    echo json_encode(['error' => 'Material no encontrado']);
    exit;
}

// Update
$sql = "UPDATE inventario_materiales SET $campo = ? WHERE id = ?";
$stmt = $conexion->prepare($sql);
$stmt->bind_param('ii', $valor, $id);
$stmt->execute();
$stmt->close();

// Auditoría
$despues = ['urgente' => (int)$antes['urgente'], 'comprar' => (int)$antes['comprar']];
$despues[$campo] = $valor;
registrar_auditoria($conexion, 'inventario_materiales', $id, 'TOGGLE_' . strtoupper($campo), $antes, $despues);

$conexion->close();

echo json_encode(['ok' => true, 'id' => $id, 'campo' => $campo, 'valor' => $valor]);
