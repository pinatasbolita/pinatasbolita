<?php
require_once __DIR__ . '/admin_v2/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true
    || ($_SESSION['admin_rol'] ?? '') !== 'superadmin') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Acceso denegado. Solo superadmin puede reversar folios.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Token CSRF inválido o expirado.']);
    exit();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once 'conexion.php';
require_once 'auditoria.php';

$folio = trim($_POST['folio'] ?? '');
if ($folio === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Folio vacío.']);
    exit();
}

$usuario_id = intval($_SESSION['admin_id'] ?? 0);
$conexion->begin_transaction();

try {
    // 1. Bloquear y leer la venta
    $stmt_v = $conexion->prepare("
        SELECT v.id, v.folio_venta, v.cliente_id, v.pedido_id, v.total_piezas,
               v.precio_de_venta, v.fecha_venta, c.nombre_negocio
        FROM ventas v
        LEFT JOIN clientes c ON v.cliente_id = c.id
        WHERE v.folio_venta = ?
        FOR UPDATE
    ");
    $stmt_v->bind_param("s", $folio);
    $stmt_v->execute();
    $venta = $stmt_v->get_result()->fetch_assoc();
    $stmt_v->close();

    if (!$venta) {
        throw new Exception('El folio no existe o ya fue eliminado.');
    }

    $venta_id  = intval($venta['id']);
    $pedido_id = intval($venta['pedido_id'] ?? 0);

    if ($pedido_id <= 0) {
        throw new Exception('Este folio no proviene de un pedido y no puede reversarse.');
    }

    // 2. Bloquear y verificar el pedido origen
    $stmt_p = $conexion->prepare("
        SELECT id, folio_pedido, estado
        FROM pedidos
        WHERE id = ? AND deleted_at IS NULL
        FOR UPDATE
    ");
    $stmt_p->bind_param("i", $pedido_id);
    $stmt_p->execute();
    $pedido = $stmt_p->get_result()->fetch_assoc();
    $stmt_p->close();

    if (!$pedido) {
        throw new Exception('No se encontró el pedido asociado a este folio.');
    }
    if ($pedido['estado'] === 'cancelado') {
        throw new Exception('No se puede reversar porque el pedido asociado está cancelado.');
    }

    $folio_pedido = $pedido['folio_pedido'] ?: ('#' . $pedido_id);

    // 3. Validar cero pagos activos
    $stmt_pag = $conexion->prepare("
        SELECT COUNT(*) AS total
        FROM pagos_recibidos
        WHERE venta_id = ? AND deleted_at IS NULL
    ");
    $stmt_pag->bind_param("i", $venta_id);
    $stmt_pag->execute();
    $total_pagos = intval($stmt_pag->get_result()->fetch_assoc()['total']);
    $stmt_pag->close();

    if ($total_pagos > 0) {
        throw new Exception("No se puede reversar: el folio tiene {$total_pagos} pago(s) registrado(s).");
    }

    // 4. Leer detalle de la venta, devolver stock y revertir pedido_detalle
    $stmt_det = $conexion->prepare("SELECT producto_id, cantidad FROM ventas_detalle WHERE venta_id = ?");
    $stmt_det->bind_param("i", $venta_id);
    $stmt_det->execute();
    $res_det = $stmt_det->get_result();

    $stmt_stock = $conexion->prepare("UPDATE productos SET cantidad_disponible = cantidad_disponible + ? WHERE id = ?");
    $stmt_pd_sel = $conexion->prepare("
        SELECT id, cantidad_entregada, cantidad_pendiente, estado_produccion
        FROM pedido_detalle
        WHERE pedido_id = ? AND producto_id = ? AND cantidad_entregada > 0
        ORDER BY id ASC
        FOR UPDATE
    ");
    $stmt_pd_upd = $conexion->prepare("
        UPDATE pedido_detalle
        SET cantidad_entregada = ?, cantidad_pendiente = ?, estatus = ?, updated_at = NOW()
        WHERE id = ?
    ");

    while ($det = $res_det->fetch_assoc()) {
        $prod_id = intval($det['producto_id']);
        $cant    = intval($det['cantidad']);

        // 4a. Devolver stock
        $stmt_stock->bind_param("ii", $cant, $prod_id);
        $stmt_stock->execute();

        // 4b. Revertir entrega en pedido_detalle (protegido contra negativos)
        $por_revertir = $cant;
        $stmt_pd_sel->bind_param("ii", $pedido_id, $prod_id);
        $stmt_pd_sel->execute();
        $res_pd = $stmt_pd_sel->get_result();

        while ($por_revertir > 0 && ($pd = $res_pd->fetch_assoc())) {
            $ent_actual = intval($pd['cantidad_entregada']);
            $pen_actual = intval($pd['cantidad_pendiente']);
            $quitar     = min($por_revertir, $ent_actual);

            $nueva_ent = $ent_actual - $quitar;
            $nueva_pen = $pen_actual + $quitar;

            if ($nueva_pen > 0) {
                $nuevo_estatus = ($pd['estado_produccion'] === 'en_produccion') ? 'produccion' : 'listo';
            } elseif ($nueva_ent > 0) {
                $nuevo_estatus = 'entregado';
            } else {
                $nuevo_estatus = 'cancelado';
            }

            $pd_id = intval($pd['id']);
            $stmt_pd_upd->bind_param("iisi", $nueva_ent, $nueva_pen, $nuevo_estatus, $pd_id);
            $stmt_pd_upd->execute();

            $por_revertir -= $quitar;
        }
    }
    $stmt_pd_upd->close();
    $stmt_pd_sel->close();
    $stmt_stock->close();
    $stmt_det->close();

    // 5. Recalcular totales y estado del pedido
    $stmt_tot = $conexion->prepare("
        SELECT COALESCE(SUM(cantidad_entregada), 0) AS tot_ent,
               COALESCE(SUM(cantidad_pendiente), 0) AS tot_pen
        FROM pedido_detalle
        WHERE pedido_id = ?
    ");
    $stmt_tot->bind_param("i", $pedido_id);
    $stmt_tot->execute();
    $tot = $stmt_tot->get_result()->fetch_assoc();
    $stmt_tot->close();

    $tot_ent = intval($tot['tot_ent']);
    $tot_pen = intval($tot['tot_pen']);

    if ($tot_pen <= 0 && $tot_ent > 0) {
        $nuevo_estado_pedido = 'completado';
    } elseif ($tot_ent > 0) {
        $nuevo_estado_pedido = 'parcial';
    } else {
        $nuevo_estado_pedido = 'pendiente';
    }

    $stmt_p_upd = $conexion->prepare("
        UPDATE pedidos
        SET total_entregadas = ?, total_pendientes = ?, estado = ?, updated_at = NOW()
        WHERE id = ?
    ");
    $stmt_p_upd->bind_param("iisi", $tot_ent, $tot_pen, $nuevo_estado_pedido, $pedido_id);
    $stmt_p_upd->execute();
    $stmt_p_upd->close();

    // 6. Respaldar en folios_borrados
    $nombre_cliente = $venta['nombre_negocio'] ?? 'Cliente Desconocido';
    $motivo = 'Reversado a pedido ' . $folio_pedido;

    $stmt_fb = $conexion->prepare("
        INSERT INTO folios_borrados
            (folio_venta, cliente_id, usuario_id, nombre_cliente, total_piezas,
             precio_de_venta, fecha_venta, fecha_eliminacion, motivo)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)
    ");
    $stmt_fb->bind_param(
        "siisidss",
        $folio,
        $venta['cliente_id'],
        $usuario_id,
        $nombre_cliente,
        $venta['total_piezas'],
        $venta['precio_de_venta'],
        $venta['fecha_venta'],
        $motivo
    );
    $stmt_fb->execute();
    $stmt_fb->close();

    // 7. Auditoría
    $resumen = [
        'accion_detalle'      => 'REVERSA_A_PEDIDO',
        'venta_id'            => $venta_id,
        'folio_venta'         => $folio,
        'pedido_id'           => $pedido_id,
        'folio_pedido'        => $folio_pedido,
        'nuevo_estado_pedido' => $nuevo_estado_pedido,
        'cliente_id'          => $venta['cliente_id'],
        'nombre_cliente'      => $nombre_cliente,
        'total_piezas'        => $venta['total_piezas'],
        'precio_de_venta'     => $venta['precio_de_venta'],
        'fecha_venta'         => $venta['fecha_venta'],
    ];
    registrar_auditoria($conexion, 'ventas', $venta_id, 'DELETE', $resumen, null);

    // 8. Retirar detalle y venta
    $stmt_dd = $conexion->prepare("DELETE FROM ventas_detalle WHERE venta_id = ?");
    $stmt_dd->bind_param("i", $venta_id);
    $stmt_dd->execute();
    $stmt_dd->close();

    $stmt_dv = $conexion->prepare("DELETE FROM ventas WHERE id = ?");
    $stmt_dv->bind_param("i", $venta_id);
    $stmt_dv->execute();
    $stmt_dv->close();

    $conexion->commit();
    $conexion->close();

    echo json_encode([
        'ok' => true,
        'mensaje' => "Folio {$folio} reversado al pedido {$folio_pedido}."
    ]);
} catch (Exception $e) {
    $conexion->rollback();
    error_log('Error en reversar_folio_pedido: ' . $e->getMessage());
    $conexion->close();
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
