<?php
$modulo = 'pedidos';
require_once __DIR__ . '/includes/guard.php';

if (empty($_SESSION['csrf_pedidos'])) {
    $_SESSION['csrf_pedidos'] = bin2hex(random_bytes(32));
}

$accion = $_REQUEST['accion'] ?? '';

function obtenerColumnasTabla(mysqli $conexion, string $tabla): array {
    $cols = [];
    $t_esc = $conexion->real_escape_string($tabla);
    $res = $conexion->query("SHOW COLUMNS FROM `{$t_esc}`");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $cols[$row['Field']] = true;
        }
    }
    return $cols;
}

function recalcularTotalesPedido(mysqli $conexion, int $pedido_id): void {
    $stmt_s = $conexion->prepare("
        SELECT
            COALESCE(SUM(cantidad_pedida), 0) AS sum_pedida,
            COALESCE(SUM(cantidad_entregada), 0) AS sum_entregada,
            COALESCE(SUM(cantidad_pendiente), 0) AS sum_pendiente
        FROM pedido_detalle
        WHERE pedido_id = ?
    ");
    $stmt_s->bind_param("i", $pedido_id);
    $stmt_s->execute();
    $tot = $stmt_s->get_result()->fetch_assoc();
    $stmt_s->close();

    $ped = max(0, intval($tot['sum_pedida'] ?? 0));
    $ent = max(0, intval($tot['sum_entregada'] ?? 0));
    $pen = max(0, intval($tot['sum_pendiente'] ?? 0));

    $stmt_p = $conexion->prepare("SELECT estado FROM pedidos WHERE id = ? LIMIT 1");
    $stmt_p->bind_param("i", $pedido_id);
    $stmt_p->execute();
    $p_row = $stmt_p->get_result()->fetch_assoc();
    $stmt_p->close();

    $estado_actual = $p_row['estado'] ?? 'pendiente';
    $nuevo_estado = $estado_actual;

    if ($estado_actual !== 'cancelado') {
        if ($pen === 0 && ($ent > 0 || $ped === 0)) {
            $nuevo_estado = 'completado';
        } elseif ($ent > 0 && $pen > 0) {
            $nuevo_estado = 'parcial';
        } elseif ($ent === 0 && $pen > 0) {
            $nuevo_estado = 'pendiente';
        }
    }

    $stmt_u = $conexion->prepare("
        UPDATE pedidos
        SET total_piezas = ?,
            total_entregadas = ?,
            total_pendientes = ?,
            estado = ?
        WHERE id = ? AND deleted_at IS NULL
    ");
    $stmt_u->bind_param("iiisi", $ped, $ent, $pen, $nuevo_estado, $pedido_id);
    $stmt_u->execute();
    $stmt_u->close();
}

function registrarAuditoriaPedido(mysqli $conexion, string $accion_audit, string $descripcion): void {
    $candidatas = ['auditoria', 'auditoria_logs', 'bitacora_auditoria'];
    $tabla = null;
    foreach ($candidatas as $t) {
        $t_esc = $conexion->real_escape_string($t);
        $chk = $conexion->query("SHOW TABLES LIKE '{$t_esc}'");
        if ($chk && $chk->num_rows > 0) {
            $tabla = $t;
            break;
        }
    }
    if (!$tabla) {
        return;
    }

    $cols = obtenerColumnasTabla($conexion, $tabla);
    if (empty($cols)) {
        return;
    }

    $uid = intval($_SESSION['usuario_id'] ?? $_SESSION['id'] ?? 0);
    $unom = trim((string)($_SESSION['usuario_nombre'] ?? $_SESSION['nombre'] ?? $_SESSION['usuario'] ?? ''));
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);

    $insert_cols = [];
    $types = '';
    $vals = [];

    if (isset($cols['modulo'])) {
        $insert_cols[] = '`modulo`';
        $types .= 's';
        $vals[] = 'pedidos';
    }
    if (isset($cols['accion'])) {
        $insert_cols[] = '`accion`';
        $types .= 's';
        $vals[] = $accion_audit;
    }
    if (isset($cols['descripcion'])) {
        $insert_cols[] = '`descripcion`';
        $types .= 's';
        $vals[] = $descripcion;
    } elseif (isset($cols['detalle'])) {
        $insert_cols[] = '`detalle`';
        $types .= 's';
        $vals[] = $descripcion;
    } elseif (isset($cols['mensaje'])) {
        $insert_cols[] = '`mensaje`';
        $types .= 's';
        $vals[] = $descripcion;
    }

    if (isset($cols['usuario_id']) && $uid > 0) {
        $insert_cols[] = '`usuario_id`';
        $types .= 'i';
        $vals[] = $uid;
    }
    if (isset($cols['usuario']) && $unom !== '') {
        $insert_cols[] = '`usuario`';
        $types .= 's';
        $vals[] = $unom;
    } elseif (isset($cols['usuario_nombre']) && $unom !== '') {
        $insert_cols[] = '`usuario_nombre`';
        $types .= 's';
        $vals[] = $unom;
    }

    if (isset($cols['ip']) && $ip !== '') {
        $insert_cols[] = '`ip`';
        $types .= 's';
        $vals[] = $ip;
    } elseif (isset($cols['ip_address']) && $ip !== '') {
        $insert_cols[] = '`ip_address`';
        $types .= 's';
        $vals[] = $ip;
    }

    if (empty($insert_cols)) {
        return;
    }

    $placeholders = implode(', ', array_fill(0, count($insert_cols), '?'));
    $sql = "INSERT INTO `{$tabla}` (" . implode(', ', $insert_cols) . ") VALUES ({$placeholders})";
    $stmt = $conexion->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$vals);
        $stmt->execute();
        $stmt->close();
    }
}

