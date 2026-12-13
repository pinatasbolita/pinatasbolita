<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$modulo = 'ventas';
require_once __DIR__ . '/includes/guard.php';
header('Content-Type: application/json; charset=utf-8');

$cliente_id = (int)($_GET['cliente_id'] ?? 0);
if ($cliente_id === 0) {
    echo json_encode(['ok' => false, 'error' => 'Cliente no válido.']);
    exit;
}

try {
    $stmt = $conexion->prepare("
        SELECT id, folio_pedido, total_piezas, total_pendientes, estado, created_at
        FROM pedidos
        WHERE cliente_id = ? AND estado IN ('pendiente', 'parcial') AND deleted_at IS NULL
        ORDER BY created_at DESC
    ");
    $stmt->bind_param("i", $cliente_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $pedidos = [];
    while ($row = $res->fetch_assoc()) {
        $pedidos[] = $row;
    }
    $stmt->close();

    echo json_encode(['ok' => true, 'pedidos' => $pedidos]);

} catch (Exception $e) {
    echo json_encode(['ok' => false, 'error' => 'Error en BD: ' . $e->getMessage()]);
}
