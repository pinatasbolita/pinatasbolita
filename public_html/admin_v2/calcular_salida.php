<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'No autorizado']);
    exit;
}

if (($_SESSION['admin_rol'] ?? 'armador') !== 'superadmin') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Sin permiso']);
    exit;
}

require_once __DIR__ . '/../conexion.php';

function diasVacacionesLFT($anios_cumplidos) {
    $n = max(1, (int)ceil($anios_cumplidos));
    if ($n <= 1) return 12;
    if ($n === 2) return 14;
    if ($n === 3) return 16;
    if ($n === 4) return 18;
    if ($n === 5) return 20;
    if ($n <= 10) return 22;
    if ($n <= 15) return 24;
    if ($n <= 20) return 26;
    if ($n <= 25) return 28;
    if ($n <= 30) return 30;
    return 32;
}

$empleado_id     = intval($_GET['empleado_id'] ?? 0);
$tipo_salida     = $_GET['tipo_salida'] ?? 'renuncia';
$motivo_salida   = $_GET['motivo_salida'] ?? ($tipo_salida === 'liquidacion' ? 'cese' : 'voluntaria');
$observaciones   = trim($_GET['observaciones'] ?? '');
$fecha_salida    = trim($_GET['fecha_salida'] ?? date('Y-m-d'));
$dias_pend_param = $_GET['dias_pendientes'] ?? 'auto';
$vac_tom_param   = $_GET['vacaciones_tomadas'] ?? 'auto';
$incluir_20_dias = intval($_GET['incluir_20_dias'] ?? 0) === 1;
$sm_default      = (intval(substr($fecha_salida, 0, 4)) >= 2027) ? 348.12 : 315.04;
$salario_minimo  = floatval($_GET['salario_minimo'] ?? $sm_default);
if ($salario_minimo <= 0) $salario_minimo = $sm_default;

if ($empleado_id <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_salida)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Parámetros inválidos']);
    exit;
}

$stmt = $conexion->prepare("
    SELECT id, nombre, apellido_paterno, apellido_materno, posicion_actual,
           fecha_ingreso, fecha_salida, tipo_jornada, salario, rfc, curp, numero_seguro
    FROM empleados
    WHERE id = ? AND deleted_at IS NULL
");
$stmt->bind_param('i', $empleado_id);
$stmt->execute();
$emp = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$emp) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Empleado no encontrado']);
    exit;
}