function obtenerFolioYProducto(mysqli $conexion, int $pedido_id, int $producto_id): array {
    $folio = '#' . $pedido_id;
    $prod = '#' . $producto_id;

    $sp = $conexion->prepare("SELECT folio_pedido FROM pedidos WHERE id = ? LIMIT 1");
    if ($sp) {
        $sp->bind_param("i", $pedido_id);
        $sp->execute();
        if ($r = $sp->get_result()->fetch_assoc()) $folio = $r['folio_pedido'] ?: $folio;
        $sp->close();
    }

    $spr = $conexion->prepare("SELECT nombre FROM productos WHERE id = ? LIMIT 1");
    if ($spr) {
        $spr->bind_param("i", $producto_id);
        $spr->execute();
        if ($r = $spr->get_result()->fetch_assoc()) $prod = $r['nombre'] ?: $prod;
        $spr->close();
    }

    return [$folio, $prod];
}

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
               pd.cantidad_pendiente, pd.cantidad_cancelada, pd.estatus, pd.precio_unitario,
               pr.nombre AS producto_nombre, pr.codigo_interno, pr.cantidad_disponible,
               COALESCE((
                   SELECT SUM(pa.cantidad)
                   FROM produccion_asignaciones pa
                   WHERE pa.producto_id = pd.producto_id
                     AND pa.estatus IN ('Pendiente', 'En Proceso')
                     AND pa.deleted_at IS NULL
               ), 0) AS en_produccion,
               COALESCE((
                   SELECT SUM(pd2.cantidad_pendiente)
                   FROM pedido_detalle pd2
                   JOIN pedidos p2 ON pd2.pedido_id = p2.id
                   WHERE pd2.producto_id = pd.producto_id
                     AND p2.estado IN ('pendiente', 'parcial')
                     AND p2.deleted_at IS NULL
               ), 0) AS demanda_global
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

$is_ajax = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);

$csrf = $_POST['csrf_token'] ?? '';
if (empty($csrf) || !hash_equals($_SESSION['csrf_pedidos'], $csrf)) {
    if ($is_ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Token CSRF inválido']);
        exit();
    }
    header('Location: index.php?modulo=pedidos&error=csrf');
    exit();
}

