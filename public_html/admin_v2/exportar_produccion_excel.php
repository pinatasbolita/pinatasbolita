<?php
// exportar_produccion_excel.php
require_once __DIR__ . '/../conexion.php'; 

header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=Produccion_" . date('Y-m-d') . ".xls");
header("Pragma: no-cache");
header("Expires: 0");

$buscar    = trim($_GET['buscar'] ?? '');
$armador_f = intval($_GET['armador'] ?? 0);
$prior_f   = $_GET['prioridad'] ?? '';

$fecha_f      = $_GET['fecha'] ?? 'semana';
$dia_f        = trim($_GET['fecha_dia'] ?? '');
$mes_f        = intval($_GET['fecha_mes'] ?? date('n'));
$ano_f        = intval(($fecha_f === 'mes' && isset($_GET['fecha_ano_mes'])) ? $_GET['fecha_ano_mes'] : ($_GET['fecha_ano'] ?? date('Y')));
$fecha_inicio = trim($_GET['fecha_inicio'] ?? '');
$fecha_fin    = trim($_GET['fecha_fin'] ?? '');

// ─── Armar la consulta SQL ──────────────────────────────────
$where  = ["pa.deleted_at IS NULL"];
$params = [];
$types  = '';

if ($buscar !== '') {
    $where[]  = "(p.nombre LIKE ? OR u.nombre LIKE ?)";
    $like     = '%' . $buscar . '%';
    $params[] = $like;
    $params[] = $like;
    $types   .= 'ss';
}
if ($armador_f > 0) {
    $where[]  = "pa.usuario_id = ?";
    $params[] = $armador_f;
    $types   .= 'i';
}
if ($prior_f !== '' && in_array($prior_f, ['Urgente', 'Normal'], true)) {
    $where[]  = "pa.prioridad = ?";
    $params[] = $prior_f;
    $types   .= 's';
}
$where[] = "(u.activo = 1 OR u.id IS NULL)";

// ─── Lógica de Fechas (Semana Lunes a Domingo con modo 1) ───
$fecha_condicion = "";
$fecha_params    = [];
$fecha_types     = "";

if ($fecha_f === 'semana') {
    $fecha_condicion = "YEARWEEK(COALESCE(pa.fecha_fin, pa.fecha_asignacion), 1) = YEARWEEK(CURDATE(), 1)";
} elseif ($fecha_f === 'dia' && $dia_f !== '') {
    $fecha_condicion = "DATE(COALESCE(pa.fecha_fin, pa.fecha_asignacion)) = ?";
    $fecha_params[]  = $dia_f;
    $fecha_types    .= 's';
} elseif ($fecha_f === 'mes') {
    $fecha_condicion = "MONTH(COALESCE(pa.fecha_fin, pa.fecha_asignacion)) = ? AND YEAR(COALESCE(pa.fecha_fin, pa.fecha_asignacion)) = ?";
    $fecha_params[]  = $mes_f;
    $fecha_params[]  = $ano_f;
    $fecha_types    .= 'ii';
} elseif ($fecha_f === 'ano') {
    $fecha_condicion = "YEAR(COALESCE(pa.fecha_fin, pa.fecha_asignacion)) = ?";
    $fecha_params[]  = $ano_f;
    $fecha_types    .= 'i';
} elseif ($fecha_f === 'rango') {
    $condiciones_rango = [];
    if ($fecha_inicio !== '') {
        $condiciones_rango[] = "DATE(COALESCE(pa.fecha_fin, pa.fecha_asignacion)) >= ?";
        $fecha_params[]      = $fecha_inicio;
        $fecha_types        .= 's';
    }
    if ($fecha_fin !== '') {
        $condiciones_rango[] = "DATE(COALESCE(pa.fecha_fin, pa.fecha_asignacion)) <= ?";
        $fecha_params[]      = $fecha_fin;
        $fecha_types        .= 's';
    }
    if (!empty($condiciones_rango)) {
        $fecha_condicion = implode(' AND ', $condiciones_rango);
    }
}

if ($fecha_condicion !== '') {
    $where[] = $fecha_condicion;
    $params  = array_merge($params, $fecha_params);
    $types  .= $fecha_types;
}

$where_sql = 'WHERE ' . implode(' AND ', $where);

