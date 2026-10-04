<?php
session_start();

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header("Location: ../login_admin.php");
    exit();
}

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../auditoria.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if ($rol_usuario !== 'superadmin') {
    http_response_code(403);
    die('Solo el superadmin puede registrar pagos.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !isset($_POST['csrf_token'], $_SESSION['csrf_token'])
    || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    die('Token CSRF inválido.');
}

$redir = 'admin_v2/?modulo=empleados';

$empleado_id      = intval($_POST['empleado_id'] ?? 0);
$salario_base     = floatval($_POST['salario_base'] ?? 0);
$dias_trabajados  = intval($_POST['dias_trabajados'] ?? 5);
$factor_semana    = floatval($_POST['factor_semana'] ?? 1.00);
$bono             = floatval($_POST['bono'] ?? 0);
$descuento        = floatval($_POST['descuento'] ?? 0);
$motivo_descuento = trim($_POST['motivo_descuento'] ?? '');
$fecha_pago       = trim($_POST['fecha_pago'] ?? date('Y-m-d'));
$metodo_pago      = trim($_POST['metodo_pago'] ?? 'efectivo');
$nota             = trim($_POST['nota'] ?? '');

if ($empleado_id <= 0) {
    header("Location: ../$redir&error=sin_empleado");
    exit();
}

if ($dias_trabajados < 0 || $dias_trabajados > 7) $dias_trabajados = 5;
if ($factor_semana <= 0 || $factor_semana > 1) $factor_semana = 1.00;

$metodos_validos = ['efectivo', 'transferencia', 'cheque', 'otro'];
if (!in_array($metodo_pago, $metodos_validos, true)) $metodo_pago = 'efectivo';

if ($fecha_pago === '' || !strtotime($fecha_pago)) $fecha_pago = date('Y-m-d');

// ─── Calcular semana actual (lunes a domingo) ──────────────
$hoy = new DateTime($fecha_pago);
$dia_semana = intval($hoy->format('N'));
$lunes = (clone $hoy)->modify('-' . ($dia_semana - 1) . ' days');
$domingo = (clone $lunes)->modify('+6 days');
$semana_inicio = $lunes->format('Y-m-d');
$semana_fin    = $domingo->format('Y-m-d');

// ─── Verificar empleado ────────────────────────────────────
$stmt = $conexion->prepare("SELECT id, nombre, apellido_paterno, tipo_jornada FROM empleados WHERE id = ? AND deleted_at IS NULL");
$stmt->bind_param('i', $empleado_id);
$stmt->execute();
$emp = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$emp) {
    header("Location: ../$redir&error=sin_empleado");
    exit();
}

// ─── Ver cuánto se ha pagado ya esta semana ────────────────
$stmt = $conexion->prepare("SELECT COALESCE(SUM(monto_neto), 0) AS pagado FROM empleado_pagos WHERE empleado_id = ? AND semana_inicio = ?");
$stmt->bind_param('is', $empleado_id, $semana_inicio);
$stmt->execute();
$ya_pagado_semana = floatval($stmt->get_result()->fetch_assoc()['pagado']);
$stmt->close();

// ─── Monto a pagar (opcional desde el form) ───────────────
$monto_a_pagar = floatval($_POST['monto_a_pagar'] ?? 0);

// ─── Cálculos ──────────────────────────────────────────────
$factor_jornada = ($emp['tipo_jornada'] === 'parcial') ? 0.5 : 1.0;
$salario_diario = round(($salario_base / 7) * $factor_jornada, 2);
$monto_bruto    = round($salario_diario * $dias_trabajados * $factor_semana, 2);
$monto_neto_calc = round($monto_bruto + $bono - $descuento, 2);

// Si el usuario especificó monto_a_pagar (pago parcial), usarlo
if ($monto_a_pagar > 0 && abs($monto_a_pagar - $monto_neto_calc) > 0.01) {
    $monto_neto = $monto_a_pagar;
} else {
    $monto_neto = $monto_neto_calc;
}

$usuario_id = intval($_SESSION['admin_id'] ?? 1);

// ─── Insertar ──────────────────────────────────────────────
$stmt = $conexion->prepare("
    INSERT INTO empleado_pagos
    (empleado_id, semana_inicio, semana_fin, dias_trabajados, factor_semana, salario_semanal_base,
     salario_diario, monto_bruto, bono, descuento, motivo_descuento, monto_neto,
     fecha_pago, metodo_pago, nota, usuario_id)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");
$stmt->bind_param(
    'issidddddddssssi',
    $empleado_id, $semana_inicio, $semana_fin, $dias_trabajados, $factor_semana, $salario_base,
    $salario_diario, $monto_bruto, $bono, $descuento, $motivo_descuento, $monto_neto,
    $fecha_pago, $metodo_pago, $nota, $usuario_id
);
$stmt->execute();
$pago_id = $stmt->insert_id;
$stmt->close();

// ─── Auditoría ─────────────────────────────────────────────
$detalle = [
    'pago_id'         => $pago_id,
    'empleado_id'     => $empleado_id,
    'empleado'        => $emp['nombre'] . ' ' . $emp['apellido_paterno'],
    'semana'          => $semana_inicio . ' → ' . $semana_fin,
    'dias'            => $dias_trabajados,
    'monto_neto'      => $monto_neto,
    'metodo_pago'     => $metodo_pago,
];
registrar_auditoria($conexion, 'empleado_pagos', $pago_id, 'INSERT', null, $detalle);

$conexion->close();
header("Location: ../$redir&exito=pago_registrado");
exit;
