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

$rol_usuario = $_SESSION['admin_rol'] ?? '';
if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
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

$id = intval($_POST['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'ID inválido']);
    exit;
}

$stmt = $conexion->prepare("SELECT id, nombre_material, categoria_id FROM inventario_materiales WHERE id = ? AND deleted_at IS NULL");
$stmt->bind_param('i', $id);
$stmt->execute();
$mat = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$mat) {
    http_response_code(404);
    echo json_encode(['error' => 'Material no encontrado o ya eliminado']);
    exit;
}

// Verificar compras asociadas (para informar)
$stmt = $conexion->prepare("SELECT COUNT(*) AS n FROM material_compras WHERE material_id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$compras = intval($stmt->get_result()->fetch_assoc()['n']);
$stmt->close();

$conexion->begin_transaction();
try {
    $stmt = $conexion->prepare("UPDATE inventario_materiales SET deleted_at = NOW() WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();

    registrar_auditoria($conexion, 'inventario_materiales', $id, 'DELETE', $mat, null);

    $conexion->commit();
    $conexion->close();

    echo json_encode(['ok' => true, 'id' => $id, 'nombre' => $mat['nombre_material'], 'compras_historicas' => $compras]);
} catch (Exception $e) {
    $conexion->rollback();
    http_response_code(500);
    echo json_encode(['error' => 'Error al eliminar']);
}
