<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    echo json_encode(['ok' => false, 'error' => 'Sesión no iniciada.']);
    exit;
}

require_once '/home/pinatasb/public_html/conexion.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    echo json_encode(['ok' => false, 'error' => 'Sin permisos.']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

$pedido_id = intval($_POST['pedido_id'] ?? 0);
$accion = $_POST['accion'] ?? '';
$detalle_id = intval($_POST['detalle_id'] ?? 0);
$producto_id = intval($_POST['producto_id'] ?? 0);
$cantidad_nueva = intval($_POST['cantidad'] ?? 0);

// Variables de sesión para auditoría
$u_id = $_SESSION['admin_id'] ?? 0;
$u_nombre = $_SESSION['admin_nombre'] ?? 'Admin';
$u_ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

if ($pedido_id <= 0) {
    echo json_encode(['ok' => false, 'error' => 'ID de pedido no válido.']);
    exit;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conexion->begin_transaction();

    // Verificar pedido
    $stmt_p = $conexion->prepare("SELECT id, estado FROM pedidos WHERE id = ? FOR UPDATE");
    $stmt_p->bind_param("i", $pedido_id);
    $stmt_p->execute();
    $pedido = $stmt_p->get_result()->fetch_assoc();
    $stmt_p->close();

    if (!$pedido) throw new Exception("Pedido no encontrado.");
    if (in_array($pedido['estado'], ['completado', 'cancelado'])) {
        throw new Exception("No se puede modificar un pedido completado o cancelado.");
    }

    // ==========================================
    // ACCIÓN: ELIMINAR
    // ==========================================
    if ($accion === 'eliminar') {
        if ($detalle_id <= 0) throw new Exception("ID de detalle no válido.");
        
        // Obtener datos antes de borrar (para auditoría)
        $stmt_d = $conexion->prepare("SELECT producto_id, cantidad_pedida, cantidad_entregada, cantidad_pendiente FROM pedido_detalle WHERE id = ? AND pedido_id = ? FOR UPDATE");
        $stmt_d->bind_param("ii", $detalle_id, $pedido_id);
        $stmt_d->execute();
        $detalle = $stmt_d->get_result()->fetch_assoc();
        $stmt_d->close();

        if (!$detalle) throw new Exception("Producto no encontrado.");
        if ($detalle['cantidad_entregada'] > 0) throw new Exception("No se puede eliminar un producto que ya tiene entregas.");

        // Borrado físico
        $stmt_del = $conexion->prepare("DELETE FROM pedido_detalle WHERE id = ?");
        $stmt_del->bind_param("i", $detalle_id);
        $stmt_del->execute();
        $stmt_del->close();

        // Auditoría
        $datos_antes = json_encode($detalle);
        $datos_despues = 'Eliminado';
        $stmt_audit = $conexion->prepare("INSERT INTO audit_log (usuario_id, usuario_nombre, tabla, registro_id, accion, datos_antes, datos_despues, ip) VALUES (?, ?, 'pedido_detalle', ?, 'DELETE', ?, ?, ?)");
        $stmt_audit->bind_param("isssss", $u_id, $u_nombre, $detalle_id, $datos_antes, $datos_despues, $u_ip);
        $stmt_audit->execute();
        $stmt_audit->close();
    }

    // ==========================================
    // ACCIÓN: EDITAR CANTIDAD (Se mantiene)
    // ==========================================
    elseif ($accion === 'editar') {
        if ($detalle_id <= 0 || $cantidad_nueva <= 0) throw new Exception("Datos no válidos.");
        
        $stmt_d = $conexion->prepare("SELECT producto_id, cantidad_pedida, cantidad_entregada, cantidad_pendiente FROM pedido_detalle WHERE id = ? AND pedido_id = ? FOR UPDATE");
        $stmt_d->bind_param("ii", $detalle_id, $pedido_id);
        $stmt_d->execute();
        $detalle = $stmt_d->get_result()->fetch_assoc();
        $stmt_d->close();

        if (!$detalle) throw new Exception("Producto no encontrado.");
        if ($detalle['cantidad_entregada'] > 0) throw new Exception("No se puede editar un producto ya entregado.");
        
        $nueva_pendiente = $cantidad_nueva - $detalle['cantidad_entregada'];
        $stmt_upd = $conexion->prepare("UPDATE pedido_detalle SET cantidad_pedida = ?, cantidad_pendiente = ? WHERE id = ?");
        $stmt_upd->bind_param("iii", $cantidad_nueva, $nueva_pendiente, $detalle_id);
        $stmt_upd->execute();
        $stmt_upd->close();

        // Auditoría
        $datos_antes = json_encode($detalle);
        $datos_despues = json_encode(['cantidad_pedida' => $cantidad_nueva, 'cantidad_pendiente' => $nueva_pendiente]);
        $stmt_audit = $conexion->prepare("INSERT INTO audit_log (usuario_id, usuario_nombre, tabla, registro_id, accion, datos_antes, datos_despues, ip) VALUES (?, ?, 'pedido_detalle', ?, 'UPDATE', ?, ?, ?)");
        $u_id = $_SESSION['admin_id'] ?? 0; $u_nombre = $_SESSION['admin_nombre'] ?? 'Admin';
        $stmt_audit->bind_param("isssss", $u_id, $u_nombre, $detalle_id, $datos_antes, $datos_despues, $u_ip);
        $stmt_audit->execute();
        $stmt_audit->close();
    }

    // ==========================================
    // ACCIÓN: EDITAR PRODUCTO (Nueva)
    // ==========================================
    elseif ($accion === 'editar_producto') {
        if ($detalle_id <= 0 || $producto_id <= 0 || $cantidad_nueva <= 0) throw new Exception("Datos no válidos.");
        
        $stmt_d = $conexion->prepare("SELECT producto_id, cantidad_pedida, cantidad_entregada, cantidad_pendiente FROM pedido_detalle WHERE id = ? AND pedido_id = ? FOR UPDATE");
        $stmt_d->bind_param("ii", $detalle_id, $pedido_id);
        $stmt_d->execute();
        $detalle = $stmt_d->get_result()->fetch_assoc();
        $stmt_d->close();

        if (!$detalle) throw new Exception("Detalle no encontrado.");
        if ($detalle['cantidad_entregada'] > 0) throw new Exception("No se puede editar un producto ya entregado.");

        // Actualizamos el producto_id y las cantidades
        $nueva_pendiente = $cantidad_nueva - $detalle['cantidad_entregada'];
        $stmt_upd = $conexion->prepare("UPDATE pedido_detalle SET producto_id = ?, cantidad_pedida = ?, cantidad_pendiente = ? WHERE id = ?");
        $stmt_upd->bind_param("iiii", $producto_id, $cantidad_nueva, $nueva_pendiente, $detalle_id);
        $stmt_upd->execute();
        $stmt_upd->close();

        // Auditoría
        $datos_antes = json_encode($detalle);
        $datos_despues = json_encode(['producto_id' => $producto_id, 'cantidad_pedida' => $cantidad_nueva, 'cantidad_pendiente' => $nueva_pendiente]);
        $stmt_audit = $conexion->prepare("INSERT INTO audit_log (usuario_id, usuario_nombre, tabla, registro_id, accion, datos_antes, datos_despues, ip) VALUES (?, ?, 'pedido_detalle', ?, 'UPDATE', ?, ?, ?)");
        $u_id = $_SESSION['admin_id'] ?? 0; $u_nombre = $_SESSION['admin_nombre'] ?? 'Admin';
        $stmt_audit->bind_param("isssss", $u_id, $u_nombre, $detalle_id, $datos_antes, $datos_despues, $u_ip);
        $stmt_audit->execute();
        $stmt_audit->close();
    }
    // ==========================================
    // ACCIÓN: AGREGAR
    // ==========================================
    elseif ($accion === 'agregar') {
        if ($producto_id <= 0 || $cantidad_nueva <= 0) throw new Exception("Datos no válidos.");
        
        // Verificar si existe para sumar o insertar
        $stmt_d = $conexion->prepare("SELECT id, cantidad_pedida, cantidad_entregada FROM pedido_detalle WHERE pedido_id = ? AND producto_id = ? AND estatus != 'cancelado' FOR UPDATE");
        $stmt_d->bind_param("ii", $pedido_id, $producto_id);
        $stmt_d->execute();
        $existente = $stmt_d->get_result()->fetch_assoc();
        $stmt_d->close();

        if ($existente) {
            if ($existente['cantidad_entregada'] > 0) throw new Exception("No se puede modificar un producto ya entregado.");
            $nueva_cant = $existente['cantidad_pedida'] + $cantidad_nueva;
            $stmt_upd = $conexion->prepare("UPDATE pedido_detalle SET cantidad_pedida = ?, cantidad_pendiente = cantidad_pendiente + ? WHERE id = ?");
            $stmt_upd->bind_param("iii", $nueva_cant, $cantidad_nueva, $existente['id']);
            $stmt_upd->execute();
            $stmt_upd->close();
            $detalle_id_afectado = $existente['id'];
            $datos_despues = json_encode(['accion' => 'sumar', 'nueva_cantidad' => $nueva_cant]);
        } else {
            $stmt_ins = $conexion->prepare("INSERT INTO pedido_detalle (pedido_id, producto_id, cantidad_pedida, cantidad_entregada, cantidad_pendiente, estado_produccion) VALUES (?, ?, ?, 0, ?, 'sin_programar')");
            $stmt_ins->bind_param("iiii", $pedido_id, $producto_id, $cantidad_nueva, $cantidad_nueva);
            $stmt_ins->execute();
            $detalle_id_afectado = $conexion->insert_id;
            $stmt_ins->close();
            $datos_despues = json_encode(['accion' => 'insertar', 'producto_id' => $producto_id, 'cantidad' => $cantidad_nueva]);
        }

        // Auditoría
        $stmt_audit = $conexion->prepare("INSERT INTO audit_log (usuario_id, usuario_nombre, tabla, registro_id, accion, datos_antes, datos_despues, ip) VALUES (?, ?, 'pedido_detalle', ?, 'INSERT', NULL, ?, ?)");
        $stmt_audit->bind_param("issss", $u_id, $u_nombre, $detalle_id_afectado, $datos_despues, $u_ip);
        $stmt_audit->execute();
        $stmt_audit->close();
    }

    // ==========================================
    // RECALCULAR TOTALES DEL PEDIDO
    // ==========================================
    $conexion->query("
        UPDATE pedidos
        SET total_piezas = (SELECT COALESCE(SUM(cantidad_pedida),0) FROM pedido_detalle WHERE pedido_id = {$pedido_id} AND estatus != 'cancelado'),
            total_entregadas = (SELECT COALESCE(SUM(cantidad_entregada),0) FROM pedido_detalle WHERE pedido_id = {$pedido_id}),
            total_pendientes = (SELECT COALESCE(SUM(cantidad_pendiente),0) FROM pedido_detalle WHERE pedido_id = {$pedido_id})
        WHERE id = {$pedido_id}
    ");
    
    $conexion->query("
        UPDATE pedidos
        SET estado = CASE 
            WHEN total_pendientes = 0 AND total_entregadas > 0 THEN 'completado' 
            WHEN total_entregadas > 0 THEN 'parcial' 
            ELSE 'pendiente' 
        END
        WHERE id = {$pedido_id}
    ");

    $conexion->commit();
    echo json_encode(['ok' => true, 'mensaje' => 'Actualizado correctamente.']);

} catch (Exception $e) {
    if (isset($conexion)) $conexion->rollback();
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}