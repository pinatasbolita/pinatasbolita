<?php
// Activar errores para desarrollo
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/includes/session_init.php';

// 1. Validación manual de sesión
if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    echo json_encode(['ok' => false, 'error' => 'Sesión no iniciada.']);
    exit;
}

// 2. Conectar a la BD
require_once '/home/pinatasb/public_html/conexion.php';

// 3. Validar el rol
$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    echo json_encode(['ok' => false, 'error' => 'Sin permisos.']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

$pedido_id = intval($_POST['pedido_id'] ?? 0);
if ($pedido_id <= 0) {
    echo json_encode(['ok' => false, 'error' => 'ID de pedido no válido.']);
    exit;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    // 1. Obtener datos del pedido y cliente
    $stmt_p = $conexion->prepare("SELECT cliente_id, folio_pedido FROM pedidos WHERE id = ? AND estado IN ('pendiente', 'parcial')");
    $stmt_p->bind_param("i", $pedido_id);
    $stmt_p->execute();
    $pedido = $stmt_p->get_result()->fetch_assoc();
    $stmt_p->close();

    if (!$pedido) {
        throw new Exception("Pedido no encontrado o ya procesado.");
    }

    $cliente_id = intval($pedido['cliente_id']);

    // 2. Obtener productos a vender (con stock disponible)
    $stmt_det = $conexion->prepare("
        SELECT pd.producto_id, pd.cantidad_pendiente, p.cantidad_disponible, p.precio, p.nombre
        FROM pedido_detalle pd
        JOIN productos p ON pd.producto_id = p.id
        WHERE pd.pedido_id = ? AND pd.cantidad_pendiente > 0
    ");
    $stmt_det->bind_param("i", $pedido_id);
    $stmt_det->execute();
    $res_det = $stmt_det->get_result();
    
    $detalles_a_insertar = [];
    $total_piezas = 0;
    $total_precio = 0.00;

    while ($d = $res_det->fetch_assoc()) {
        $cantidad_a_vender = min($d['cantidad_pendiente'], $d['cantidad_disponible']);
        
        if ($cantidad_a_vender > 0) {
            $subtotal = $cantidad_a_vender * $d['precio'];
            $detalles_a_insertar[] = [
                'producto_id' => $d['producto_id'],
                'cantidad' => $cantidad_a_vender,
                'precio_unitario' => $d['precio'],
                'subtotal' => $subtotal
            ];
            $total_piezas += $cantidad_a_vender;
            $total_precio += $subtotal;
        }
    }
    $stmt_det->close();

    if (empty($detalles_a_insertar)) {
        throw new Exception("No hay productos con stock suficiente para procesar una venta.");
    }

    // 3. Iniciar Transacción
    $conexion->begin_transaction();

    $folio_venta = 'PB-' . date('YmdHis');
    
    // Insertar cabecera de venta
    $stmt_venta = $conexion->prepare("
        INSERT INTO ventas (folio_venta, cliente_id, pedido_id, total_piezas, precio_de_venta, fecha_venta)
        VALUES (?, ?, ?, ?, ?, NOW())
    ");
    $stmt_venta->bind_param("siiid", $folio_venta, $cliente_id, $pedido_id, $total_piezas, $total_precio);
    $stmt_venta->execute();
    $venta_id = $conexion->insert_id;
    $stmt_venta->close();

    // Preparar statements para detalle y stock
    $stmt_detalle = $conexion->prepare("INSERT INTO ventas_detalle (venta_id, producto_id, cantidad, precio_unitario, subtotal) VALUES (?, ?, ?, ?, ?)");
    $stmt_stock = $conexion->prepare("UPDATE productos SET cantidad_disponible = cantidad_disponible - ? WHERE id = ?");

    foreach ($detalles_a_insertar as $item) {
        $stmt_detalle->bind_param("iiidd", $venta_id, $item['producto_id'], $item['cantidad'], $item['precio_unitario'], $item['subtotal']);
        $stmt_detalle->execute();
        $stmt_stock->bind_param("ii", $item['cantidad'], $item['producto_id']);
        $stmt_stock->execute();
    }
    $stmt_detalle->close();
    $stmt_stock->close();

    // 4. Actualizar Pedido
    $stmt_upd_det = $conexion->prepare("
        UPDATE pedido_detalle
        SET cantidad_entregada = cantidad_entregada + ?,
            cantidad_pendiente = GREATEST(cantidad_pendiente - ?, 0),
            estado_produccion  = CASE WHEN GREATEST(cantidad_pendiente - ?, 0) = 0 THEN 'terminado' ELSE estado_produccion END
        WHERE pedido_id = ? AND producto_id = ?
    ");
    foreach ($detalles_a_insertar as $item) {
        $stmt_upd_det->bind_param("iiiii", $item['cantidad'], $item['cantidad'], $item['cantidad'], $pedido_id, $item['producto_id']);
        $stmt_upd_det->execute();
    }
    $stmt_upd_det->close();

    // Recalcular totales y estado
    $conexion->query("
        UPDATE pedidos
        SET total_entregadas = (SELECT COALESCE(SUM(cantidad_entregada),0) FROM pedido_detalle WHERE pedido_id = {$pedido_id}),
            total_pendientes = (SELECT COALESCE(SUM(cantidad_pendiente),0) FROM pedido_detalle WHERE pedido_id = {$pedido_id})
        WHERE id = {$pedido_id}
    ");

    $conexion->query("
        UPDATE pedidos
        SET estado = CASE WHEN total_pendientes = 0 THEN 'completado' WHEN total_entregadas > 0 THEN 'parcial' ELSE 'pendiente' END
        WHERE id = {$pedido_id}
    ");

    // Registrar folio de venta en las notas del pedido
    $pzas_entregadas_hoy = 0;
    foreach ($detalles_a_insertar as $it_nota) {
        $pzas_entregadas_hoy += (int)$it_nota['cantidad'];
    }
    $res_est = $conexion->query("SELECT estado FROM pedidos WHERE id = {$pedido_id} LIMIT 1");
    $row_est = $res_est ? $res_est->fetch_assoc() : null;
    $etiqueta_ent = (($row_est['estado'] ?? '') === 'completado') ? 'ENTREGA COMPLETA' : 'ENTREGA PARCIAL';
    $linea_nota = "[{$etiqueta_ent} → Venta {$folio_venta} | {$pzas_entregadas_hoy} pzas | " . date('d/m/Y H:i') . "]";
    $stmt_nota = $conexion->prepare("
        UPDATE pedidos
        SET notas = CONCAT_WS('\n', NULLIF(TRIM(COALESCE(notas, '')), ''), ?)
        WHERE id = ?
    ");
    $stmt_nota->bind_param("si", $linea_nota, $pedido_id);
    $stmt_nota->execute();
    $stmt_nota->close();

    $conexion->commit();
    
    echo json_encode(['ok' => true, 'folio' => $folio_venta, 'venta_id' => $venta_id]);

} catch (Exception $e) {
    if (isset($conexion)) {
        $conexion->rollback();
    }
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}