// ─── POST: Generar venta desde pedido (stock disponible) ────
if ($accion === 'generar_venta_pedido') {
    header('Content-Type: application/json; charset=utf-8');
    $pedido_id = intval($_POST['pedido_id'] ?? 0);
    $productos_raw = trim((string)($_POST['productos'] ?? ''));
    $cantidades_raw = trim((string)($_POST['cantidades'] ?? ''));
    $cantidades_map = [];
    if ($cantidades_raw !== '') {
        $dec = json_decode($cantidades_raw, true);
        if (is_array($dec)) {
            foreach ($dec as $k => $v) {
                $pid_k = intval($k);
                $cant_v = intval($v);
                if ($pid_k > 0 && $cant_v > 0) {
                    $cantidades_map[$pid_k] = $cant_v;
                }
            }
        }
    }

    if ($pedido_id <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Pedido inválido']);
        exit();
    }

    $filtro_ids = [];
    if ($productos_raw !== '') {
        foreach (explode(',', $productos_raw) as $pid_str) {
            $pid_i = intval(trim($pid_str));
            if ($pid_i > 0) $filtro_ids[$pid_i] = true;
        }
    }

    $conexion->begin_transaction();
    try {
        $stmt_p = $conexion->prepare("
            SELECT id, folio_pedido, cliente_id, estado, total_pendientes
            FROM pedidos
            WHERE id = ? AND deleted_at IS NULL
            LIMIT 1
            FOR UPDATE
        ");
        $stmt_p->bind_param("i", $pedido_id);
        $stmt_p->execute();
        $ped_row = $stmt_p->get_result()->fetch_assoc();
        $stmt_p->close();

        if (!$ped_row) {
            throw new Exception('Pedido no encontrado');
        }
        if (!in_array($ped_row['estado'], ['pendiente', 'parcial'], true)) {
            throw new Exception('El pedido no está disponible para surtir');
        }

        $stmt_d = $conexion->prepare("
            SELECT pd.id, pd.producto_id, pd.cantidad_pedida, pd.cantidad_entregada,
                   pd.cantidad_pendiente, pd.precio_unitario,
                   GREATEST(0, COALESCE(pr.cantidad_disponible, 0)) AS stock_disp,
                   pr.nombre AS producto_nombre
            FROM pedido_detalle pd
            JOIN productos pr ON pd.producto_id = pr.id
            WHERE pd.pedido_id = ? AND pd.cantidad_pendiente > 0
            ORDER BY pd.id ASC
            FOR UPDATE
        ");
        $stmt_d->bind_param("i", $pedido_id);
        $stmt_d->execute();
        $res_d = $stmt_d->get_result();

        $lineas_surtir = [];
        $total_piezas_venta = 0;
        $monto_total_venta = 0.0;

        while ($row = $res_d->fetch_assoc()) {
            $pid = intval($row['producto_id']);
            if (!empty($filtro_ids) && !isset($filtro_ids[$pid])) {
                continue;
            }
            $pend = max(0, intval($row['cantidad_pendiente']));
            $stock = max(0, intval($row['stock_disp']));
            $max_surtir = min($pend, $stock);
            $surtir = $max_surtir;
            if (!empty($cantidades_map)) {
                if (!isset($cantidades_map[$pid])) {
                    continue;
                }
                $surtir = min($max_surtir, max(0, intval($cantidades_map[$pid])));
            }
            if ($surtir <= 0) {
                continue;
            }
            $precio = floatval($row['precio_unitario'] ?? 0);
            if ($precio <= 0) $precio = 300.0;
            $subtotal = $surtir * $precio;

            $lineas_surtir[] = [
                'det_id' => intval($row['id']),
                'producto_id' => $pid,
                'producto_nombre' => $row['producto_nombre'],
                'surtir' => $surtir,
                'nuevo_ent' => intval($row['cantidad_entregada']) + $surtir,
                'nuevo_pend' => max(0, $pend - $surtir),
                'precio' => $precio,
                'subtotal' => $subtotal,
            ];
            $total_piezas_venta += $surtir;
            $monto_total_venta += $subtotal;
        }
        $stmt_d->close();

        if (empty($lineas_surtir) || $total_piezas_venta <= 0) {
            throw new Exception('No hay stock disponible para los modelos seleccionados del pedido');
        }

        $folio_venta = 'PB-' . date('YmdHis');
        $cliente_id = intval($ped_row['cliente_id'] ?? 0);
        $folio_pedido = (string)($ped_row['folio_pedido'] ?? ('#' . $pedido_id));

        $v_cols = obtenerColumnasTabla($conexion, 'ventas');
        if (empty($v_cols)) {
            throw new Exception('No se encontró la tabla ventas');
        }

        $v_ins = [];
        $v_types = '';
        $v_vals = [];

        if (isset($v_cols['folio_venta'])) {
            $v_ins[] = '`folio_venta`'; $v_types .= 's'; $v_vals[] = $folio_venta;
        } elseif (isset($v_cols['folio'])) {
            $v_ins[] = '`folio`'; $v_types .= 's'; $v_vals[] = $folio_venta;
        }

        if (isset($v_cols['cliente_id'])) {
            $v_ins[] = '`cliente_id`'; $v_types .= 'i'; $v_vals[] = $cliente_id;
        }
        if (isset($v_cols['pedido_id'])) {
            $v_ins[] = '`pedido_id`'; $v_types .= 'i'; $v_vals[] = $pedido_id;
        }
        if (isset($v_cols['total_piezas'])) {
            $v_ins[] = '`total_piezas`'; $v_types .= 'i'; $v_vals[] = $total_piezas_venta;
        }
        if (isset($v_cols['precio_de_venta'])) {
            $v_ins[] = '`precio_de_venta`'; $v_types .= 'd'; $v_vals[] = $monto_total_venta;
        } elseif (isset($v_cols['total'])) {
            $v_ins[] = '`total`'; $v_types .= 'd'; $v_vals[] = $monto_total_venta;
        } elseif (isset($v_cols['monto_total'])) {
            $v_ins[] = '`monto_total`'; $v_types .= 'd'; $v_vals[] = $monto_total_venta;
        }
        if (isset($v_cols['fecha_venta'])) {
            $v_ins[] = '`fecha_venta`'; $v_types .= 's'; $v_vals[] = date('Y-m-d H:i:s');
        }
        if (isset($v_cols['estado_pago'])) {
            $v_ins[] = '`estado_pago`'; $v_types .= 's'; $v_vals[] = 'pendiente';
        } elseif (isset($v_cols['estatus'])) {
            $v_ins[] = '`estatus`'; $v_types .= 's'; $v_vals[] = 'pendiente';
        }
        if (isset($v_cols['notas'])) {
            $v_ins[] = '`notas`'; $v_types .= 's'; $v_vals[] = 'Generada desde pedido ' . $folio_pedido;
        }

        if (empty($v_ins)) {
            throw new Exception('Estructura de tabla ventas incompatible');
        }

        $sql_v = "INSERT INTO `ventas` (" . implode(', ', $v_ins) . ") VALUES (" . implode(', ', array_fill(0, count($v_ins), '?')) . ")";
        $stmt_v = $conexion->prepare($sql_v);
        if (!$stmt_v) {
            throw new Exception($conexion->error);
        }
        $stmt_v->bind_param($v_types, ...$v_vals);
        if (!$stmt_v->execute()) {
            throw new Exception($stmt_v->error);
        }
        $venta_id = intval($conexion->insert_id);
        $stmt_v->close();

        $vd_tabla = null;
        $r_vt = $conexion->query("SHOW TABLES LIKE '%venta%detalle%'");
        if ($r_vt && $r_vt->num_rows > 0) {
            $row_vt = $r_vt->fetch_array();
            $vd_tabla = $row_vt[0] ?? null;
        }
        $vd_cols = $vd_tabla ? obtenerColumnasTabla($conexion, $vd_tabla) : [];
        $tiene_vd = ($vd_tabla !== null && !empty($vd_cols));
        $stmt_vd = null;

        if ($tiene_vd) {
            $vd_ins = [];
            $vd_types = '';
            if (isset($vd_cols['venta_id'])) { $vd_ins[] = '`venta_id`'; $vd_types .= 'i'; }
            if (isset($vd_cols['producto_id'])) { $vd_ins[] = '`producto_id`'; $vd_types .= 'i'; }
            if (isset($vd_cols['cantidad'])) { $vd_ins[] = '`cantidad`'; $vd_types .= 'i'; }
            if (isset($vd_cols['precio_unitario'])) { $vd_ins[] = '`precio_unitario`'; $vd_types .= 'd'; }
            if (isset($vd_cols['subtotal'])) { $vd_ins[] = '`subtotal`'; $vd_types .= 'd'; }
            if (isset($vd_cols['created_at'])) { $vd_ins[] = '`created_at`'; $vd_types .= 's'; }
            if (isset($vd_cols['updated_at'])) { $vd_ins[] = '`updated_at`'; $vd_types .= 's'; }

            if (!empty($vd_ins)) {
                $sql_vd = "INSERT INTO `{$vd_tabla}` (" . implode(', ', $vd_ins) . ") VALUES (" . implode(', ', array_fill(0, count($vd_ins), '?')) . ")";
                $stmt_vd = $conexion->prepare($sql_vd);
                if (!$stmt_vd) {
                    throw new Exception("Error preparando detalle de venta: " . $conexion->error);
                }
            } else {
                throw new Exception("Estructura incompatible en {$vd_tabla}");
            }
        }

        $stmt_upd_prod = $conexion->prepare("
            UPDATE productos
            SET cantidad_disponible = GREATEST(0, COALESCE(cantidad_disponible, 0) - ?)
            WHERE id = ?
        ");
        $stmt_upd_det = $conexion->prepare("
            UPDATE pedido_detalle
            SET cantidad_entregada = ?,
                cantidad_pendiente = ?,
                estatus = ?
            WHERE id = ?
        ");

        foreach ($lineas_surtir as $ln) {
            $surt = $ln['surtir'];
            $pid = $ln['producto_id'];
            $det_id = $ln['det_id'];
            $n_ent = $ln['nuevo_ent'];
            $n_pend = $ln['nuevo_pend'];
            $n_est = ($n_pend === 0) ? 'completado' : 'produccion';

            $stmt_upd_prod->bind_param("ii", $surt, $pid);
            if (!$stmt_upd_prod->execute()) {
                throw new Exception($stmt_upd_prod->error);
            }

            $stmt_upd_det->bind_param("iisi", $n_ent, $n_pend, $n_est, $det_id);
            if (!$stmt_upd_det->execute()) {
                throw new Exception($stmt_upd_det->error);
            }

            if ($stmt_vd) {
                $vd_vals = [];
                if (isset($vd_cols['venta_id'])) $vd_vals[] = $venta_id;
                if (isset($vd_cols['producto_id'])) $vd_vals[] = $pid;
                if (isset($vd_cols['cantidad'])) $vd_vals[] = $surt;
                if (isset($vd_cols['precio_unitario'])) $vd_vals[] = $ln['precio'];
                if (isset($vd_cols['subtotal'])) $vd_vals[] = $ln['subtotal'];
                $ahora_vd = date('Y-m-d H:i:s');
                if (isset($vd_cols['created_at'])) $vd_vals[] = $ahora_vd;
                if (isset($vd_cols['updated_at'])) $vd_vals[] = $ahora_vd;
                if (!empty($vd_vals)) {
                    $stmt_vd->bind_param($vd_types, ...$vd_vals);
                    if (!$stmt_vd->execute()) {
                        throw new Exception($stmt_vd->error);
                    }
                }
            }
        }

        $stmt_upd_prod->close();
        $stmt_upd_det->close();
        if ($stmt_vd) $stmt_vd->close();

        recalcularTotalesPedido($conexion, $pedido_id);

        registrarAuditoriaPedido(
            $conexion,
            'generar_venta_pedido',
            "Generó venta {$folio_venta} ({$total_piezas_venta} piezas, $" . number_format($monto_total_venta, 2) . ") desde pedido {$folio_pedido}."
        );

        $conexion->commit();
        echo json_encode([
            'ok' => true,
            'folio_venta' => $folio_venta,
            'venta_id' => $venta_id,
            'piezas' => $total_piezas_venta,
            'monto' => $monto_total_venta,
            'pedido_id' => $pedido_id,
        ]);
        exit();
    } catch (Exception $e) {
        $conexion->rollback();
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        exit();
    }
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

        registrarAuditoriaPedido(
            $conexion,
            'crear_pedido',
            "Creó el pedido {$folio} con {$total_piezas} piezas (" . count($partidas) . " modelos, origen {$origen})."
        );

        $conexion->commit();
        header('Location: index.php?modulo=pedidos&ok=creado&folio=' . urlencode($folio));
        exit();
    } catch (Exception $e) {
        $conexion->rollback();
        header('Location: index.php?modulo=pedidos&error=db');
        exit();
    }
}

// ─── POST: Editar cantidad pedida de una partida ───────────
if ($accion === 'editar_partida') {
    header('Content-Type: application/json; charset=utf-8');
    $detalle_id  = intval($_POST['detalle_id'] ?? 0);
    $nueva_cant  = intval($_POST['cantidad_pedida'] ?? 0);

    if ($detalle_id <= 0 || $nueva_cant <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Cantidad inválida']);
        exit();
    }

    $conexion->begin_transaction();
    try {
        $stmt = $conexion->prepare("
            SELECT pd.id, pd.pedido_id, pd.producto_id, pd.cantidad_pedida, pd.cantidad_entregada, pd.cantidad_cancelada, p.estado
            FROM pedido_detalle pd
            JOIN pedidos p ON pd.pedido_id = p.id
            WHERE pd.id = ? AND p.deleted_at IS NULL
            LIMIT 1
        ");
        $stmt->bind_param("i", $detalle_id);
        $stmt->execute();
        $det = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$det) {
            throw new Exception('Partida no encontrada');
        }
        if ($det['estado'] === 'cancelado') {
            throw new Exception('No se puede editar un pedido cancelado');
        }

        $ped_anterior = intval($det['cantidad_pedida']);
        $ent = intval($det['cantidad_entregada']);
        $can = intval($det['cantidad_cancelada']);
        if ($nueva_cant < ($ent + $can)) {
            throw new Exception("La cantidad no puede ser menor a lo ya entregado ($ent) y cancelado ($can)");
        }

        $nueva_pend = max(0, $nueva_cant - $ent - $can);
        $nuevo_est  = ($nueva_pend === 0) ? 'completado' : 'produccion';

        $stmt_u = $conexion->prepare("
            UPDATE pedido_detalle
            SET cantidad_pedida = ?,
                cantidad_pendiente = ?,
                estatus = ?
            WHERE id = ?
        ");
        $stmt_u->bind_param("iisi", $nueva_cant, $nueva_pend, $nuevo_est, $detalle_id);
        if (!$stmt_u->execute()) {
            throw new Exception($stmt_u->error);
        }
        $stmt_u->close();

        $pedido_id = intval($det['pedido_id']);
        $producto_id = intval($det['producto_id']);
        recalcularTotalesPedido($conexion, $pedido_id);

        [$folio, $nom_prod] = obtenerFolioYProducto($conexion, $pedido_id, $producto_id);
        registrarAuditoriaPedido(
            $conexion,
            'editar_partida_pedido',
            "Modificó cantidad de '{$nom_prod}' en pedido {$folio}: {$ped_anterior} -> {$nueva_cant} pedidas (pendientes: {$nueva_pend})."
        );

        $conexion->commit();
        echo json_encode(['ok' => true, 'pedido_id' => $pedido_id, 'mensaje' => 'Cantidad actualizada en el pedido.']);
        exit();
    } catch (Exception $e) {
        $conexion->rollback();
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        exit();
    }
}

// ─── POST: Quitar / cancelar pendiente de una partida ───────
if ($accion === 'quitar_partida') {
    header('Content-Type: application/json; charset=utf-8');
    $detalle_id = intval($_POST['detalle_id'] ?? 0);

    if ($detalle_id <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Partida inválida']);
        exit();
    }

    $conexion->begin_transaction();
    try {
        $stmt = $conexion->prepare("
            SELECT pd.id, pd.pedido_id, pd.producto_id, pd.cantidad_pedida, pd.cantidad_entregada,
                   pd.cantidad_pendiente, pd.cantidad_cancelada, p.estado
            FROM pedido_detalle pd
            JOIN pedidos p ON pd.pedido_id = p.id
            WHERE pd.id = ? AND p.deleted_at IS NULL
            LIMIT 1
        ");
        $stmt->bind_param("i", $detalle_id);
        $stmt->execute();
        $det = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$det) {
            throw new Exception('Partida no encontrada');
        }

        $pend = intval($det['cantidad_pendiente']);
        if ($pend <= 0) {
            throw new Exception('Esta partida ya no tiene piezas pendientes');
        }

        $ent = intval($det['cantidad_entregada']);
        $nueva_can = intval($det['cantidad_cancelada']) + $pend;
        $nueva_ped = ($ent === 0) ? 0 : intval($det['cantidad_pedida']);
        $nuevo_est = ($ent > 0) ? 'completado' : 'cancelado';

        $stmt_u = $conexion->prepare("
            UPDATE pedido_detalle
            SET cantidad_pedida = ?,
                cantidad_pendiente = 0,
                cantidad_cancelada = ?,
                estatus = ?
            WHERE id = ?
        ");
        $stmt_u->bind_param("iisi", $nueva_ped, $nueva_can, $nuevo_est, $detalle_id);
        if (!$stmt_u->execute()) {
            throw new Exception($stmt_u->error);
        }
        $stmt_u->close();

        $pedido_id = intval($det['pedido_id']);
        $producto_id = intval($det['producto_id']);
        recalcularTotalesPedido($conexion, $pedido_id);

        [$folio, $nom_prod] = obtenerFolioYProducto($conexion, $pedido_id, $producto_id);
        registrarAuditoriaPedido(
            $conexion,
            'quitar_partida_pedido',
            "Eliminó/canceló {$pend} piezas pendientes de '{$nom_prod}' en pedido {$folio} (entregadas conservadas: {$ent})."
        );

        $conexion->commit();
        echo json_encode(['ok' => true, 'pedido_id' => $pedido_id, 'mensaje' => 'Se eliminó un personaje del pedido.']);
        exit();
    } catch (Exception $e) {
        $conexion->rollback();
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        exit();
    }
}

// ─── POST: Agregar personaje a un pedido existente ──────────
if ($accion === 'agregar_partida') {
    header('Content-Type: application/json; charset=utf-8');
    $pedido_id   = intval($_POST['pedido_id'] ?? 0);
    $producto_id = intval($_POST['producto_id'] ?? 0);
    $cantidad    = intval($_POST['cantidad'] ?? 0);
    $precio      = floatval($_POST['precio_unitario'] ?? 300);

    if ($pedido_id <= 0 || $producto_id <= 0 || $cantidad <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Selecciona un personaje y una cantidad válida']);
        exit();
    }
    if ($precio < 0) $precio = 300;

    $conexion->begin_transaction();
    try {
        $stmt_p = $conexion->prepare("SELECT id, estado FROM pedidos WHERE id = ? AND deleted_at IS NULL LIMIT 1");
        $stmt_p->bind_param("i", $pedido_id);
        $stmt_p->execute();
        $p_row = $stmt_p->get_result()->fetch_assoc();
        $stmt_p->close();

        if (!$p_row) {
            throw new Exception('Pedido no encontrado');
        }
        if ($p_row['estado'] === 'cancelado') {
            throw new Exception('No se pueden agregar modelos a un pedido cancelado');
        }

        $stmt_ex = $conexion->prepare("
            SELECT id, cantidad_pedida, cantidad_pendiente
            FROM pedido_detalle
            WHERE pedido_id = ? AND producto_id = ?
            LIMIT 1
        ");
        $stmt_ex->bind_param("ii", $pedido_id, $producto_id);
        $stmt_ex->execute();
        $ex = $stmt_ex->get_result()->fetch_assoc();
        $stmt_ex->close();

        if ($ex) {
            $det_id = intval($ex['id']);
            $stmt_up = $conexion->prepare("
                UPDATE pedido_detalle
                SET cantidad_pedida = cantidad_pedida + ?,
                    cantidad_pendiente = cantidad_pendiente + ?,
                    estatus = 'produccion'
                WHERE id = ?
            ");
            $stmt_up->bind_param("iii", $cantidad, $cantidad, $det_id);
            if (!$stmt_up->execute()) {
                throw new Exception($stmt_up->error);
            }
            $stmt_up->close();
        } else {
            $stmt_ins = $conexion->prepare("
                INSERT INTO pedido_detalle (pedido_id, producto_id, cantidad_pedida, cantidad_entregada, cantidad_pendiente, cantidad_cancelada, estado_produccion, estatus, precio_unitario)
                VALUES (?, ?, ?, 0, ?, 0, 'sin_programar', 'produccion', ?)
            ");
            $stmt_ins->bind_param("iiiid", $pedido_id, $producto_id, $cantidad, $cantidad, $precio);
            if (!$stmt_ins->execute()) {
                throw new Exception($stmt_ins->error);
            }
            $stmt_ins->close();
        }

        recalcularTotalesPedido($conexion, $pedido_id);

        [$folio, $nom_prod] = obtenerFolioYProducto($conexion, $pedido_id, $producto_id);
        registrarAuditoriaPedido(
            $conexion,
            'agregar_partida_pedido',
            "Agregó {$cantidad} piezas de '{$nom_prod}' al pedido {$folio}."
        );

        $conexion->commit();
        echo json_encode(['ok' => true, 'pedido_id' => $pedido_id, 'mensaje' => 'Personaje agregado al pedido.']);
        exit();
    } catch (Exception $e) {
        $conexion->rollback();
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        exit();
    }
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

        [$folio, $_] = obtenerFolioYProducto($conexion, $pedido_id, 0);
        registrarAuditoriaPedido(
            $conexion,
            'cancelar_pedido',
            "Canceló el pedido {$folio} (se conservó el historial de entregas)."
        );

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
