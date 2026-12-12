<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: login_admin.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    die('Token CSRF inválido o expirado.');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once 'conexion.php';
require_once 'auditoria.php';

// admin_v2 puede pedir volver al nuevo panel
$volver_v2 = (($_POST['volver'] ?? '') === 'admin_v2');
$redir_base = $volver_v2 ? '/admin_v2/?modulo=ventas' : '/admin_inventario.php';
$sep = $volver_v2 ? '&' : '?';

$folio          = trim($_POST['folio_modificar'] ?? '');
$id_producto    = intval($_POST['producto_modificar'] ?? 0);
$nueva_cantidad = intval($_POST['nueva_cantidad'] ?? -1);

if (empty($folio) || $id_producto <= 0 || $nueva_cantidad < 0) {
    header("Location: " . $redir_base . $sep . "error=datos_incompletos");
    exit();
}

$conexion->begin_transaction();

try {
    // 1. Verificar folio
    $stmt_folio = $conexion->prepare("SELECT id FROM ventas WHERE folio_venta = ? FOR UPDATE");
    $stmt_folio->bind_param("s", $folio);
    $stmt_folio->execute();
    $venta_row = $stmt_folio->get_result()->fetch_assoc();
    $stmt_folio->close();

    if (!$venta_row) {
        throw new Exception("Folio no encontrado.");
    }

    $venta_id = intval($venta_row['id']);

    // 2. Leer partida actual
    $stmt_detalle = $conexion->prepare("
        SELECT cantidad, precio_unitario
        FROM ventas_detalle
        WHERE venta_id = ? AND producto_id = ?
        LIMIT 1
        FOR UPDATE
    ");
    $stmt_detalle->bind_param("ii", $venta_id, $id_producto);
    $stmt_detalle->execute();
    $item = $stmt_detalle->get_result()->fetch_assoc();
    $stmt_detalle->close();

    if (!$item) {
        throw new Exception("El producto no existe en este folio.");
    }

    $cantidad_actual = intval($item['cantidad']);
    $precio_unitario = floatval($item['precio_unitario']);
    $diferencia      = $nueva_cantidad - $cantidad_actual;

    if ($diferencia === 0) {
        $conexion->rollback();
        $conexion->close();
        header("Location: " . $redir_base);
        exit();
    }

    // 3. Nombre del producto (para auditoría)
    $stmt_nom = $conexion->prepare("SELECT nombre FROM productos WHERE id = ?");
    $stmt_nom->bind_param("i", $id_producto);
    $stmt_nom->execute();
    $nombre_prod = $stmt_nom->get_result()->fetch_assoc()['nombre'] ?? 'Desconocido';
    $stmt_nom->close();

    // 4. Ajustar stock
    if ($diferencia > 0) {
        $stmt_prod = $conexion->prepare("SELECT nombre, cantidad_disponible FROM productos WHERE id = ? FOR UPDATE");
        $stmt_prod->bind_param("i", $id_producto);
        $stmt_prod->execute();
        $prod = $stmt_prod->get_result()->fetch_assoc();
        $stmt_prod->close();

        if (!$prod) {
            throw new Exception("Producto no encontrado.");
        }

        $stock_actual = intval($prod['cantidad_disponible']);

        if ($stock_actual < $diferencia) {
            throw new Exception("Stock insuficiente para '{$nombre_prod}'. Disponible: {$stock_actual}, necesitas: {$diferencia}.");
        }

        $stmt_stock = $conexion->prepare("UPDATE productos SET cantidad_disponible = cantidad_disponible - ? WHERE id = ?");
        $stmt_stock->bind_param("ii", $diferencia, $id_producto);
        $stmt_stock->execute();
        $stmt_stock->close();
    } else {
        $devolver = abs($diferencia);
        $stmt_stock = $conexion->prepare("UPDATE productos SET cantidad_disponible = cantidad_disponible + ? WHERE id = ?");
        $stmt_stock->bind_param("ii", $devolver, $id_producto);
        $stmt_stock->execute();
        $stmt_stock->close();
    }

    // 5. Actualizar o eliminar partida
    $accion_audit = 'UPDATE';

    if ($nueva_cantidad === 0) {
        $stmt_del = $conexion->prepare("DELETE FROM ventas_detalle WHERE venta_id = ? AND producto_id = ?");
        $stmt_del->bind_param("ii", $venta_id, $id_producto);
        $stmt_del->execute();
        $stmt_del->close();
        $accion_audit = 'DELETE';
    } else {
        $nuevo_subtotal = $nueva_cantidad * $precio_unitario;
        $stmt_upd = $conexion->prepare("
            UPDATE ventas_detalle
            SET cantidad = ?, subtotal = ?
            WHERE venta_id = ? AND producto_id = ?
        ");
        $stmt_upd->bind_param("idii", $nueva_cantidad, $nuevo_subtotal, $venta_id, $id_producto);
        $stmt_upd->execute();
        $stmt_upd->close();
    }

    // 6. Recalcular totales
    $stmt_recalc = $conexion->prepare("
        UPDATE ventas v
        SET v.total_piezas = (SELECT COALESCE(SUM(cantidad), 0) FROM ventas_detalle WHERE venta_id = v.id),
            v.precio_de_venta = (SELECT COALESCE(SUM(subtotal), 0) FROM ventas_detalle WHERE venta_id = v.id)
        WHERE v.id = ?
    ");
    $stmt_recalc->bind_param("i", $venta_id);
    $stmt_recalc->execute();
    $stmt_recalc->close();

    // 7. AUDITORÍA
    $datos_antes = [
        'producto'        => $nombre_prod,
        'cantidad'        => $cantidad_actual,
        'precio_unitario' => $precio_unitario,
        'subtotal'        => $cantidad_actual * $precio_unitario,
    ];
    if ($nueva_cantidad === 0) {
        $datos_despues = ['accion_detalle' => 'Producto eliminado del folio'];
    } else {
        $datos_despues = [
            'producto'        => $nombre_prod,
            'cantidad'        => $nueva_cantidad,
            'precio_unitario' => $precio_unitario,
            'subtotal'        => $nueva_cantidad * $precio_unitario,
        ];
    }

    $contexto = [
        'folio_venta'   => $folio,
        'diferencia'    => $diferencia,
    ];
    registrar_auditoria($conexion, 'ventas_detalle', $venta_id, $accion_audit, $datos_antes, $datos_despues + $contexto);

    $conexion->commit();
    $conexion->close();

    header("Location: " . $redir_base . $sep . "exito=producto_modificado");
    exit();

} catch (Exception $e) {
    $conexion->rollback();
    error_log('Error en modificar_producto_folio: ' . $e->getMessage());
    $conexion->close();

    header("Location: admin_inventario.php?error=" . urlencode($e->getMessage()));
    exit();
}
?>