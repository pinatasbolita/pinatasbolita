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
if ($rol !== 'superadmin') {
    http_response_code(403);
    echo json_encode(['error' => 'Solo superadmin']);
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
    // Verificar que existe
    $stmt = $conexion->prepare("SELECT * FROM empleado_pagos WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $orig = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$orig) {
        $conexion->rollback();
        http_response_code(404);
        echo json_encode(['error' => 'Pago no encontrado o ya eliminado']);
        exit;
    }

    // Soft-delete
    $stmt = $conexion->prepare("UPDATE empleado_pagos SET deleted_at = NOW() WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();

    // Auditoria
    registrar_auditoria($conexion, 'empleado_pagos', $id, 'DELETE',
        [
            'empleado_id' => intval($orig['empleado_id']),
            'semana'      => $orig['semana_inicio'] . ' → ' . $orig['semana_fin'],
            'monto_neto'  => floatval($orig['monto_neto']),
            'fecha_pago'  => $orig['fecha_pago'],
        ],
        null
    );

    $conexion->commit();
    $conexion->close();

    echo json_encode(['ok' => true, 'id' => $id]);
} catch (Exception $e) {
    $conexion->rollback();
    error_log('Error eliminar_pago: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error al eliminar']);
}
