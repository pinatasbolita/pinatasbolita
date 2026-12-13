<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$modulo = 'inventario';
require_once __DIR__ . '/includes/guard.php';
header('Content-Type: application/json; charset=utf-8');

$id = (int)($_POST['id'] ?? 0);
if ($id === 0) {
    echo json_encode(['ok' => false, 'error' => 'ID de pedido no válido.']);
    exit;
}

try {
    $conexion->begin_transaction();

    // 1. Verificar que el pedido existe y obtener totales
    $stmt = $conexion->prepare("SELECT total_pendientes FROM pedidos WHERE id = ? AND estado IN ('pendiente', 'parcial')");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $pedido = $res->fetch_assoc();
    $stmt->close();

    if (!$pedido) {
        throw new Exception("Pedido no encontrado o ya completado.");
    }

    // 2. Marcar el pedido como completado y ajustar totales
    $stmt_upd = $conexion->prepare("UPDATE pedidos SET estado = 'completado', total_entregadas = total_entregadas + total_pendientes, total_pendientes = 0 WHERE id = ?");
    $stmt_upd->bind_param("i", $id);
    $stmt_upd->execute();
    $stmt_upd->close();

    // 3. Marcar el detalle como entregado
    $stmt_det = $conexion->prepare("UPDATE pedido_detalle SET cantidad_entregada = cantidad_entregada + cantidad_pendiente, cantidad_pendiente = 0, estado_produccion = 'terminado' WHERE pedido_id = ?");
    $stmt_det->bind_param("i", $id);
    $stmt_det->execute();
    $stmt_det->close();

    $conexion->commit();
    echo json_encode(['ok' => true]);

} catch (Exception $e) {
    $conexion->rollback();
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
