<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../auditoria.php';

$rol = $_SESSION['admin_rol'] ?? '';
if ($rol !== 'superadmin') {
    http_response_code(403);
    echo json_encode(['error' => 'Solo superadmin']);
    exit;
}

$usuario_id = intval($_SESSION['admin_id'] ?? $_SESSION['usuario_id'] ?? 1);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $empleado_id = intval($_GET['empleado_id'] ?? 0);
    $anio        = intval($_GET['anio'] ?? date('Y'));
    if ($empleado_id <= 0 || $anio < 2020 || $anio > 2100) {
        http_response_code(400);
        echo json_encode(['error' => 'Parámetros inválidos']);
        exit;
    }

    // Meta asignada
    $stmt = $conexion->prepare("SELECT monto_asignado, notas FROM empleado_aguinaldos_meta WHERE empleado_id = ? AND anio = ?");
    $stmt->bind_param('ii', $empleado_id, $anio);
    $stmt->execute();
    $metaRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $monto_asignado = $metaRow ? floatval($metaRow['monto_asignado']) : 0.0;
    $meta_notas     = $metaRow ? ($metaRow['notas'] ?? '') : '';

    // Abonos registrados
    $stmt = $conexion->prepare("
        SELECT id, monto_neto, fecha_pago, metodo_pago, nota, created_at
        FROM empleado_pagos
        WHERE empleado_id = ? AND tipo_pago = 'aguinaldo' AND anio_correspondiente = ? AND deleted_at IS NULL
        ORDER BY fecha_pago DESC, id DESC
    ");
    $stmt->bind_param('ii', $empleado_id, $anio);
    $stmt->execute();
    $res = $stmt->get_result();

    $abonos = [];
    $pagado = 0.0;
    while ($row = $res->fetch_assoc()) {
        $m = floatval($row['monto_neto']);
        $pagado += $m;
        $abonos[] = [
            'id'             => intval($row['id']),
            'monto_neto'     => $m,
            'monto_neto_fmt' => number_format($m, 2),
            'fecha_pago'     => $row['fecha_pago'],
            'fecha_pago_fmt' => date('d/m/Y', strtotime($row['fecha_pago'])),
            'metodo_pago'    => $row['metodo_pago'],
            'nota'           => $row['nota'] ?? '',
        ];
    }
    $stmt->close();
    $conexion->close();

    $saldo = $monto_asignado > 0 ? max(0.0, round($monto_asignado - $pagado, 2)) : 0.0;
    if ($monto_asignado <= 0 && $pagado <= 0) {
        $estado = 'sin_meta';
    } elseif ($monto_asignado > 0 && $pagado >= $monto_asignado) {
        $estado = 'liquidado';
    } elseif ($pagado > 0) {
        $estado = 'parcial';
    } else {
        $estado = 'pendiente';
    }

    echo json_encode([
        'ok'                 => true,
        'anio'               => $anio,
        'monto_asignado'     => $monto_asignado,
        'monto_asignado_fmt' => number_format($monto_asignado, 2),
        'meta_notas'         => $meta_notas,
        'pagado'             => round($pagado, 2),
        'pagado_fmt'         => number_format($pagado, 2),
        'saldo'              => $saldo,
        'saldo_fmt'          => number_format($saldo, 2),
        'estado'             => $estado,
        'abonos'             => $abonos,
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['error' => 'CSRF inválido']);
    exit;
}

$action      = trim($_POST['action'] ?? '');
$empleado_id = intval($_POST['empleado_id'] ?? 0);
$anio        = intval($_POST['anio'] ?? date('Y'));

if ($empleado_id <= 0 || $anio < 2020 || $anio > 2100) {
    http_response_code(400);
    echo json_encode(['error' => 'Empleado o año inválido']);
    exit;
}

if ($action === 'guardar_meta') {
    $monto_asignado = round(floatval($_POST['monto_asignado'] ?? 0), 2);
    $notas          = trim($_POST['notas'] ?? '');
    if ($monto_asignado < 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Monto asignado inválido']);
        exit;
    }

    $stmt = $conexion->prepare("
        INSERT INTO empleado_aguinaldos_meta (empleado_id, anio, monto_asignado, notas, usuario_id)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE monto_asignado = VALUES(monto_asignado), notas = VALUES(notas), usuario_id = VALUES(usuario_id)
    ");
    $stmt->bind_param('iidsi', $empleado_id, $anio, $monto_asignado, $notas, $usuario_id);
    $stmt->execute();
    $stmt->close();

    registrar_auditoria($conexion, 'empleado_aguinaldos_meta', $empleado_id, 'SET_META_AGUINALDO', null, [
        'anio' => $anio, 'monto_asignado' => $monto_asignado, 'notas' => $notas
    ]);
    $conexion->close();
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'registrar_pago') {
    $monto_neto  = round(floatval($_POST['monto_neto'] ?? 0), 2);
    $fecha_pago  = trim($_POST['fecha_pago'] ?? date('Y-m-d'));
    $metodo_pago = trim($_POST['metodo_pago'] ?? 'efectivo');
    $nota        = trim($_POST['nota'] ?? '');

    if ($monto_neto <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'El monto debe ser mayor a 0']);
        exit;
    }
    if ($fecha_pago === '' || !strtotime($fecha_pago)) $fecha_pago = date('Y-m-d');
    if (!in_array($metodo_pago, ['efectivo', 'transferencia', 'cheque', 'otro'], true)) $metodo_pago = 'efectivo';
    if ($nota === '') $nota = 'Pago de aguinaldo ' . $anio;

    $conexion->begin_transaction();
    try {
        $stmt = $conexion->prepare("
            INSERT INTO empleado_pagos
                (empleado_id, tipo_pago, anio_correspondiente, semana_inicio, semana_fin,
                 dias_trabajados, factor_semana, salario_semanal_base, salario_diario,
                 monto_bruto, bono, descuento, motivo_descuento, monto_neto,
                 fecha_pago, metodo_pago, nota, usuario_id)
            VALUES
                (?, 'aguinaldo', ?, ?, ?, 0, 1.00, 0.00, 0.00, ?, 0.00, 0.00, NULL, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param('iissddsssi', $empleado_id, $anio, $fecha_pago, $fecha_pago, $monto_neto, $monto_neto, $fecha_pago, $metodo_pago, $nota, $usuario_id);
        $stmt->execute();
        $nuevo_id = $conexion->insert_id;
        $stmt->close();

        registrar_auditoria($conexion, 'empleado_pagos', $nuevo_id, 'INSERT_AGUINALDO', null, [
            'empleado_id' => $empleado_id, 'anio' => $anio, 'monto_neto' => $monto_neto, 'fecha_pago' => $fecha_pago, 'metodo_pago' => $metodo_pago
        ]);

        $conexion->commit();
        $conexion->close();
        echo json_encode(['ok' => true, 'id' => $nuevo_id]);
    } catch (Exception $e) {
        $conexion->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Error al registrar aguinaldo']);
    }
    exit;
}

if ($action === 'reversar_pago') {
    $pago_id = intval($_POST['pago_id'] ?? 0);
    $motivo  = trim($_POST['motivo'] ?? '');

    if ($pago_id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'ID de pago inválido']);
        exit;
    }
    if ($motivo === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Debes indicar el motivo de la reversa']);
        exit;
    }

    $conexion->begin_transaction();
    try {
        $stmt = $conexion->prepare("
            SELECT id, empleado_id, anio_correspondiente, monto_neto, fecha_pago, metodo_pago, nota
            FROM empleado_pagos
            WHERE id = ? AND tipo_pago = 'aguinaldo' AND deleted_at IS NULL
        ");
        $stmt->bind_param('i', $pago_id);
        $stmt->execute();
        $orig = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$orig) {
            $conexion->rollback();
            http_response_code(404);
            echo json_encode(['error' => 'Pago de aguinaldo no encontrado o ya reversado']);
            exit;
        }

        $nota_nueva = trim(($orig['nota'] ?? '') . ' [REVERSADO: ' . $motivo . ']');
        $stmt = $conexion->prepare("
            UPDATE empleado_pagos
            SET deleted_at = NOW(), updated_at = NOW(), nota = ?
            WHERE id = ? AND tipo_pago = 'aguinaldo' AND deleted_at IS NULL
        ");
        $stmt->bind_param('si', $nota_nueva, $pago_id);
        $stmt->execute();
        $stmt->close();

        registrar_auditoria($conexion, 'empleado_pagos', $pago_id, 'REVERSAR_AGUINALDO', [
            'empleado_id'          => intval($orig['empleado_id']),
            'anio_correspondiente' => intval($orig['anio_correspondiente']),
            'monto_neto'           => floatval($orig['monto_neto']),
            'fecha_pago'           => $orig['fecha_pago'],
            'metodo_pago'          => $orig['metodo_pago'],
            'nota'                 => $orig['nota'],
        ], [
            'estado'         => 'REVERSADO',
            'motivo_reversa' => $motivo,
            'usuario_id'     => $usuario_id,
        ]);

        $conexion->commit();
        $conexion->close();
        echo json_encode(['ok' => true, 'id' => $pago_id]);
    } catch (Exception $e) {
        $conexion->rollback();
        http_response_code(500);
        echo json_encode(['error' => 'Error al reversar el pago']);
    }
    exit;
}
http_response_code(400);
echo json_encode(['error' => 'Acción inválida']);
