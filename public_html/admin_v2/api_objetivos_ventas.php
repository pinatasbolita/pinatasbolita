<?php
$modulo = 'objetivos';
require_once __DIR__ . '/includes/guard.php';

date_default_timezone_set('America/Mexico_City');
$db =$conn ?? $conexion ?? $mysqli;
$db->query("SET time_zone = '-06:00'");

header('Content-Type: application/json; charset=utf-8');

const META_MIN_SEMANAL = 253;
const META_OBJ_SEMANAL = 315;
const FACTOR_META_OBJETIVO = META_OBJ_SEMANAL / META_MIN_SEMANAL;

$accion = $_GET['accion'] ?? $_POST['accion'] ?? 'resumen';

if ($_SERVER['REQUEST_METHOD'] === 'POST' &&$accion === 'guardar_metas') {
    $input = json_decode(file_get_contents('php://input'), true);$anio  = isset($input['anio']) ? (int)$input['anio'] : 0;
    $metas = isset($input['metas']) && is_array($input['metas']) ?$input['metas'] : [];

    if ($anio < 2024 || $anio > 2035 || empty($metas)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Datos inválidos para guardar metas.']);
        exit;
    }

    $stmt =$db->prepare("
        INSERT INTO objetivos_venta_mensual
            (anio, mes, tipo_mes, meta_piezas_local, meta_piezas_foraneo, meta_monto, notas)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            tipo_mes = VALUES(tipo_mes),
            meta_piezas_local = VALUES(meta_piezas_local),
            meta_piezas_foraneo = VALUES(meta_piezas_foraneo),
            meta_monto = VALUES(meta_monto),
            notas = VALUES(notas),
            deleted_at = NULL
    ");

    foreach ($metas as $m) {$mes  = (int)($m['mes'] ?? 0);$tipo = in_array($m['tipo_mes'] ?? '', ['Bajo', 'Normal', 'Pico'], true) ?$m['tipo_mes'] : 'Normal';
        $loc  = max(0, (int)($m['meta_piezas_local'] ?? 0));
        $for  = max(0, (int)($m['meta_piezas_foraneo'] ?? 0));
        $mto  = max(0.0, (float)($m['meta_monto'] ?? 0));
        $nota = substr(trim((string)($m['notas'] ?? '')), 0, 255);

        if ($mes < 1 ||$mes > 12) continue;
        $stmt->bind_param("iisiids", $anio,$mes, $tipo,$loc, $for,$mto, $nota);
        $stmt->execute();
    }
    $stmt->close();

    echo json_encode(['ok' => true]);
    exit;
}

if ($accion === 'metas_anuales') {$anio = isset($_GET['anio']) ? (int)$_GET['anio'] : (int)date('Y');
    $stmt =$db->prepare("
        SELECT mes, tipo_mes, meta_piezas_local, meta_piezas_foraneo, meta_monto, COALESCE(notas, '') AS notas
        FROM objetivos_venta_mensual
        WHERE anio = ? AND deleted_at IS NULL
        ORDER BY mes ASC
    ");
    $stmt->bind_param("i", $anio);$stmt->execute();
    $res =$stmt->get_result();

    $porMes = [];
    while ($r = $res->fetch_assoc()) {$porMes[(int)$r['mes']] =$r;
    }
    $stmt->close();

    $lista = [];
    for ($m = 1; $m <= 12; $m++) {
        $lista[] =$porMes[$m] ?? [
            'mes' => $m,
            'tipo_mes' => 'Normal',
            'meta_piezas_local' => 0,
            'meta_piezas_foraneo' => 0,
            'meta_monto' => 0.00,
            'notas' => ''
        ];
    }

    echo json_encode(['ok' => true, 'anio' => $anio, 'metas' =>$lista]);
    exit;
}

// Acción por defecto: resumen mensual + seguimiento semanal Lunes a Domingo
$anio = isset($_GET['anio']) ? (int)$_GET['anio'] : (int)date('Y');$mes  = isset($_GET['mes']) ? (int)$_GET['mes'] : (int)date('n');

if ($anio < 2024 ||$anio > 2035 || $mes < 1 ||$mes > 12) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Periodo inválido.']);
    exit;
}

$stmtObj =$db->prepare("
    SELECT tipo_mes, meta_piezas_local, meta_piezas_foraneo, meta_monto, COALESCE(notas, '') AS notas
    FROM objetivos_venta_mensual
    WHERE anio = ? AND mes = ? AND deleted_at IS NULL
    LIMIT 1
");
$stmtObj->bind_param("ii", $anio,$mes);
$stmtObj->execute();$obj = $stmtObj->get_result()->fetch_assoc() ?: [ 'tipo_mes' => 'Normal', 'meta_piezas_local' => 0, 'meta_piezas_foraneo' => 0, 'meta_monto' => 0.00, 'notas' => '' ];$stmtObj->close();

// Objetivo Mínimo (base guardada) y Meta Objetivo (+30%)
$metaMinLocal   = (int)$obj['meta_piezas_local'];$metaMinForaneo = (int)$obj['meta_piezas_foraneo'];$metaMinTotal   = $metaMinLocal +$metaMinForaneo;
$metaMinMonto   = (float)$obj['meta_monto'];

$metaObjTotal   = (int)round($metaMinTotal * FACTOR_META_OBJETIVO);
$metaObjMonto   = round($metaMinMonto * FACTOR_META_OBJETIVO, 2);

// Construir bloques Lunes-Domingo dentro del periodo (Enero 2027 arranca el lunes 4)
$inicioMes = new DateTime(sprintf('%04d-%02d-01', $anio,$mes));
$finMes    = (clone$inicioMes)->modify('last day of this month');
if ($anio === 2027 &&$mes === 1) {
    $inicioMes = new DateTime('2027-01-04'); }$diasMes = (int)$inicioMes->diff($finMes)->days + 1;
$metaMinTotal   = (int)round(META_MIN_SEMANAL * ($diasMes / 7));
$metaObjTotal   = (int)round(META_OBJ_SEMANAL * ($diasMes / 7));
$metaMinLocal   = $metaMinTotal;
$metaMinForaneo = 0;
$metaMinMonto   = round($metaMinTotal * 322, 2);
$metaObjMonto   = round($metaObjTotal * 322, 2);

$bloques = [];
$cursor  = clone$inicioMes;
while ($cursor <=$finMes) {
    $semIso = (int)$cursor->format('oW');
    if (!isset($bloques[$semIso])) {
        $bloques[$semIso] = [
            'semana_iso' => $semIso,
            'fecha_inicio' => $cursor->format('Y-m-d'),
            'fecha_fin' => $cursor->format('Y-m-d'),
            'dias_en_mes' => 0,
            'meta_local' => 0,
            'meta_foraneo' => 0,
            'meta_min_pzas' => 0,
            'meta_obj_pzas' => 0,
            'meta_monto' => 0.00,
            'folios' => 0,
            'pzas_local' => 0,
            'pzas_foraneo' => 0,
            'pzas_total' => 0,
            'monto_total' => 0.00,
            'precio_promedio' => 0.00,
        ];
    }
    $bloques[$semIso]['fecha_fin'] = $cursor->format('Y-m-d');$bloques[$semIso]['dias_en_mes']++;$cursor->modify('+1 day');
}

// Prorratear Objetivo Mínimo y Meta Objetivo (+30%) por días dentro del mes
$keys = array_keys($bloques);$ultimaKey = end($keys);$acumLoc = $acumFor =$acumObj = 0;
$acumMto = 0.0;

foreach ($bloques as$k => &$b) {$prop = $b['dias_en_mes'] /$diasMes;
    if ($k === $ultimaKey) {$b['meta_local']    = $metaMinLocal -$acumLoc;
        $b['meta_foraneo']  = $metaMinForaneo -$acumFor;
        $b['meta_obj_pzas'] = $metaObjTotal -$acumObj;
        $b['meta_monto']    = round($metaMinMonto -$acumMto, 2);
    } else {
        $b['meta_local']    = (int)round($metaMinLocal * $prop);$b['meta_foraneo']  = (int)round($metaMinForaneo * $prop);
        $b['meta_obj_pzas'] = (int)round($metaObjTotal * $prop);$b['meta_monto']    = round($metaMinMonto * $prop, 2);
        $acumLoc +=$b['meta_local'];
        $acumFor +=$b['meta_foraneo'];
        $acumObj +=$b['meta_obj_pzas'];
        $acumMto +=$b['meta_monto'];
    }
    $b['meta_min_pzas'] = $b['meta_local'] +$b['meta_foraneo'];
}
unset($b);

// Ventas reales agrupadas por YEARWEEK(fecha_venta, 1) (Lunes a Domingo)
$stmtVta =$db->prepare("
    SELECT
        YEARWEEK(v.fecha_venta, 1) AS semana_iso,
        COUNT(v.id) AS folios,
        SUM(CASE WHEN COALESCE(c.tipo_demanda, 'local') = 'foraneo' THEN 0 ELSE v.total_piezas END) AS pzas_local,
        SUM(CASE WHEN c.tipo_demanda = 'foraneo' THEN v.total_piezas ELSE 0 END) AS pzas_foraneo,
        SUM(v.total_piezas) AS pzas_total,
        ROUND(SUM(v.precio_de_venta), 2) AS monto_total
    FROM ventas v
    LEFT JOIN clientes c ON c.id = v.cliente_id
    WHERE DATE(v.fecha_venta) BETWEEN ? AND ?
    GROUP BY YEARWEEK(v.fecha_venta, 1)
");
$fechaIniSql =$inicioMes->format('Y-m-d');
$fechaFinSql =$finMes->format('Y-m-d');
$stmtVta->bind_param("ss", $fechaIniSql, $fechaFinSql);$stmtVta->execute();
$res =$stmtVta->get_result();

$totFolios =$totLoc = $totFor =$totPzas = 0;
$totMonto = 0.0;

while ($r =$res->fetch_assoc()) {
    $sem = (int)$r['semana_iso'];
    if (!isset($bloques[$sem])) continue;

    $bloques[$sem]['folios']       = (int)$r['folios'];
    $bloques[$sem]['pzas_local']   = (int)$r['pzas_local'];$bloques[$sem]['pzas_foraneo'] = (int)$r['pzas_foraneo'];
    $bloques[$sem]['pzas_total']   = (int)$r['pzas_total'];$bloques[$sem]['monto_total']  = (float)$r['monto_total'];
    $bloques[$sem]['precio_promedio'] = $bloques[$sem]['pzas_total'] > 0
        ? round($bloques[$sem]['monto_total'] / $bloques[$sem]['pzas_total'], 2)
        : 0.00;

    $totFolios += $bloques[$sem]['folios'];
    $totLoc    +=$bloques[$sem]['pzas_local'];$totFor    += $bloques[$sem]['pzas_foraneo'];
    $totPzas   +=$bloques[$sem]['pzas_total'];$totMonto  += $bloques[$sem]['monto_total'];
}
$stmtVta->close();

foreach ($bloques as &$b) {
    $b['diferencia_min'] =$b['pzas_total'] - $b['meta_min_pzas'];$b['diferencia_obj'] = $b['pzas_total'] -$b['meta_obj_pzas'];
    $b['avance_min_pct'] =$b['meta_min_pzas'] > 0 ? round(($b['pzas_total'] /$b['meta_min_pzas']) * 100, 1) : 0.0;
    $b['avance_obj_pct'] =$b['meta_obj_pzas'] > 0 ? round(($b['pzas_total'] /$b['meta_obj_pzas']) * 100, 1) : 0.0;
}
unset($b);

$hoy = new DateTime('today');
if ($hoy <$inicioMes) {
    $diasRestantes =$diasMes;
} elseif ($hoy >$finMes) {
    $diasRestantes = 0; } else {$diasRestantes = (int)$hoy->diff($finMes)->days + 1;
}

$faltanMin       = max(0,$metaMinTotal - $totPzas);$faltanObj       = max(0, $metaObjTotal -$totPzas);
$ritmoSemanalMin =$diasRestantes > 0 ? round(($faltanMin / $diasRestantes) * 7, 1) : 0.0;
$ritmoSemanalObj =$diasRestantes > 0 ? round(($faltanObj / $diasRestantes) * 7, 1) : 0.0;
$precioPiso      =$metaMinForaneo > 0 ? 310.50 : 321.86;

echo json_encode([
    'ok' => true,
    'anio' => $anio,
    'mes' => $mes,
    'objetivo' => array_merge($obj, [
        'meta_min_total' => $metaMinTotal,
        'meta_obj_total' => $metaObjTotal,
        'meta_min_monto' => $metaMinMonto,
        'meta_obj_monto' => $metaObjMonto
    ]),
    'resumen' => [
        'folios' => $totFolios,
        'pzas_local' => $totLoc,
        'pzas_foraneo' => $totFor,
        'pzas_total' => $totPzas,
        'monto_total' => round($totMonto, 2),
        'precio_promedio' => $totPzas > 0 ? round($totMonto / $totPzas, 2) : 0.00, 'precio_piso' =>$precioPiso,
        'avance_min_pct' => $metaMinTotal > 0 ? round(($totPzas / $metaMinTotal) * 100, 1) : 0.0, 'avance_obj_pct' =>$metaObjTotal > 0 ? round(($totPzas / $metaObjTotal) * 100, 1) : 0.0,
        'avance_mto_obj_pct' => $metaObjMonto > 0 ? round(($totMonto / $metaObjMonto) * 100, 1) : 0.0, 'faltan_min_pzas' =>$faltanMin,
        'faltan_obj_pzas' => $faltanObj,
        'dias_restantes' => $diasRestantes,
        'ritmo_semanal_min' => $ritmoSemanalMin,
        'ritmo_semanal_obj' => $ritmoSemanalObj
    ],
    'semanas' => array_values($bloques)
]);
