<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true
    || ($_SESSION['admin_rol'] ?? '') !== 'superadmin') {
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
$es_ajax = (($_POST['ajax'] ?? '') === '1');
$redir_base = $volver_v2 ? '/admin_v2/?modulo=ventas' : '/admin_inventario.php';
$sep = $volver_v2 ? '&' : '?';

$folio_a_eliminar = trim($_POST['folio'] ?? '');

if (empty($folio_a_eliminar)) {
    header("Location: " . $redir_base . $sep . "error=folio_vacio");
    exit();
}

$usuario_id = intval($_SESSION['admin_id'] ?? 0);

$conexion->begin_transaction();

try {
    // 1. Leer datos de la venta
    $stmt_info = $conexion->prepare("
        SELECT v.id, v.folio_venta, v.cliente_id, v.pedido_id, v.total_piezas,
               v.precio_de_venta, v.fecha_venta, c.nombre_negocio
        FROM ventas v
        LEFT JOIN clientes c ON v.cliente_id = c.id
        WHERE v.folio_venta = ?
        FOR UPDATE
    ");
    $stmt_info->bind_param("s", $folio_a_eliminar);
    $stmt_info->execute();
    $venta = $stmt_info->get_result()->fetch_assoc();
    $stmt_info->close();

    if (!$venta) {
        throw new Exception("El folio no existe o ya fue eliminado.");
    }

    $venta_id             = intval($venta['id']);
    $pedido_id            = intval($venta['pedido_id'] ?? 0);
    $nombre_cliente_audit = $venta['nombre_negocio'] ?? 'Cliente Desconocido';

    // 1.2 Bloquear si el folio proviene de un pedido (debe usarse reversar_folio_pedido.php)
    if ($pedido_id > 0) {
        throw new Exception("Este folio pertenece al pedido #{$pedido_id}. Usa 'Reversar a pedido' para devolver el inventario y reabrir el pedido correctamente.");
    }

    // 1.5 Validar que no tenga pagos activos registrados
    $stmt_pagos = $conexion->prepare("
        SELECT COUNT(*) AS total
        FROM pagos_recibidos
        WHERE venta_id = ? AND deleted_at IS NULL
    ");
    $stmt_pagos->bind_param("i", $venta_id);
    $stmt_pagos->execute();
    $total_pagos = intval($stmt_pagos->get_result()->fetch_assoc()['total']);
    $stmt_pagos->close();

    if ($total_pagos > 0) {
        throw new Exception("No se puede eliminar el folio porque tiene {$total_pagos} pago(s) registrado(s). Elimina o reasigna los pagos primero.");
    }

    // 2. Devolver stock
    $stmt_det = $conexion->prepare("SELECT producto_id, cantidad FROM ventas_detalle WHERE venta_id = ?");
    $stmt_det->bind_param("i", $venta_id);
    $stmt_det->execute();
    $res_det = $stmt_det->get_result();

    $stmt_stock = $conexion->prepare("UPDATE productos SET cantidad_disponible = cantidad_disponible + ? WHERE id = ?");

    while ($det = $res_det->fetch_assoc()) {
        $p_id = intval($det['producto_id']);
        $cant = intval($det['cantidad']);
        $stmt_stock->bind_param("ii", $cant, $p_id);
        $stmt_stock->execute();
    }
    $stmt_stock->close();
    $stmt_det->close();

    // 3. Registrar en folios_borrados
    $stmt_audit = $conexion->prepare("
        INSERT INTO folios_borrados
            (folio_venta, cliente_id, usuario_id, nombre_cliente, total_piezas,
             precio_de_venta, fecha_venta, fecha_eliminacion, motivo)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), 'Eliminado por administración')
    ");
    $stmt_audit->bind_param(
        "siisids",
        $folio_a_eliminar,
        $venta['cliente_id'],
        $usuario_id,
        $nombre_cliente_audit,
        $venta['total_piezas'],
        $venta['precio_de_venta'],
        $venta['fecha_venta']
    );
    $stmt_audit->execute();
    $stmt_audit->close();

    // 4. AUDITORÍA
    $resumen_borrado = [
        'venta_id'        => $venta_id,
        'folio_venta'     => $folio_a_eliminar,
        'cliente_id'      => $venta['cliente_id'],
        'nombre_cliente'  => $nombre_cliente_audit,
        'total_piezas'    => $venta['total_piezas'],
        'precio_de_venta' => $venta['precio_de_venta'],
        'fecha_venta'     => $venta['fecha_venta'],
    ];
    registrar_auditoria($conexion, 'ventas', $venta_id, 'DELETE', $resumen_borrado, null);

    // 5. Borrar el detalle
    $stmt_del_det = $conexion->prepare("DELETE FROM ventas_detalle WHERE venta_id = ?");
    $stmt_del_det->bind_param("i", $venta_id);
    $stmt_del_det->execute();
    $stmt_del_det->close();

    // 6. Borrar la venta
    $stmt_del_venta = $conexion->prepare("DELETE FROM ventas WHERE folio_venta = ?");
    $stmt_del_venta->bind_param("s", $folio_a_eliminar);
    $stmt_del_venta->execute();
    $stmt_del_venta->close();

    $conexion->commit();
    $conexion->close();

    if ($es_ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true]);
        exit();
    }
    header("Location: " . $redir_base . $sep . "exito=folio_eliminado");
    exit();

} catch (Exception $e) {
    $conexion->rollback();
    error_log('Error en eliminar_folio: ' . $e->getMessage());
    $conexion->close();

    if ($es_ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        exit();
    }
    header("Location: " . $redir_base . $sep . "error=" . urlencode($e->getMessage()));
    exit();
}
?>
