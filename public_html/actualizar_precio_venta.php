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

$folio                 = trim($_POST['folio'] ?? '');
$nuevo_precio_unitario = floatval($_POST['nuevo_precio'] ?? 0);
$producto_id           = intval($_POST['producto_id'] ?? 0);

if (empty($folio) || $nuevo_precio_unitario < 0) {
    header("Location: " . $redir_base . $sep . "error=datos_incompletos");
    exit();
}

if ($nuevo_precio_unitario > 100000) {
    header("Location: " . $redir_base . $sep . "error=precio_fuera_de_rango");
    exit();
}

$conexion->begin_transaction();

try {
    // 1. Verificar folio
    $stmt_check = $conexion->prepare("SELECT id, precio_de_venta FROM ventas WHERE folio_venta = ? FOR UPDATE");
    $stmt_check->bind_param("s", $folio);
    $stmt_check->execute();
    $venta_row = $stmt_check->get_result()->fetch_assoc();
    $stmt_check->close();

    if (!$venta_row) {
        throw new Exception("Folio no encontrado.");
    }

    $venta_id         = intval($venta_row['id']);
    $precio_anterior  = floatval($venta_row['precio_de_venta']);

    // 2. Capturar precios antes
    $stmt_precios_antes = $conexion->prepare("SELECT producto_id, cantidad, precio_unitario, subtotal FROM ventas_detalle WHERE venta_id = ?");
    $stmt_precios_antes->bind_param("i", $venta_id);
    $stmt_precios_antes->execute();
    $res_precios = $stmt_precios_antes->get_result();
    $productos_antes = [];
    while ($p = $res_precios->fetch_assoc()) {
        $productos_antes[] = $p;
    }
    $stmt_precios_antes->close();

    // 3. Actualizar precio
    if ($producto_id > 0) {
        $stmt_det = $conexion->prepare("
            UPDATE ventas_detalle
            SET precio_unitario = ?, subtotal = cantidad * ?
            WHERE venta_id = ? AND producto_id = ?
        ");
        $stmt_det->bind_param("ddii", $nuevo_precio_unitario, $nuevo_precio_unitario, $venta_id, $producto_id);
    } else {
        $stmt_det = $conexion->prepare("
            UPDATE ventas_detalle
            SET precio_unitario = ?, subtotal = cantidad * ?
            WHERE venta_id = ?
        ");
        $stmt_det->bind_param("ddi", $nuevo_precio_unitario, $nuevo_precio_unitario, $venta_id);
    }
    $stmt_det->execute();
    $stmt_det->close();

    // 4. Recalcular totales
    $stmt_recalc = $conexion->prepare("
        UPDATE ventas v
        SET v.total_piezas = (SELECT COALESCE(SUM(cantidad), 0) FROM ventas_detalle WHERE venta_id = v.id),
            v.precio_de_venta = (SELECT COALESCE(SUM(subtotal), 0) FROM ventas_detalle WHERE venta_id = v.id)
        WHERE v.id = ?
    ");
    $stmt_recalc->bind_param("i", $venta_id);
    $stmt_recalc->execute();
    $stmt_recalc->close();

    // 5. Obtener el nuevo total
    $stmt_total = $conexion->prepare("SELECT precio_de_venta FROM ventas WHERE id = ?");
    $stmt_total->bind_param("i", $venta_id);
    $stmt_total->execute();
    $precio_nuevo_total = floatval($stmt_total->get_result()->fetch_assoc()['precio_de_venta'] ?? 0);
    $stmt_total->close();

    // 6. AUDITORÍA
    $datos_antes = [
        'precio_total_anterior'  => $precio_anterior,
        'num_productos'          => count($productos_antes),
    ];
    $datos_despues = [
        'nuevo_precio_unitario'  => $nuevo_precio_unitario,
        'precio_total_nuevo'     => $precio_nuevo_total,
        'num_productos'          => count($productos_antes),
    ];
    $contexto = [
        'folio_venta' => $folio,
    ];
    if ($producto_id > 0) {
        $contexto['producto_id'] = $producto_id;
    }
    registrar_auditoria($conexion, 'ventas', $venta_id, 'UPDATE', $datos_antes, $datos_despues + $contexto);

    $conexion->commit();
    $conexion->close();

    header("Location: " . $redir_base . $sep . "exito=precio_actualizado");
    exit();

} catch (Exception $e) {
    $conexion->rollback();
    error_log('Error en actualizar_precio_venta: ' . $e->getMessage());
    $conexion->close();

    header("Location: admin_inventario.php?error=" . urlencode($e->getMessage()));
    exit();
}
?>