// 1. Salario vigente a la fecha de salida desde empleado_salarios_historial
$stmt = $conexion->prepare("
    SELECT salario_semanal
    FROM empleado_salarios_historial
    WHERE empleado_id = ? AND fecha_inicio <= ?
    ORDER BY fecha_inicio DESC, id DESC
    LIMIT 1
");
$stmt->bind_param('is', $empleado_id, $fecha_salida);
$stmt->execute();
$row_sal = $stmt->get_result()->fetch_assoc();
$stmt->close();

$salario_semanal = $row_sal ? floatval($row_sal['salario_semanal']) : floatval($emp['salario']);
$es_parcial      = ($emp['tipo_jornada'] === 'parcial');
$salario_diario  = round(($salario_semanal / 7) * ($es_parcial ? 0.5 : 1.0), 2);

// 2. Antigüedad y periodos
$fecha_ingreso = $emp['fecha_ingreso'] ?: $fecha_salida;
$dt_ing = new DateTime($fecha_ingreso);
$dt_sal = new DateTime($fecha_salida);
if ($dt_sal < $dt_ing) $dt_sal = clone $dt_ing;

$dias_totales    = (int)$dt_ing->diff($dt_sal)->days + 1;
$anios_exactos   = round($dias_totales / 365.0, 4);
$anio_salida_num = (int)$dt_sal->format('Y');

$inicio_anio = new DateTime($anio_salida_num . '-01-01');
$base_ag     = ($dt_ing > $inicio_anio) ? $dt_ing : $inicio_anio;
$dias_anio   = (int)$base_ag->diff($dt_sal)->days + 1;

$aniv_str = sprintf('%04d-%s', $anio_salida_num, $dt_ing->format('m-d'));
$dt_aniv  = DateTime::createFromFormat('Y-m-d', $aniv_str) ?: clone $dt_ing;
if ($dt_aniv > $dt_sal) $dt_aniv->modify('-1 year');
if ($dt_aniv < $dt_ing) $dt_aniv = clone $dt_ing;
$dias_desde_aniv = (int)$dt_aniv->diff($dt_sal)->days + 1;
$aniv_fecha_str  = $dt_aniv->format('Y-m-d');

// 3. Cruce real BD: última nómina pagada -> días trabajados pendientes
$ultima_semana_fin = null;
$stmt = $conexion->prepare("
    SELECT MAX(semana_fin) AS ult_fin
    FROM empleado_pagos
    WHERE empleado_id = ? AND tipo_pago = 'nomina' AND deleted_at IS NULL AND semana_inicio <= ?
");
$stmt->bind_param('is', $empleado_id, $fecha_salida);
$stmt->execute();
$row_nom = $stmt->get_result()->fetch_assoc();
$stmt->close();

$dias_pendientes_auto = 0;
if (!empty($row_nom['ult_fin'])) {
    $ultima_semana_fin = $row_nom['ult_fin'];
    $dt_ult = new DateTime($ultima_semana_fin);
    if ($dt_sal > $dt_ult) {
        $dias_pendientes_auto = (int)$dt_ult->diff($dt_sal)->days;
    }
}
$dias_pendientes = ($dias_pend_param === 'auto' || $dias_pend_param === '') ? $dias_pendientes_auto : max(0, floatval($dias_pend_param));
$monto_pendientes = round($dias_pendientes * $salario_diario, 2);

// 4. Cruce real BD: aguinaldo pagado en el año (nada, parcial o completo)
$stmt = $conexion->prepare("
    SELECT COALESCE(SUM(monto_neto), 0) AS pagado, COUNT(*) AS num_pagos
    FROM empleado_pagos
    WHERE empleado_id = ? AND tipo_pago = 'aguinaldo' AND deleted_at IS NULL
      AND (anio_correspondiente = ? OR (anio_correspondiente IS NULL AND YEAR(fecha_pago) = ?))
");
$stmt->bind_param('iii', $empleado_id, $anio_salida_num, $anio_salida_num);
$stmt->execute();
$row_ag = $stmt->get_result()->fetch_assoc();
$stmt->close();

$aguinaldo_pagado_bd = round(floatval($row_ag['pagado'] ?? 0), 2);
$aguinaldo_num_pagos = intval($row_ag['num_pagos'] ?? 0);

$dias_aguinaldo_bruto  = round(($dias_anio / 365.0) * 15.0, 2);
$monto_aguinaldo_bruto = round($dias_aguinaldo_bruto * $salario_diario, 2);
$monto_aguinaldo       = max(0.00, round($monto_aguinaldo_bruto - $aguinaldo_pagado_bd, 2));

if ($aguinaldo_pagado_bd <= 0) {
    $ag_estado  = 'pendiente';
    $ag_detalle = $dias_aguinaldo_bruto . ' días (' . $dias_anio . '/365 días del año)';
} elseif ($monto_aguinaldo <= 0.01) {
    $ag_estado  = 'pagado';
    $monto_aguinaldo = 0.00;
    $ag_detalle = 'Cubierto en ' . $anio_salida_num . ' (' . $aguinaldo_num_pagos . ' pago(s) por $' . number_format($aguinaldo_pagado_bd, 2) . ')';
} else {
    $ag_estado  = 'parcial';
    $ag_detalle = 'Proporcional $' . number_format($monto_aguinaldo_bruto, 2) . ' − pagado $' . number_format($aguinaldo_pagado_bd, 2) . ' (' . $aguinaldo_num_pagos . ' pago(s))';
}

// 5. Cruce real BD: vacaciones registradas en empleado_ausencias desde último aniversario
$stmt = $conexion->prepare("
    SELECT fecha_inicio, fecha_fin
    FROM empleado_ausencias
    WHERE empleado_id = ? AND tipo = 'vacaciones' AND deleted_at IS NULL
      AND fecha_fin >= ? AND fecha_inicio <= ?
");
$stmt->bind_param('iss', $empleado_id, $aniv_fecha_str, $fecha_salida);
$stmt->execute();
$res_vac = $stmt->get_result();
$vac_tomadas_auto = 0;
while ($v = $res_vac->fetch_assoc()) {
    $vi = max($aniv_fecha_str, $v['fecha_inicio']);
    $vf = min($fecha_salida, $v['fecha_fin']);
    $vac_tomadas_auto += (int)(new DateTime($vi))->diff(new DateTime($vf))->days + 1;
}
$stmt->close();

$vac_tomadas         = ($vac_tom_param === 'auto' || $vac_tom_param === '') ? $vac_tomadas_auto : max(0, floatval($vac_tom_param));
$dias_vac_tabla      = diasVacacionesLFT($anios_exactos);
$dias_vac_prop       = round(($dias_desde_aniv / 365.0) * $dias_vac_tabla, 2);
$dias_vac_pendientes = max(0, round($dias_vac_prop - $vac_tomadas, 2));
$monto_vacaciones    = round($dias_vac_pendientes * $salario_diario, 2);
$monto_prima_vac     = round($monto_vacaciones * 0.25, 2);

// 6. Indemnización constitucional (90 días - solo liquidación)
$es_liquidacion      = ($tipo_salida === 'liquidacion');
$monto_indemnizacion = $es_liquidacion ? round(90 * $salario_diario, 2) : 0.00;

// 7. Prima de antigüedad (12 días/año, topado a 2×SM)
$aplica_prima_ant = $es_liquidacion || ($anios_exactos >= 15.0);
$tope_prima_dia   = round($salario_minimo * 2, 2);
$base_prima_dia   = min($salario_diario, $tope_prima_dia);
$dias_prima_ant   = $aplica_prima_ant ? round($anios_exactos * 12.0, 2) : 0.00;
$monto_prima_ant  = $aplica_prima_ant ? round($dias_prima_ant * $base_prima_dia, 2) : 0.00;

// 8. 20 días por año (opcional, solo en liquidación)
$dias_20_anio  = ($es_liquidacion && $incluir_20_dias) ? round($anios_exactos * 20.0, 2) : 0.00;
$monto_20_anio = ($es_liquidacion && $incluir_20_dias) ? round($dias_20_anio * $salario_diario, 2) : 0.00;

$total = round(
    $monto_pendientes + $monto_aguinaldo + $monto_vacaciones + $monto_prima_vac +
    $monto_indemnizacion + $monto_prima_ant + $monto_20_anio,
    2
);

$det_pend = $dias_pendientes . ' días × $' . number_format($salario_diario, 2);
if ($ultima_semana_fin) $det_pend .= ' (últ. nómina al ' . $ultima_semana_fin . ')';

$det_vac = $dias_vac_pendientes . ' días (prop. ' . $dias_vac_prop . ' − tomadas ' . $vac_tomadas . '; tabla LFT ' . $dias_vac_tabla . ' d/año)';

$conceptos = [
    ['clave' => 'dias_pendientes', 'nombre' => 'Días trabajados pendientes',   'detalle' => $det_pend, 'monto' => $monto_pendientes],
    ['clave' => 'aguinaldo',       'nombre' => 'Aguinaldo proporcional',       'detalle' => $ag_detalle, 'monto' => $monto_aguinaldo],
    ['clave' => 'vacaciones',      'nombre' => 'Vacaciones proporcionales',    'detalle' => $det_vac, 'monto' => $monto_vacaciones],
    ['clave' => 'prima_vac',       'nombre' => 'Prima vacacional (25%)',       'detalle' => '25% sobre vacaciones pendientes', 'monto' => $monto_prima_vac],
    ['clave' => 'indemnizacion',   'nombre' => 'Indemnización constitucional', 'detalle' => $es_liquidacion ? '90 días de salario (3 meses)' : 'No aplica en finiquito', 'monto' => $monto_indemnizacion],
    ['clave' => 'prima_ant',       'nombre' => 'Prima de antigüedad',          'detalle' => $aplica_prima_ant ? ($dias_prima_ant . ' días × $' . number_format($base_prima_dia, 2) . ' (tope 2×SM)') : 'Aplica solo con 15+ años en renuncia', 'monto' => $monto_prima_ant],
    ['clave' => 'veinte_dias',     'nombre' => '20 días por año (opcional)',   'detalle' => ($es_liquidacion && $incluir_20_dias) ? ($dias_20_anio . ' días × $' . number_format($salario_diario, 2)) : 'No incluido', 'monto' => $monto_20_anio],
];

// Aplicar ajustes o exclusiones negociadas (si vienen en ?ajustes=JSON)
$ajustes_raw = $_GET['ajustes'] ?? '';
$ajustes = $ajustes_raw ? json_decode($ajustes_raw, true) : [];
if (!is_array($ajustes)) $ajustes = [];

$total_final = 0.00;
foreach ($conceptos as &$item) {
    $clave = $item['clave'];
    $item['monto_calc'] = $item['monto'];
    $item['activo'] = ($item['monto'] > 0);
    if (isset($ajustes[$clave]) && is_array($ajustes[$clave])) {
        $act = !empty($ajustes[$clave]['activo']);
        $item['activo'] = $act;
        if (!$act) {
            $item['monto'] = 0.00;
            $item['detalle'] .= ' (Excluido por acuerdo)';
        } elseif (isset($ajustes[$clave]['monto'])) {
            $nuevo = max(0, round(floatval($ajustes[$clave]['monto']), 2));
            if (abs($nuevo - $item['monto_calc']) >= 0.01) {
                $item['monto'] = $nuevo;
                $item['detalle'] .= ' (Ajustado por acuerdo)';
            }
        }
    }
    if ($item['activo']) {
        $total_final += $item['monto'];
    }
}
unset($item);
$total = round($total_final, 2);

echo json_encode([
    'ok' => true,
    'empleado' => [
        'id' => intval($emp['id']),
        'nombre' => trim($emp['nombre'] . ' ' . $emp['apellido_paterno'] . ' ' . ($emp['apellido_materno'] ?? '')),
        'puesto' => $emp['posicion_actual'] ?? '',
        'fecha_ingreso' => $fecha_ingreso,
        'tipo_jornada' => $emp['tipo_jornada'],
        'es_parcial' => $es_parcial,
        'rfc' => $emp['rfc'] ?? '',
        'curp' => $emp['curp'] ?? '',
        'numero_seguro' => $emp['numero_seguro'] ?? '',
    ],
    'parametros' => [
        'tipo_salida' => $tipo_salida,
        'motivo_salida' => $motivo_salida,
        'observaciones' => $observaciones,
        'fecha_salida' => $fecha_salida,
        'salario_semanal' => $salario_semanal,
        'salario_diario' => $salario_diario,
        'salario_minimo' => $salario_minimo,
        'anios_exactos' => round($anios_exactos, 2),
        'dias_totales' => $dias_totales,
        'dias_anio' => $dias_anio,
        'dias_desde_aniv' => $dias_desde_aniv,
        'dias_vac_tabla' => $dias_vac_tabla,
        'ultima_semana_fin' => $ultima_semana_fin,
        'dias_pendientes_auto' => $dias_pendientes_auto,
        'vac_tomadas_auto' => $vac_tomadas_auto,
        'aguinaldo_estado' => $ag_estado,
        'aguinaldo_pagado_bd' => $aguinaldo_pagado_bd,
    ],
    'conceptos' => $conceptos,
    'total' => $total,
]);
