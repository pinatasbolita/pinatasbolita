<?php
$modulo = 'pedidos';
require_once __DIR__ . '/includes/guard.php';

if (empty($_SESSION['csrf_pedidos'])) {
    $_SESSION['csrf_pedidos'] = bin2hex(random_bytes(32));
}

$accion = $_REQUEST['accion'] ?? '';

// ─── GET: Obtener detalle de un pedido (JSON para modal) ────
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $accion === 'detalle') {
    header('Content-Type: application/json; charset=utf-8');
    $pedido_id = intval($_GET['id'] ?? 0);
    if ($pedido_id <= 0) {
        echo json_encode(['ok' => false, 'error' => 'ID inválido']);
        exit();
    }

    $stmt = $conexion->prepare("
        SELECT p.id, p.folio_pedido, p.fecha_pedido, p.origen, p.estado,
               p.total_piezas, p.total_entregadas, p.total_pendientes, p.notas,
               c.nombre_negocio, c.contacto
        FROM pedidos p
        LEFT JOIN clientes c ON p.cliente_id = c.id
        WHERE p.id = ? AND p.deleted_at IS NULL
        LIMIT 1
    ");
    $stmt->bind_param("i", $pedido_id);
    $stmt->execute();
    $pedido = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$pedido) {
        echo json_encode(['ok' => false, 'error' => 'Pedido no encontrado']);
        exit();
    }

    $stmt_d = $conexion->prepare("
        SELECT pd.id, pd.producto_id, pd.cantidad_pedida, pd.cantidad_entregada,
               pd.cantidad_pendiente, pd.cantidad_cancelada, pd.estado_produccion,
               pd.estatus, pd.precio_unitario,
               pr.nombre AS producto_nombre, pr.codigo_interno, pr.cantidad_disponible
        FROM pedido_detalle pd
        JOIN productos pr ON pd.producto_id = pr.id
        WHERE pd.pedido_id = ?
        ORDER BY pr.nombre ASC
    ");
    $stmt_d->bind_param("i", $pedido_id);
    $stmt_d->execute();
    $res_d = $stmt_d->get_result();
    $items = [];
    while ($row = $res_d->fetch_assoc()) {
        $items[] = $row;
    }
    $stmt_d->close();

    echo json_encode(['ok' => true, 'pedido' => $pedido, 'items' => $items]);
    exit();
}

// ─── Validar POST y CSRF para cualquier escritura ───────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php?modulo=pedidos');
    exit();
}

$csrf = $_POST['csrf_token'] ?? '';
if (empty($csrf) || !hash_equals($_SESSION['csrf_pedidos'], $csrf)) {
    if ($accion === 'estado_produccion') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Token CSRF inválido']);
        exit();
    }
    header('Location: index.php?modulo=pedidos&error=csrf');
    exit();
}

