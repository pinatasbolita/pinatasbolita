<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/includes/session_init.php';
if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    echo json_encode(['ok' => false, 'error' => 'Sesión no iniciada.']); exit;
}

require_once '/home/pinatasb/public_html/conexion.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    echo json_encode(['ok' => false, 'error' => 'Sin permisos.']); exit;
}

header('Content-Type: application/json; charset=utf-8');

$pedido_id = intval($_POST['pedido_id'] ?? 0);
if ($pedido_id <= 0) {
    echo json_encode(['ok' => false, 'error' => 'ID de pedido no válido.']); exit;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conexion->begin_transaction();

    // 1. Marcar todo lo pendiente como cancelado
    $stmt = $conexion->prepare("
        UPDATE pedido_detalle 
        SET cantidad_pendiente = 0, estatus = 'cancelado' 
        WHERE pedido_id = ? AND cantidad_pendiente > 0
    ");
    $stmt->bind_param("i", $pedido_id);
    $stmt->execute();
    $stmt->close();

    // 2. Actualizar el estado global del pedido a 'cancelado'
    $stmt_p = $conexion->prepare("
        UPDATE pedidos 
        SET estado = 'cancelado', total_pendientes = 0 
        WHERE id = ?
    ");
    $stmt_p->bind_param("i", $pedido_id);
    $stmt_p->execute();
    $stmt_p->close();

    $conexion->commit();
    
    echo json_encode(['ok' => true]);

} catch (Exception $e) {
    if (isset($conexion)) $conexion->rollback();
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}