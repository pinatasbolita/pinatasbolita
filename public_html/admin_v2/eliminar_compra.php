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

$rol = $_SESSION['admin_rol'] ?? '';
if (!in_array($rol, ['superadmin', 'admin'], true)) {
    http_response_code(403);
    echo json_encode(['error' => 'Sin permiso']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['error' => 'CSRF invalido']);
    exit;
}

$id = intval($_POST['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'ID invalido']);
    exit;
}

$conexion->begin_transaction();

try {
    // Leer compra original
    $stmt = $conexion->prepare("SELECT * FROM material_compras WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $orig = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$orig) {
        $conexion->rollback();
        http_response_code(404);
        echo json_encode(['error' => 'Compra no encontrada o ya eliminada']);
        exit;
    }

    $material_id = intval($orig['material_id']);
    $cantidad    = floatval($orig['cantidad']);

    // 1. Soft-delete
    $stmt = $conexion->prepare("UPDATE material_compras SET deleted_at = NOW() WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();

    // 2. Revertir cantidad del inventario (restar la cantidad que sumó esta compra)
    $stmt = $conexion->prepare("
        UPDATE inventario_materiales 
        SET cantidad_estimada = GREATEST(0, COALESCE(cantidad_estimada, 0) - ?)
        WHERE id = ?
    ");
    $stmt->bind_param('di', $cantidad, $material_id);
    $stmt->execute();
    $stmt->close();

    // 3. Auditoría
    registrar_auditoria($conexion, 'material_compras', $id, 'DELETE',
        [
            'material_id' => $material_id,
            'cantidad'    => $cantidad,
            'subtotal'    => floatval($orig['subtotal']),
            'proveedor'   => $orig['proveedor'],
        ],
        null
    );

    $conexion->commit();
    $conexion->close();

    echo json_encode([
        'ok' => true,
        'id' => $id,
        'material_id' => $material_id,
        'cantidad_revertida' => $cantidad,
    ]);
} catch (Exception $e) {
    $conexion->rollback();
    error_log('Error eliminar_compra: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error al eliminar']);
}
