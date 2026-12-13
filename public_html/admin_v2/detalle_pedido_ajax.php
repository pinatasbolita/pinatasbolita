<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$modulo = 'inventario';
require_once __DIR__ . '/includes/guard.php';
header('Content-Type: application/json; charset=utf-8');

$id = (int)($_GET['id'] ?? 0);
if ($id === 0) {
    echo json_encode(['ok' => false, 'error' => 'ID de pedido no válido.']);
    exit;
}

try {
    // 1. Obtener datos del pedido y el cliente
    $stmt = $conexion->prepare("
        SELECT p.folio_pedido, p.estado, c.nombre_negocio AS cliente
        FROM pedidos p
        LEFT JOIN clientes c ON p.cliente_id = c.id
        WHERE p.id = ?
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $res_pedido = $stmt->get_result();
    $pedido = $res_pedido->fetch_assoc();
    $stmt->close();

    if (!$pedido) {
        echo json_encode(['ok' => false, 'error' => 'Pedido no encontrado.']);
        exit;
    }

    // 2. Obtener el detalle de productos
    $stmt_det = $conexion->prepare("
        SELECT pd.*, pr.nombre AS nombre_producto, pr.cantidad_disponible AS stock_actual
        FROM pedido_detalle pd
        LEFT JOIN productos pr ON pd.producto_id = pr.id
        WHERE pd.pedido_id = ? ORDER BY pr.nombre ASC
    ");
    $stmt_det->bind_param("i", $id);
    $stmt_det->execute();
    $res_det = $stmt_det->get_result();
    $detalle = [];
    while ($row = $res_det->fetch_assoc()) {
        $detalle[] = $row;
    }
    $stmt_det->close();

    // 3. Para cada producto con faltante, verificar si ya está en producción
    foreach ($detalle as &$d) {
        if ($d['cantidad_pendiente'] > 0) {
            $prod_id = (int)$d['producto_id'];
            // Buscar tarea activa en produccion_asignaciones (no completada, no eliminada)
            $stmt_prod = $conexion->prepare("
                SELECT pa.id, pa.cantidad, pa.estatus, u.nombre AS armador
                FROM produccion_asignaciones pa
                LEFT JOIN usuarios u ON pa.usuario_id = u.id
                WHERE pa.producto_id = ? 
                  AND pa.estatus IN ('Pendiente', 'En Proceso')
                  AND pa.deleted_at IS NULL
                LIMIT 1
            ");
            $stmt_prod->bind_param("i", $prod_id);
            $stmt_prod->execute();
            $res_prod = $stmt_prod->get_result();
            if ($fila_prod = $res_prod->fetch_assoc()) {
                $d['en_produccion'] = true;
                $d['armador'] = $fila_prod['armador'];
                $d['estatus_produccion'] = $fila_prod['estatus'];
                $d['cantidad_produccion'] = $fila_prod['cantidad'];
            } else {
                $d['en_produccion'] = false;
            }
            $stmt_prod->close();
        } else {
            $d['en_produccion'] = false; // No hay pendiente, no necesita producción
        }
    }
    unset($d); // romper la referencia

    echo json_encode(['ok' => true, 'pedido' => $pedido, 'detalle' => $detalle]);

} catch (Exception $e) {
    echo json_encode(['ok' => false, 'error' => 'Error en BD: ' . $e->getMessage()]);
}