$sql = "
    SELECT pa.*,
           p.nombre AS producto_nombre,
           u.nombre AS armador_nombre
    FROM produccion_asignaciones pa
    LEFT JOIN productos p ON pa.producto_id = p.id
    LEFT JOIN usuarios u ON pa.usuario_id = u.id
    $where_sql
    ORDER BY DATE(pa.fecha_asignacion) ASC, p.nombre ASC
";

$stmt = $conexion->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$resultado = $stmt->get_result();
$stmt->close();

$por_armador = [];
while ($a = $resultado->fetch_assoc()) {
    $uid = intval($a['usuario_id'] ?? 0);
    $key = $uid . '|' . ($a['armador_nombre'] ?? 'Sin asignar');
    if (!isset($por_armador[$key])) {
        $por_armador[$key] = ['armador_nombre' => $a['armador_nombre'] ?? 'Sin asignar', 'pendientes' => [], 'completadas' => []];
    }
    if (($a['estatus'] ?? 'Pendiente') === 'Completado') $por_armador[$key]['completadas'][] = $a;
    else $por_armador[$key]['pendientes'][] = $a;
}

// Ordenar tareas: 1) Fecha ascendente (Y-m-d), 2) Alfabéticamente por personaje (A-Z)
$ordenarTareas = function($a, $b) {
    $fa = date('Y-m-d', strtotime($a['fecha_asignacion']));
    $fb = date('Y-m-d', strtotime($b['fecha_asignacion']));
    $cmpFecha = strcmp($fa, $fb);
    if ($cmpFecha !== 0) {
        return $cmpFecha;
    }
    return strcasecmp($a['producto_nombre'] ?? '', $b['producto_nombre'] ?? '');
};

foreach ($por_armador as $k => &$grp) {
    usort($grp['pendientes'], $ordenarTareas);
    usort($grp['completadas'], $ordenarTareas);
}
unset($grp);

uasort($por_armador, function($x, $y) { return strcasecmp($x['armador_nombre'], $y['armador_nombre']); });

