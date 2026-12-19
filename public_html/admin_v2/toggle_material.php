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

if ($id <= 0 || !in_array($campo, ['urgente', 'comprar', 'nivel_stock'], true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Parámetros inválidos']);
    exit;
}

// Datos actuales (para auditoría)
$stmt = $conexion->prepare("SELECT urgente, comprar, nivel_stock, nombre_material FROM inventario_materiales WHERE id = ? AND deleted_at IS NULL");
$stmt->bind_param('i', $id);
$stmt->execute();
$antes = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$antes) {
    http_response_code(404);
    echo json_encode(['error' => 'Material no encontrado']);
    exit;
}

if ($campo === 'nivel_stock') {
    $valor = trim((string)($_POST['valor'] ?? ''));
    if (!in_array($valor, ['optimo', 'medio', 'critico', 'agotado'], true)) {
        http_response_code(400);
        echo json_encode(['error' => 'Nivel de stock inválido']);
        exit;
    }
    $stmt = $conexion->prepare("UPDATE inventario_materiales SET nivel_stock = ? WHERE id = ?");
    $stmt->bind_param('si', $valor, $id);
    $stmt->execute();
    $stmt->close();
} else {
    $valor = intval($_POST['valor'] ?? 0) > 0 ? 1 : 0;
    $sql = "UPDATE inventario_materiales SET $campo = ? WHERE id = ?";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param('ii', $valor, $id);
    $stmt->execute();
    $stmt->close();
}

// Auditoría
$despues = [
    'urgente'     => (int)$antes['urgente'],
    'comprar'     => (int)$antes['comprar'],
    'nivel_stock' => $antes['nivel_stock'],
];
$despues[$campo] = $valor;
registrar_auditoria($conexion, 'inventario_materiales', $id, 'TOGGLE_' . strtoupper($campo), $antes, $despues);

$conexion->close();

echo json_encode(['ok' => true, 'id' => $id, 'campo' => $campo, 'valor' => $valor]);
