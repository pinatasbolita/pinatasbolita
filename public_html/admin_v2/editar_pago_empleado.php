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

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['error' => 'CSRF invalido']);
    exit;
}

$id               = intval($_POST['id'] ?? 0);
$dias_trabajados  = intval($_POST['dias_trabajados'] ?? 5);
$factor_semana    = floatval($_POST['factor_semana'] ?? 1.00);
$bono             = floatval($_POST['bono'] ?? 0);
$descuento        = floatval($_POST['descuento'] ?? 0);
$motivo_descuento = trim($_POST['motivo_descuento'] ?? '');
$monto_neto       = floatval($_POST['monto_neto'] ?? 0);
$fecha_pago       = trim($_POST['fecha_pago'] ?? '');
$metodo_pago      = trim($_POST['metodo_pago'] ?? 'efectivo');
$nota             = trim($_POST['nota'] ?? '');

if ($id <= 0 || $dias_trabajados < 0 || $dias_trabajados > 7 || $monto_neto <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos invalidos']);
    exit;
}

if ($factor_semana <= 0 || $factor_semana > 1) $factor_semana = 1.00;
if ($fecha_pago === '' || !strtotime($fecha_pago)) $fecha_pago = date('Y-m-d');

$metodos_validos = ['efectivo', 'transferencia', 'cheque', 'otro'];
if (!in_array($metodo_pago, $metodos_validos, true)) $metodo_pago = 'efectivo';

$conexion->begin_transaction();

try {
    // Leer pago original
    $stmt = $conexion->prepare("SELECT * FROM empleado_pagos WHERE id = ? AND deleted_at IS NULL");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $orig = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$orig) {
        $conexion->rollback();
        http_response_code(404);
        echo json_encode(['error' => 'Pago no encontrado']);
        exit;
    }

    // Recalcular
    $salario_base   = floatval($orig['salario_semanal_base']);
    $salario_diario = round(($salario_base / 7) * $factor_semana, 2);
    $monto_bruto    = round($salario_diario * $dias_trabajados * $factor_semana, 2);

    $sql = "UPDATE empleado_pagos SET
              dias_trabajados = ?, factor_semana = ?,
              salario_diario = ?, monto_bruto = ?,
              bono = ?, descuento = ?, motivo_descuento = ?,
              monto_neto = ?, fecha_pago = ?, metodo_pago = ?, nota = ?,
              updated_at = NOW()
            WHERE id = ? AND deleted_at IS NULL";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param(
        'iddddddssssi',
        $dias_trabajados, $factor_semana,
        $salario_diario, $monto_bruto,
        $bono, $descuento, $motivo_descuento,
        $monto_neto, $fecha_pago, $metodo_pago, $nota,
        $id
    );
    $stmt->execute();
    $stmt->close();

    // Auditoria
    registrar_auditoria($conexion, 'empleado_pagos', $id, 'UPDATE',
        ['monto_neto' => floatval($orig['monto_neto']), 'dias' => intval($orig['dias_trabajados'])],
        ['monto_neto' => $monto_neto, 'dias' => $dias_trabajados]
    );

    $conexion->commit();
    $conexion->close();

    echo json_encode(['ok' => true, 'id' => $id]);
} catch (Exception $e) {
    $conexion->rollback();
    error_log('Error editar_pago: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error al editar']);
}
