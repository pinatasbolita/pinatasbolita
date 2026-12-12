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

$folio          = trim($_POST['folio'] ?? $_POST['folio_agregar'] ?? '');
$id_producto    = intval($_POST['producto_id'] ?? $_POST['producto_agregar'] ?? 0);
$cantidad_nueva = intval($_POST['cantidad'] ?? $_POST['cantidad_agregar'] ?? 0);

if (empty($folio) || $id_producto <= 0 || $cantidad_nueva <= 0) {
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

    // 2. Verificar producto y stock
    $stmt_prod = $conexion->prepare("SELECT nombre, cantidad_disponible FROM productos WHERE id = ? FOR UPDATE");
    $stmt_prod->bind_param("i", $id_producto);
    $stmt_prod->execute();
    $producto = $stmt_prod->get_result()->fetch_assoc();
    $stmt_prod->close();

    if (!$producto) {
        throw new Exception("Producto no encontrado.");
    }

    $stock_actual = intval($producto['cantidad_disponible']);
    $nombre_prod  = $producto['nombre'];

    if ($cantidad_nueva > $stock_actual) {
        throw new Exception("Stock insuficiente para '{$nombre_prod}'. Disponible: {$stock_actual}, solicitado: {$cantidad_nueva}.");
    }

    $precio_unitario = 300.00;
    $subtotal_nuevo  = $cantidad_nueva * $precio_unitario;

    // 3. Capturar estado anterior de la partida (si existe)
    $stmt_antes = $conexion->prepare("SELECT cantidad, precio_unitario, subtotal FROM ventas_detalle WHERE venta_id = ? AND producto_id = ?");
    $stmt_antes->bind_param("ii", $venta_id, $id_producto);
    $stmt_antes->execute();
    $partida_antes = $stmt_antes->get_result()->fetch_assoc();
    $stmt_antes->close();

    $accion_audit = $partida_antes ? 'UPDATE' : 'INSERT';

    // 4. Insertar o actualizar
    if ($partida_antes) {
        $stmt_upd_det = $conexion->prepare("
            UPDATE ventas_detalle
            SET cantidad = cantidad + ?, subtotal = subtotal + ?
            WHERE venta_id = ? AND producto_id = ?
        ");
        $stmt_upd_det->bind_param("idii", $cantidad_nueva, $subtotal_nuevo, $venta_id, $id_producto);
        $stmt_upd_det->execute();
        $stmt_upd_det->close();
    } else {
        $stmt_ins_det = $conexion->prepare("
            INSERT INTO ventas_detalle (venta_id, producto_id, cantidad, precio_unitario, subtotal)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt_ins_det->bind_param("iiddd", $venta_id, $id_producto, $cantidad_nueva, $precio_unitario, $subtotal_nuevo);
        $stmt_ins_det->execute();
        $stmt_ins_det->close();
    }

    // 5. Descontar stock
    $stmt_stock = $conexion->prepare("UPDATE productos SET cantidad_disponible = cantidad_disponible - ? WHERE id = ?");
    $stmt_stock->bind_param("ii", $cantidad_nueva, $id_producto);
    $stmt_stock->execute();
    $stmt_stock->close();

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
    if ($partida_antes) {
        $datos_antes = [
            'producto'        => $nombre_prod,
            'cantidad'        => intval($partida_antes['cantidad']),
            'precio_unitario' => floatval($partida_antes['precio_unitario']),
            'subtotal'        => floatval($partida_antes['subtotal']),
        ];
        $datos_despues = [
            'producto'        => $nombre_prod,
            'cantidad'        => intval($partida_antes['cantidad']) + $cantidad_nueva,
            'precio_unitario' => $precio_unitario,
            'subtotal'        => floatval($partida_antes['subtotal']) + $subtotal_nuevo,
        ];
    } else {
        $datos_antes = null;
        $datos_despues = [
            'producto'        => $nombre_prod,
            'cantidad'        => $cantidad_nueva,
            'precio_unitario' => $precio_unitario,
            'subtotal'        => $subtotal_nuevo,
        ];
    }

    $contexto = [
        'folio_venta'    => $folio,
        'accion_detalle' => $accion_audit,
        'producto_agregado' => $nombre_prod,
        'cantidad_agregada' => $cantidad_nueva,
    ];
    registrar_auditoria($conexion, 'ventas_detalle', $venta_id, $accion_audit, $datos_antes, $datos_despues + $contexto);

    $conexion->commit();
    $conexion->close();

    header("Location: " . $redir_base . $sep . "exito=producto_agregado");
    exit();

} catch (Exception $e) {
    $conexion->rollback();
    error_log('Error en agregar_producto_folio: ' . $e->getMessage());
    $conexion->close();

    header("Location: admin_inventario.php?error=" . urlencode($e->getMessage()));
    exit();
}
?>