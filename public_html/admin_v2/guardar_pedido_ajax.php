<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$modulo = 'inventario';
require_once __DIR__ . '/includes/guard.php';
header('Content-Type: application/json; charset=utf-8');

// Recibir datos del JS
$cliente_id = (int)($_POST['cliente_id'] ?? 0);
$notas = $_POST['notas'] ?? '';
$productos_json = $_POST['productos'] ?? '[]';
$productos = json_decode($productos_json, true);

if ($cliente_id === 0) {
    echo json_encode(['ok' => false, 'error' => 'Cliente no válido.']);
    exit;
}
if (empty($productos)) {
    echo json_encode(['ok' => false, 'error' => 'No hay productos en el pedido.']);
    exit;
}

try {
    $conexion->begin_transaction();

    // 1. Generar folio de prueba y calcular totales
    $folio = 'PED-' . date('YmdHis');
    $total_piezas = 0;
    foreach ($productos as $p) {
        $total_piezas += (int)$p['cantidad'];
    }

    // 2. Insertar cabecera en la tabla pedidos
    // Nota: estado = 'pendiente', origen = 'wa_texto'
    $stmt = $conexion->prepare("
        INSERT INTO pedidos (folio_pedido, cliente_id, origen, estado, total_piezas, total_entregadas, total_pendientes, notas) 
        VALUES (?, ?, 'wa_texto', 'pendiente', ?, 0, ?, ?)
    ");
    $stmt->bind_param("siiis", $folio, $cliente_id, $total_piezas, $total_piezas, $notas);
    $stmt->execute();
    $pedido_id = $conexion->insert_id;
    $stmt->close();

    // 3. Insertar el detalle en pedido_detalle
    $stmt_det = $conexion->prepare("
        INSERT INTO pedido_detalle (pedido_id, producto_id, cantidad_pedida, cantidad_entregada, cantidad_pendiente, estado_produccion) 
        VALUES (?, ?, ?, 0, ?, 'sin_programar')
    ");
    
    foreach ($productos as $p) {
        $prod_id = (int)$p['producto_id'];
        $cant = (int)$p['cantidad'];
        $stmt_det->bind_param("iiii", $pedido_id, $prod_id, $cant, $cant);
        $stmt_det->execute();
    }
    $stmt_det->close();

    $conexion->commit();

    echo json_encode(['ok' => true, 'pedido_id' => $pedido_id, 'folio' => $folio]);

} catch (Exception $e) {
    $conexion->rollback();
    echo json_encode(['ok' => false, 'error' => 'Error en BD: ' . $e->getMessage()]);
}
?>