// ─── POST: Crear nuevo pedido ───────────────────────────────
if ($accion === 'crear_pedido') {
    $cliente_id = intval($_POST['cliente_id'] ?? 0);
    $origen     = $_POST['origen'] ?? 'manual';
    $notas      = trim($_POST['notas'] ?? '');
    $prod_ids   = $_POST['producto_id'] ?? [];
    $cantidades = $_POST['cantidad'] ?? [];
    $precios    = $_POST['precio_unitario'] ?? [];

    $origenes_validos = ['wa_texto', 'wa_imagen', 'web', 'manual'];
    if (!in_array($origen, $origenes_validos, true)) {
        $origen = 'manual';
    }

    if ($cliente_id <= 0 || !is_array($prod_ids) || empty($prod_ids)) {
        header('Location: index.php?modulo=pedidos&error=datos_incompletos');
        exit();
    }

    // Agrupar productos repetidos
    $partidas = [];
    foreach ($prod_ids as $idx => $pid_raw) {
        $pid  = intval($pid_raw);
        $cant = intval($cantidades[$idx] ?? 0);
        $prec = floatval($precios[$idx] ?? 300);
        if ($pid <= 0 || $cant <= 0) continue;
        if (isset($partidas[$pid])) {
            $partidas[$pid]['cantidad'] += $cant;
        } else {
            $partidas[$pid] = ['cantidad' => $cant, 'precio' => $prec];
        }
    }

    if (empty($partidas)) {
        header('Location: index.php?modulo=pedidos&error=sin_productos');
        exit();
    }

    $total_piezas = 0;
    foreach ($partidas as $p) {
        $total_piezas += $p['cantidad'];
    }

    $folio = 'PED-' . date('YmdHis');

    $conexion->begin_transaction();
    try {
        $stmt = $conexion->prepare("
            INSERT INTO pedidos (folio_pedido, cliente_id, origen, estado, total_piezas, total_entregadas, total_pendientes, notas)
            VALUES (?, ?, ?, 'pendiente', ?, 0, ?, ?)
        ");
        $stmt->bind_param("sisiis", $folio, $cliente_id, $origen, $total_piezas, $total_piezas, $notas);
        if (!$stmt->execute()) {
            throw new Exception($stmt->error);
        }
        $pedido_id = $conexion->insert_id;
        $stmt->close();

        $stmt_det = $conexion->prepare("
            INSERT INTO pedido_detalle (pedido_id, producto_id, cantidad_pedida, cantidad_entregada, cantidad_pendiente, cantidad_cancelada, estado_produccion, estatus, precio_unitario)
            VALUES (?, ?, ?, 0, ?, 0, 'sin_programar', 'produccion', ?)
        ");
        foreach ($partidas as $pid => $info) {
            $c = $info['cantidad'];
            $pr = $info['precio'];
            $stmt_det->bind_param("iiiid", $pedido_id, $pid, $c, $c, $pr);
            if (!$stmt_det->execute()) {
                throw new Exception($stmt_det->error);
            }
        }
        $stmt_det->close();

        $conexion->commit();
        header('Location: index.php?modulo=pedidos&ok=creado&folio=' . urlencode($folio));
        exit();
    } catch (Exception $e) {
        $conexion->rollback();
        header('Location: index.php?modulo=pedidos&error=db');
        exit();
    }
}

// ─── POST: Actualizar estado de producción de una partida ───
if ($accion === 'estado_produccion') {
    header('Content-Type: application/json; charset=utf-8');
    $detalle_id = intval($_POST['detalle_id'] ?? 0);
    $estado_p   = $_POST['estado_produccion'] ?? '';
    $validos    = ['sin_programar', 'en_produccion', 'terminado'];

    if ($detalle_id <= 0 || !in_array($estado_p, $validos, true)) {
        echo json_encode(['ok' => false, 'error' => 'Datos inválidos']);
        exit();
    }

    $estatus = ($estado_p === 'terminado') ? 'listo' : 'produccion';
    $stmt = $conexion->prepare("UPDATE pedido_detalle SET estado_produccion = ?, estatus = ? WHERE id = ? AND cantidad_pendiente > 0");
    $stmt->bind_param("ssi", $estado_p, $estatus, $detalle_id);
    $ok = $stmt->execute();
    $stmt->close();

    echo json_encode(['ok' => $ok]);
    exit();
}

// ─── POST: Cancelar pedido (conserva historial) ─────────────
if ($accion === 'cancelar_pedido') {
    $pedido_id = intval($_POST['pedido_id'] ?? 0);
    if ($pedido_id <= 0) {
        header('Location: index.php?modulo=pedidos&error=id_invalido');
        exit();
    }

    $conexion->begin_transaction();
    try {
        $stmt_d = $conexion->prepare("
            UPDATE pedido_detalle
            SET cantidad_cancelada = cantidad_cancelada + cantidad_pendiente,
                cantidad_pendiente = 0,
                estatus = 'cancelado'
            WHERE pedido_id = ? AND cantidad_pendiente > 0
        ");
        $stmt_d->bind_param("i", $pedido_id);
        if (!$stmt_d->execute()) {
            throw new Exception($stmt_d->error);
        }
        $stmt_d->close();

        $stmt_p = $conexion->prepare("
            UPDATE pedidos
            SET estado = 'cancelado',
                total_pendientes = 0
            WHERE id = ? AND deleted_at IS NULL
        ");
        $stmt_p->bind_param("i", $pedido_id);
        if (!$stmt_p->execute()) {
            throw new Exception($stmt_p->error);
        }
        $stmt_p->close();

        $conexion->commit();
        header('Location: index.php?modulo=pedidos&ok=cancelado');
        exit();
    } catch (Exception $e) {
        $conexion->rollback();
        header('Location: index.php?modulo=pedidos&error=db');
        exit();
    }
}

header('Location: index.php?modulo=pedidos');
exit();
