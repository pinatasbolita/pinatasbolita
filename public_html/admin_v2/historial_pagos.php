<?php
require_once __DIR__ . '/includes/session_init.php';

header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

require_once __DIR__ . '/../conexion.php';

$rol_usuario = $_SESSION['admin_rol'] ?? 'armador';
if ($rol_usuario !== 'superadmin') {
    http_response_code(403);
    echo json_encode(['error' => 'Sin permiso']);
    exit;
}

$empleado_id = intval($_GET['empleado_id'] ?? 0);
if ($empleado_id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'ID inválido']);
    exit;
}

$stmt = $conexion->prepare("
    SELECT id, tipo_pago, anio_correspondiente, semana_inicio, semana_fin,
           dias_trabajados, factor_semana, salario_semanal_base, salario_diario,
           monto_bruto, bono, descuento, motivo_descuento, monto_neto,
           fecha_pago, metodo_pago, nota, created_at
    FROM empleado_pagos
    WHERE empleado_id = ?
      AND deleted_at IS NULL
    ORDER BY fecha_pago DESC, id DESC
    LIMIT 80
");
$stmt->bind_param('i', $empleado_id);
$stmt->execute();
$res = $stmt->get_result();

$pagos = [];
while ($p = $res->fetch_assoc()) {
    $pagos[] = [
        'id'                   => intval($p['id']),
        'tipo_pago'            => $p['tipo_pago'] ?? 'nomina',
        'anio_correspondiente' => $p['anio_correspondiente'] ? intval($p['anio_correspondiente']) : null,
        'semana_inicio'        => $p['semana_inicio'],
        'semana_fin'           => $p['semana_fin'],
        'semana_inicio_fmt'    => date('d/m/Y', strtotime($p['semana_inicio'])),
        'semana_fin_fmt'       => date('d/m/Y', strtotime($p['semana_fin'])),
        'dias_trabajados'      => intval($p['dias_trabajados']),
        'factor_semana'        => floatval($p['factor_semana'] ?? 1.00),
        'salario_diario'       => floatval($p['salario_diario']),
        'salario_diario_fmt'   => number_format((float)$p['salario_diario'], 2),
        'monto_bruto'          => floatval($p['monto_bruto']),
        'bono'                 => floatval($p['bono']),
        'bono_fmt'             => number_format((float)$p['bono'], 2),
        'descuento'            => floatval($p['descuento']),
        'descuento_fmt'        => number_format((float)$p['descuento'], 2),
        'motivo_descuento'     => $p['motivo_descuento'],
        'monto_neto'           => floatval($p['monto_neto']),
        'monto_neto_fmt'       => number_format((float)$p['monto_neto'], 2),
        'fecha_pago'           => $p['fecha_pago'],
        'fecha_pago_fmt'       => date('d/m/Y', strtotime($p['fecha_pago'])),
        'metodo_pago'          => $p['metodo_pago'],
        'nota'                 => $p['nota'],
    ];
}
$stmt->close();
$conexion->close();

echo json_encode(['ok' => true, 'pagos' => $pagos]);