$meses = [1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'];

$lunes_sem   = date('d/m/Y', strtotime('monday this week'));
$domingo_sem = date('d/m/Y', strtotime('sunday this week'));

$titulo_semana = "Producción (Filtrada)";
if ($fecha_f === 'semana') $titulo_semana = "Producción de la Semana Actual ($lunes_sem al $domingo_sem)";
elseif ($fecha_f === 'mes') $titulo_semana = "Producción de " . ($meses[$mes_f] ?? '') . " " . $ano_f;
elseif ($fecha_f === 'ano') $titulo_semana = "Producción del Año " . $ano_f;
elseif ($fecha_f === 'dia' && $dia_f !== '') $titulo_semana = "Producción del Día " . date('d/m/Y', strtotime($dia_f));
elseif ($fecha_f === 'rango' && ($fecha_inicio !== '' || $fecha_fin !== '')) {
    $ini_txt = $fecha_inicio !== '' ? date('d/m/Y', strtotime($fecha_inicio)) : 'Inicio';
    $fin_txt = $fecha_fin !== '' ? date('d/m/Y', strtotime($fecha_fin)) : 'Hoy';
    $titulo_semana = "Producción del " . $ini_txt . " al " . $fin_txt;
} elseif ($fecha_f === 'todo') $titulo_semana = "Historial General de Producción";

function diasDesdeExcel($fechaInicio, $fechaFin = null) {
    if (!$fechaInicio) return 0;
    $d1 = new DateTime(date('Y-m-d', strtotime($fechaInicio)));
    $d2 = $fechaFin ? new DateTime(date('Y-m-d', strtotime($fechaFin))) : new DateTime(date('Y-m-d'));
    if ($d2 < $d1) return 0;
    return $d1->diff($d2)->days;
}
?>

<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <style>
        table { border-collapse: collapse; font-family: Arial, sans-serif; font-size: 12px; width: 100%; }
        th, td { border: 1px solid #cbd5e1; padding: 8px; text-align: center; }
        th { background-color: #f1f5f9; font-weight: bold; color: #334155; }
        .titulo { font-size: 18px; font-weight: bold; text-align: left; padding-bottom: 20px; }
        .armador { font-size: 16px; font-weight: bold; color: #db2777; text-align: left; padding-top: 15px; }
        .sub-pend { font-size: 14px; font-weight: bold; color: #d97706; text-align: left; padding-top: 10px; }
        .sub-comp { font-size: 14px; font-weight: bold; color: #059669; text-align: left; padding-top: 20px; }
        .urgente { color: #dc2626; font-weight: bold; }
        .total-row td { font-weight: bold; background-color: #f8fafc; }
        .left { text-align: left; }
        .check { font-size: 16px; color: #059669; }
    </style>
</head>
<body>

    <div class="titulo"><?= $titulo_semana ?></div>

    <?php if (!empty($por_armador)): ?>
        <?php foreach ($por_armador as $grp): ?>
            
            <div class="armador"><?= htmlspecialchars($grp['armador_nombre']) ?></div>

            <div class="sub-pend">Tareas Pendientes (<?= count($grp['pendientes']) ?>)</div>
            <?php if (count($grp['pendientes']) > 0): ?>
                <table>
                    <thead><tr><th>Personaje</th><th>Piezas</th><th>Prioridad</th><th>Fecha de Asignación</th><th>Días Transcurridos</th><th>Completada</th></tr></thead>
                    <tbody>
                        <?php $total_piezas_pend = 0; foreach ($grp['pendientes'] as $a): $total_piezas_pend += intval($a['cantidad']); $dias = diasDesdeExcel($a['fecha_asignacion']); $prioridad_class = ($a['prioridad'] === 'Urgente') ? 'urgente' : ''; ?>
                            <tr>
                                <td class="left"><?= htmlspecialchars($a['producto_nombre'] ?? 'Producto eliminado') ?></td>
                                <td><?= intval($a['cantidad']) ?></td>
                                <td class="<?= $prioridad_class ?>"><?= htmlspecialchars($a['prioridad'] ?? 'Normal') ?></td>
                                <td><?= date('d/m/Y', strtotime($a['fecha_asignacion'])) ?></td>
                                <td><?= $dias ?></td>
                                <td>☐</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr class="total-row"><td class="left">Total de Piezas</td><td><?= $total_piezas_pend ?></td><td colspan="4"></td></tr></tfoot>
                </table>
            <?php else: ?><table><tr><td class="left">No hay tareas pendientes.</td></tr></table><?php endif; ?>

            <div class="sub-comp">Tareas Completadas (<?= count($grp['completadas']) ?>)</div>
            <?php if (count($grp['completadas']) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Personaje</th>
                            <th>Piezas</th>
                            <th>Prioridad</th>
                            <th>Fecha de Asignación</th>
                            <th>Fecha de Terminación</th>
                            <th>Días que Tomó</th>
                            <th>Completada</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $total_piezas_comp = 0; foreach ($grp['completadas'] as $a):
                            $total_piezas_comp += intval($a['cantidad']);
                            $dias_tomo = diasDesdeExcel($a['fecha_asignacion'], $a['fecha_fin']);
                            $fecha_term_txt = !empty($a['fecha_fin']) ? date('d/m/Y', strtotime($a['fecha_fin'])) : '—';
                            $prioridad_class = ($a['prioridad'] === 'Urgente') ? 'urgente' : '';
                        ?>
                            <tr>
                                <td class="left"><?= htmlspecialchars($a['producto_nombre'] ?? 'Producto eliminado') ?></td>
                                <td><?= intval($a['cantidad']) ?></td>
                                <td class="<?= $prioridad_class ?>"><?= htmlspecialchars($a['prioridad'] ?? 'Normal') ?></td>
                                <td><?= date('d/m/Y', strtotime($a['fecha_asignacion'])) ?></td>
                                <td><?= $fecha_term_txt ?></td>
                                <td><?= $dias_tomo ?></td>
                                <td class="check">✔</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr class="total-row"><td class="left">Total de Piezas</td><td><?= $total_piezas_comp ?></td><td colspan="5"></td></tr></tfoot>
                </table>
            <?php else: ?><table><tr><td class="left">No hay tareas completadas.</td></tr></table><?php endif; ?>
            <br>
        <?php endforeach; ?>
    <?php else: ?>
        <div>No hay datos de producción que coincidan con los filtros.</div>
    <?php endif; ?>
</body>
</html>