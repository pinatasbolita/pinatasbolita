<?php
require_once __DIR__ . '/includes/guard.php';
// Módulo Producción — admin_v2 (vista Acordeón + Tablas por Armador)

if (!in_array($rol_usuario, ['superadmin', 'admin', 'armador'], true)) {
    echo '<div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded-xl">No tienes permiso para ver este módulo.</div>';
    return;
}

$es_armador = ($rol_usuario === 'armador');
$usuario_actual_id = intval($_SESSION['admin_id'] ?? 0);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];
$hoy_ymd    = date('Y-m-d');
$vista_prod = ($_GET['vista'] ?? 'semanal') === 'detallada' ? 'detallada' : 'semanal';
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
<div class="inline-flex rounded-xl bg-white border border-slate-200 p-1 shadow-sm">
    <a href="index.php?modulo=produccion&vista=semanal" class="px-4 py-2 rounded-lg text-xs font-bold transition <?= $vista_prod === 'semanal' ? 'text-white' : 'text-slate-600 hover:text-slate-900' ?>" style="<?= $vista_prod === 'semanal' ? 'background-color:#D90D98;' : '' ?>"><i class="fa-solid fa-calendar-week mr-1.5"></i>Plan Semanal</a>
    <a href="index.php?modulo=produccion&vista=detallada" class="px-4 py-2 rounded-lg text-xs font-bold transition <?= $vista_prod === 'detallada' ? 'text-white' : 'text-slate-600 hover:text-slate-900' ?>" style="<?= $vista_prod === 'detallada' ? 'background-color:#6a0973;' : '' ?>"><i class="fa-solid fa-list-check mr-1.5"></i>Vista Detallada</a>
</div>
<?php if (in_array($rol_usuario, ['superadmin', 'admin'], true)): ?>
<a href="reporte_produccion_semanal.php?semana=<?= urlencode($_GET['semana'] ?? date('Y-m-d')) ?>" target="_blank" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold text-white shadow-sm hover:opacity-90 transition" style="background-color:#6a0973;"><i class="fa-solid fa-file-lines"></i> Reporte Semanal</a>
<?php endif; ?>
</div>
<?php
if ($vista_prod === 'semanal') {
    include __DIR__ . '/produccion_semanal.php';
    return;
}


// ─── Captura de Filtros ─────────────────────────────────────
$buscar    = trim($_GET['buscar'] ?? '');
$armador_f = intval($_GET['armador'] ?? 0);
if ($es_armador && $usuario_actual_id > 0) {
    $armador_f = $usuario_actual_id;
}
$prior_f   = $_GET['prioridad'] ?? '';

$fecha_f      = $_GET['fecha'] ?? 'semana'; // Default: semana actual (Lunes a Domingo)
$dia_f        = trim($_GET['fecha_dia'] ?? '');
$mes_f        = intval($_GET['fecha_mes'] ?? date('n'));
$ano_f        = intval(($fecha_f === 'mes' && isset($_GET['fecha_ano_mes'])) ? $_GET['fecha_ano_mes'] : ($_GET['fecha_ano'] ?? date('Y')));
$fecha_inicio = trim($_GET['fecha_inicio'] ?? '');
$fecha_fin    = trim($_GET['fecha_fin'] ?? '');

// ─── WHERE Base (Filtros comunes con parámetros seguros) ────
$where  = ['pa.deleted_at IS NULL'];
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

$sem_param = trim($_GET['semana'] ?? '');
$ts_sem_base = preg_match('/^\d{4}-\d{2}-\d{2}$/', $sem_param) ? strtotime($sem_param) : strtotime('today');
$ts_sem_lun  = strtotime('-' . (intval(date('N', $ts_sem_base)) - 1) . ' days', $ts_sem_base);
$sem_ini_ymd = date('Y-m-d', $ts_sem_lun);
$sem_fin_ymd = date('Y-m-d', strtotime('+6 days', $ts_sem_lun));
$sem_ant_ymd = date('Y-m-d', strtotime('-7 days', $ts_sem_lun));
$sem_sig_ymd = date('Y-m-d', strtotime('+7 days', $ts_sem_lun));
$sem_hoy_ymd = date('Y-m-d', strtotime('-' . (intval(date('N')) - 1) . ' days'));
if ($fecha_f === 'semana') {
    $fecha_condicion = "DATE(COALESCE(pa.fecha_fin, pa.fecha_asignacion)) BETWEEN ? AND ?";
    $fecha_params[]  = $sem_ini_ymd;
    $fecha_params[]  = $sem_fin_ymd;
    $fecha_types    .= 'ss';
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

$where_sql_main = 'WHERE ' . implode(' AND ', $where);

// ─── Consulta Principal (Tabla) ─────────────────────────────
$sql = "
    SELECT pa.*,
           p.nombre AS producto_nombre,
           p.img AS producto_img,
           p.cantidad_disponible AS stock_actual,
           u.nombre AS armador_nombre
    FROM produccion_asignaciones pa
    LEFT JOIN productos p ON pa.producto_id = p.id
    LEFT JOIN usuarios u ON pa.usuario_id = u.id
    $where_sql_main
    ORDER BY DATE(pa.fecha_asignacion) ASC, p.nombre ASC
";
$stmt = $conexion->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$resultado = $stmt->get_result();
$stmt->close();

// ─── Agrupación y Cálculos ──────────────────────────────────
$por_armador = [];
while ($a = $resultado->fetch_assoc()) {
    $uid = intval($a['usuario_id'] ?? 0);
    $key = $uid . '|' . ($a['armador_nombre'] ?? 'Sin asignar');

    if (!isset($por_armador[$key])) {
        $por_armador[$key] = [
            'usuario_id'     => $uid,
            'armador_nombre' => $a['armador_nombre'] ?? 'Sin asignar',
            'pendientes'     => [],
            'completadas'    => [],
        ];
    }

    if (($a['estatus'] ?? 'Pendiente') === 'Completado') {
        $por_armador[$key]['completadas'][] = $a;
    } else {
        $por_armador[$key]['pendientes'][] = $a;
    }
}

foreach ($por_armador as $k => $grp) {
    $piezas_pend = 0;
    foreach ($grp['pendientes'] as $pp) $piezas_pend += intval($pp['cantidad']);
    $personajes_pend = count($grp['pendientes']);

    $piezas_comp = 0;
    foreach ($grp['completadas'] as $cc) $piezas_comp += intval($cc['cantidad']);
    $personajes_comp = count($grp['completadas']);

    $por_armador[$k]['piezas_pendientes']      = $piezas_pend;
    $por_armador[$k]['personajes_pendientes']  = $personajes_pend;
    $por_armador[$k]['piezas_completadas']     = $piezas_comp;
    $por_armador[$k]['personajes_completados'] = $personajes_comp;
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

uasort($por_armador, function($x, $y) {
    $nx = $x['armador_nombre'];
    $ny = $y['armador_nombre'];
    if ($nx === 'Sin asignar' && $ny !== 'Sin asignar') return 1;
    if ($ny === 'Sin asignar' && $nx !== 'Sin asignar') return -1;
    return strcasecmp($nx, $ny);
});

// ─── KPIs (sincronizados exactamente con los filtros activos) ───
function obtenerValorKpi($conexion, $sql, $types = '', $params = []) {
    $stmt = $conexion->prepare($sql);
    if (!$stmt) return 0;
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return intval($res['n'] ?? 0);
}

$kpi = [
    'pendientes'                => 0,
    'urgentes'                  => 0,
    'completadas_semana'        => 0,
    'armadores_activos'         => 0,
    'piezas_pendientes'         => 0,
    'piezas_urgentes'           => 0,
    'piezas_completadas_semana' => 0
];

$where_kpi = implode(' AND ', $where);
$query_kpi = "FROM produccion_asignaciones pa LEFT JOIN productos p ON pa.producto_id = p.id LEFT JOIN usuarios u ON pa.usuario_id = u.id WHERE $where_kpi";

$kpi['pendientes']                = obtenerValorKpi($conexion, "SELECT COUNT(*) AS n $query_kpi AND pa.estatus = 'Pendiente'", $types, $params);
$kpi['urgentes']                  = obtenerValorKpi($conexion, "SELECT COUNT(*) AS n $query_kpi AND pa.estatus = 'Pendiente' AND pa.prioridad = 'Urgente'", $types, $params);
$kpi['piezas_pendientes']         = obtenerValorKpi($conexion, "SELECT COALESCE(SUM(pa.cantidad), 0) AS n $query_kpi AND pa.estatus = 'Pendiente'", $types, $params);
$kpi['piezas_urgentes']           = obtenerValorKpi($conexion, "SELECT COALESCE(SUM(pa.cantidad), 0) AS n $query_kpi AND pa.estatus = 'Pendiente' AND pa.prioridad = 'Urgente'", $types, $params);
$kpi['completadas_semana']        = obtenerValorKpi($conexion, "SELECT COUNT(*) AS n $query_kpi AND pa.estatus = 'Completado'", $types, $params);
$kpi['piezas_completadas_semana'] = obtenerValorKpi($conexion, "SELECT COALESCE(SUM(pa.cantidad), 0) AS n $query_kpi AND pa.estatus = 'Completado'", $types, $params);
$kpi['armadores_activos']         = obtenerValorKpi($conexion, "SELECT COUNT(DISTINCT pa.usuario_id) AS n $query_kpi AND pa.estatus = 'Pendiente'", $types, $params);

// ─── Catálogos y Utilidades ─────────────────────────────────
$meses = [1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'];

$armadores_lista = [];
$r = $conexion->query("SELECT id, nombre FROM usuarios WHERE rol = 'armador' AND activo = 1 AND deleted_at IS NULL ORDER BY nombre ASC");
if ($r) { while ($u = $r->fetch_assoc()) $armadores_lista[] = $u; }

$productos_lista = [];
$r = $conexion->query("SELECT id, nombre, cantidad_disponible FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC");
if ($r) { while ($p = $r->fetch_assoc()) $productos_lista[] = $p; }

function prioridadInfo($prio) {
    switch ($prio) {
        case 'Urgente': return ['bg-red-100 text-red-700 border-red-200', 'fa-fire', 'Urgente'];
        case 'Baja':    return ['bg-slate-100 text-slate-600 border-slate-200', 'fa-flag', 'Normal'];
        default:        return ['bg-blue-100 text-blue-700 border-blue-200', 'fa-flag', 'Normal'];
    }
}

function diasDesde($fechaInicio, $fechaFin = null) {
    if (!$fechaInicio) return 0;
    $d1 = new DateTime(date('Y-m-d', strtotime($fechaInicio)));
    $d2 = $fechaFin ? new DateTime(date('Y-m-d', strtotime($fechaFin))) : new DateTime(date('Y-m-d'));
    if ($d2 < $d1) return 0;
    return $d1->diff($d2)->days;
}

$exito = $_GET['exito'] ?? '';
$error = $_GET['error'] ?? '';

// Rango exacto de la semana actual (Lunes a Domingo)
$meses_cortos = [1=>'Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
$lunes_sem   = date('d/m/Y', $ts_sem_lun);
$domingo_sem = date('d/m/Y', strtotime($sem_fin_ymd));
$titulo_sem_estandar = 'Semana del ' . date('d', $ts_sem_lun) . ' ' . $meses_cortos[intval(date('n', $ts_sem_lun))]
                     . ' al ' . date('d', strtotime($sem_fin_ymd)) . ' ' . $meses_cortos[intval(date('n', strtotime($sem_fin_ymd)))]
                     . ' ' . date('Y', strtotime($sem_fin_ymd));

// Título dinámico
$titulo_semana = "Producción (Filtrada)";
if ($fecha_f === 'semana') $titulo_semana = $titulo_sem_estandar;
elseif ($fecha_f === 'mes') $titulo_semana = "Producción de " . ($meses[$mes_f] ?? '') . " " . $ano_f;
elseif ($fecha_f === 'ano') $titulo_semana = "Producción del Año " . $ano_f;
elseif ($fecha_f === 'dia' && $dia_f !== '') $titulo_semana = "Producción del Día " . date('d/m/Y', strtotime($dia_f));
elseif ($fecha_f === 'rango' && ($fecha_inicio !== '' || $fecha_fin !== '')) {
    $ini_txt = $fecha_inicio !== '' ? date('d/m/Y', strtotime($fecha_inicio)) : 'Inicio';
    $fin_txt = $fecha_fin !== '' ? date('d/m/Y', strtotime($fecha_fin)) : 'Hoy';
    $titulo_semana = "Producción del " . $ini_txt . " al " . $fin_txt;
} elseif ($fecha_f === 'todo') $titulo_semana = "Historial General de Producción";
?>

<?php if ($exito === 'asignacion_creada'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i><div class="text-sm font-semibold">Asignación creada correctamente.</div>
    </div>
<?php elseif ($exito === 'asignacion_editada'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i><div class="text-sm font-semibold">Asignación actualizada.</div>
    </div>
<?php elseif ($exito === 'asignacion_eliminada'): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-trash text-amber-600 text-xl"></i><div class="text-sm font-semibold">Asignación eliminada.</div>
    </div>
<?php elseif ($error !== ''):
    $errores_prod = [
        'datos_invalidos' => 'Datos incompletos. Verifica que hayas seleccionado producto, armador y cantidad.',
        'no_encontrada'   => 'Asignación no encontrada.',
        'fecha_pasada'    => 'No se permite asignar ni mover una tarea a una fecha anterior al día de hoy.',
        'fecha_invalida'  => 'La fecha seleccionada no es válida.',
        'motivo_invalido' => 'Selecciona un motivo válido para eliminar la asignación.',
    ];
    $msg_error = $errores_prod[$error] ?? $error;
?>
    <div class="bg-red-50 border border-red-200 text-red-800 p-4 rounded-2xl mb-5 flex items-start gap-3">
        <i class="fa-solid fa-circle-exclamation text-red-600 text-xl mt-0.5"></i>
        <div class="text-sm font-semibold"><?= htmlspecialchars($msg_error) ?></div>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/recordatorio_produccion.php'; ?>
<!-- ENCABEZADO ESTANDARIZADO + NAVEGACIÓN SEMANAL + KPIs -->
<div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl md:text-2xl font-black text-slate-900"><?= htmlspecialchars($titulo_semana) ?></h2>
            <p class="text-xs text-slate-500 mt-0.5">Vista detallada de tareas por armador (Lunes a Domingo)</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <div class="inline-flex items-center gap-1.5 bg-slate-50 p-1 rounded-xl border border-slate-200">
                <a href="index.php?modulo=produccion&vista=detallada&fecha=semana&semana=<?= urlencode($sem_ant_ymd) ?>" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-white hover:bg-slate-100 text-xs font-bold text-slate-700 whitespace-nowrap transition">
                    <i class="fa-solid fa-chevron-left text-[10px]"></i> Anterior
                </a>
                <a href="index.php?modulo=produccion&vista=detallada&fecha=semana&semana=<?= urlencode($sem_hoy_ymd) ?>" class="inline-flex items-center px-4 py-2 rounded-lg text-xs font-bold text-white whitespace-nowrap shadow-sm hover:opacity-90 transition" style="background-color:#6a0973;">
                    Semana actual
                </a>
                <a href="index.php?modulo=produccion&vista=detallada&fecha=semana&semana=<?= urlencode($sem_sig_ymd) ?>" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-white hover:bg-slate-100 text-xs font-bold text-slate-700 whitespace-nowrap transition">
                    Siguiente <i class="fa-solid fa-chevron-right text-[10px]"></i>
                </a>
            </div>
            <?php if (!$es_armador): ?>
            <span class="hidden sm:inline-block h-6 w-px bg-slate-200 mx-1"></span>
            <a href="exportar_produccion_excel.php?<?= http_build_query($_GET) ?>" target="_blank" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs whitespace-nowrap shadow-sm transition">
                <i class="fa-solid fa-file-excel"></i> Excel
            </a>
            <button onclick="abrirModalProduccion()" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-white font-bold text-xs whitespace-nowrap shadow-sm hover:opacity-90 transition" style="background-color:#D90D98;">
                <i class="fa-solid fa-plus"></i> Asignar
            </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="grid gap-2.5 mt-3 pt-3 border-t border-slate-100" style="grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));">
        <div class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between gap-2">
            <div>
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Pendientes</div>
                <div class="text-[11px] font-semibold text-slate-500"><?= number_format($kpi['piezas_pendientes']) ?> pzas</div>
            </div>
            <div class="text-lg font-black text-amber-600 num"><?= number_format($kpi['pendientes']) ?></div>
        </div>
        <div class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between gap-2">
            <div>
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Urgentes</div>
                <div class="text-[11px] font-semibold text-red-400"><?= number_format($kpi['piezas_urgentes']) ?> pzas</div>
            </div>
            <div class="text-lg font-black text-red-600 num"><?= number_format($kpi['urgentes']) ?></div>
        </div>
        <div class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between gap-2">
            <div>
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Completadas</div>
                <div class="text-[11px] font-semibold text-emerald-600"><?= number_format($kpi['piezas_completadas_semana']) ?> pzas</div>
            </div>
            <div class="text-lg font-black text-emerald-600 num"><?= number_format($kpi['completadas_semana']) ?></div>
        </div>
        <div class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between gap-2">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Armadores Activos</div>
            <div class="text-lg font-black num" style="color:#6a0973;"><?= number_format($kpi['armadores_activos']) ?></div>
        </div>
    </div>
</div>

<!-- FILTROS -->
<form method="GET" action="index.php" class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200 mb-5">
    <input type="hidden" name="modulo" value="produccion">
        <input type="hidden" name="vista" value="detallada">
        <?php if (!empty($_GET['semana'])): ?><input type="hidden" name="semana" value="<?= htmlspecialchars($_GET['semana']) ?>"><?php endif; ?>
    <input type="hidden" name="prioridad" id="filtro-prior" value="<?= htmlspecialchars($prior_f) ?>">
    <div class="flex flex-wrap gap-2 mb-3">
        <?php $chips_prio = [['', 'Todas', 'bg-slate-800 text-white', 'bg-slate-100 text-slate-700 hover:bg-slate-200'], ['Urgente', 'Urgentes', 'bg-red-600 text-white', 'bg-red-50 text-red-700 hover:bg-red-100'], ['Normal', 'Normales', 'bg-blue-600 text-white', 'bg-blue-50 text-blue-700 hover:bg-blue-100']]; foreach ($chips_prio as $c): $val = $c[0]; $lbl = $c[1]; $activo = ($prior_f === $val); ?>
            <button type="button" onclick="document.getElementById('filtro-prior').value='<?= $val ?>'; this.form.submit();" class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $activo ? $c[2] : $c[3] ?>"><?= $lbl ?></button>
        <?php endforeach; ?>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs mb-3">
        <div class="lg:col-span-1"><label class="block font-bold text-slate-600 mb-1">Buscar</label><input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>" placeholder="🔍 Producto o armador..." class="w-full border border-slate-200 rounded-lg px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none"></div>
        <?php if (!$es_armador): ?>
        <div>
            <label class="block font-bold text-slate-600 mb-1">Armador</label>
            <select name="armador" class="w-full border border-slate-200 rounded-lg px-3 py-2 bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                <option value="0">Todos</option>
                <?php foreach ($armadores_lista as $arm): ?><option value="<?= $arm['id'] ?>" <?= $armador_f === intval($arm['id']) ? 'selected' : '' ?>><?= htmlspecialchars($arm['nombre']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div>
            <label class="block font-bold text-slate-600 mb-1">Periodo</label>
            <select name="fecha" id="filtro-fecha" class="w-full border border-slate-200 rounded-lg px-3 py-2 bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none" onchange="toggleFechas()">
                <option value="semana" <?= $fecha_f === 'semana' ? 'selected' : '' ?>>Semana Actual (Lun-Dom)</option>
                <option value="todo" <?= $fecha_f === 'todo' ? 'selected' : '' ?>>Todo el Historial</option>
                <option value="dia" <?= $fecha_f === 'dia' ? 'selected' : '' ?>>Día Específico</option>
                <option value="mes" <?= $fecha_f === 'mes' ? 'selected' : '' ?>>Mes Específico</option>
                <option value="ano" <?= $fecha_f === 'ano' ? 'selected' : '' ?>>Año Específico</option>
                <option value="rango" <?= $fecha_f === 'rango' ? 'selected' : '' ?>>Rango de Fechas</option>
            </select>
        </div>
        <div id="div-fecha-dia" class="<?= $fecha_f === 'dia' ? '' : 'hidden' ?>"><label class="block font-bold text-slate-600 mb-1">Día</label><input type="date" name="fecha_dia" value="<?= htmlspecialchars($dia_f) ?>" class="w-full border border-slate-200 rounded-lg px-3 py-2"></div>
        <div id="div-fecha-mes" class="<?= $fecha_f === 'mes' ? '' : 'hidden' ?>">
            <label class="block font-bold text-slate-600 mb-1">Mes / Año</label>
            <div class="flex gap-1">
                <select name="fecha_mes" class="w-full border border-slate-200 rounded-lg px-2 py-2 bg-white"><?php for($i=1; $i<=12; $i++): ?><option value="<?= $i ?>" <?= $mes_f == $i ? 'selected' : '' ?>><?= $meses[$i] ?></option><?php endfor; ?></select>
                <select name="fecha_ano_mes" class="w-full border border-slate-200 rounded-lg px-2 py-2 bg-white"><?php for($i=date('Y'); $i>=date('Y')-5; $i--): ?><option value="<?= $i ?>" <?= $ano_f == $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select>
            </div>
        </div>
        <div id="div-fecha-ano" class="<?= $fecha_f === 'ano' ? '' : 'hidden' ?>"><label class="block font-bold text-slate-600 mb-1">Año</label><select name="fecha_ano" class="w-full border border-slate-200 rounded-lg px-3 py-2 bg-white"><?php for($i=date('Y'); $i>=date('Y')-5; $i--): ?><option value="<?= $i ?>" <?= $ano_f == $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
        <div id="div-fecha-rango" class="sm:col-span-2 lg:col-span-2 <?= $fecha_f === 'rango' ? '' : 'hidden' ?>">
            <label class="block font-bold text-slate-600 mb-1">Rango de Fechas</label>
            <div class="flex items-center gap-2">
                <input type="date" name="fecha_inicio" value="<?= htmlspecialchars($fecha_inicio) ?>" class="w-full border border-slate-200 rounded-lg px-3 py-2">
                <span class="text-slate-400 font-bold">a</span>
                <input type="date" name="fecha_fin" value="<?= htmlspecialchars($fecha_fin) ?>" class="w-full border border-slate-200 rounded-lg px-3 py-2">
            </div>
        </div>
    </div>
    <div class="flex justify-end gap-2 mt-3">
        <a href="index.php?modulo=produccion&vista=detallada" class="inline-flex items-center justify-center px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-600 transition">Limpiar</a>
        <button type="submit" class="px-4 py-2 bg-slate-800 hover: text-white font-bold text-xs rounded-lg transition hover:opacity-90" style="background-color:#6a0973;"><i class="fa-solid fa-magnifying-glass"></i> Filtrar</button>
    </div>
</form>

<!-- Acordeón desplegable por armador con tablas detalladas -->
<?php if (!empty($por_armador)): ?>
    <div id="acordeon-produccion" class="space-y-4 mb-8">
        <?php foreach ($por_armador as $key => $grp):
            $uid = $grp['usuario_id'];
            $num_pend = count($grp['pendientes']);
            $num_comp = count($grp['completadas']);
            $total = $num_pend + $num_comp;
            $slug = 'arm-' . $uid;
            $inicial = mb_strtoupper(mb_substr($grp['armador_nombre'], 0, 1));
        ?>
            <div class="acordeon-grupo bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden"
                 data-slug="<?= $slug ?>">

                <!-- Encabezado clicable del Armador -->
                <div role="button" tabindex="0"
                     onclick="toggleGrupoProd('<?= $slug ?>', this)"
                     onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault(); toggleGrupoProd('<?= $slug ?>', this);}"
                     class="acordeon-header cursor-pointer w-full flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 px-5 py-4 hover:bg-slate-50 transition select-none">

                    <div class="flex items-center gap-3 min-w-0 flex-1">
                        <span class="acordeon-chevron w-8 h-8 flex items-center justify-center rounded-xl bg-pink-50 text-pink-600 transition-transform duration-200 shrink-0">
                            <i class="fa-solid fa-chevron-right text-xs"></i>
                        </span>
                        <div class="w-11 h-11 rounded-xl bg-pink-600 text-white flex items-center justify-center font-black text-base shrink-0 shadow-sm">
                            <?= $inicial ?>
                        </div>
                        <div class="min-w-0">
                            <div class="font-black text-slate-900 text-base truncate">
                                <?= htmlspecialchars($grp['armador_nombre']) ?>
                            </div>
                            <div class="text-xs text-slate-500 font-semibold mt-0.5">
                                <?= $total ?> tarea<?= $total === 1 ? '' : 's' ?> en este periodo · Haz clic para desplegar
                            </div>
                        </div>
                    </div>

                    <!-- Resumen de carga del Armador -->
                    <div class="flex flex-wrap items-center justify-end gap-2.5 w-full sm:w-auto sm:shrink-0">
                        <?php if ($num_pend > 0): ?>
                            <div class="flex flex-col items-end">
                                <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-amber-100 text-amber-800 text-xs sm:text-sm font-bold">
                                    <i class="fa-solid fa-hourglass-half"></i>
                                    <span><?= $grp['personajes_pendientes'] ?> personaje<?= $grp['personajes_pendientes'] === 1 ? '' : 's' ?></span>
                                    <span class="text-amber-400">·</span>
                                    <span><?= $grp['piezas_pendientes'] ?> pieza<?= $grp['piezas_pendientes'] === 1 ? '' : 's' ?></span>
                                </div>
                                <span class="text-[11px] text-amber-600 font-semibold mt-0.5">por armar</span>
                            </div>
                        <?php endif; ?>

                        <?php if ($num_comp > 0): ?>
                            <div class="flex flex-col items-end">
                                <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-100 text-emerald-800 text-xs sm:text-sm font-bold">
                                    <i class="fa-solid fa-circle-check"></i>
                                    <span><?= $grp['personajes_completados'] ?> personaje<?= $grp['personajes_completados'] === 1 ? '' : 's' ?></span>
                                    <span class="text-emerald-400">·</span>
                                    <span><?= $grp['piezas_completadas'] ?> pieza<?= $grp['piezas_completadas'] === 1 ? '' : 's' ?></span>
                                </div>
                                <span class="text-[11px] text-emerald-600 font-semibold mt-0.5">completados</span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Contenido desplegable (Tablas de Pendientes y Completadas) -->
                <div class="acordeon-body hidden border-t border-slate-200 p-5 bg-white">

                    <!-- PENDIENTES -->
                    <h4 class="text-lg font-bold text-amber-600 mb-2">Tareas Pendientes (<?= $num_pend ?>)</h4>
                    <?php if ($num_pend > 0): ?>
                        <div class="overflow-x-auto mb-6">
                            <table class="w-full text-sm text-left border-collapse">
                                <thead class="bg-slate-100 text-slate-700">
                                    <tr>
                                        <th class="p-3 border-b">Personaje</th>
                                        <th class="p-3 border-b text-center">Piezas</th>
                                        <th class="p-3 border-b text-center">Prioridad</th>
                                        <th class="p-3 border-b text-center">Fecha de Asignación</th>
                                        <th class="p-3 border-b text-center">Días Transcurridos</th>
                                        <th class="p-3 border-b text-center">Completada</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    <?php foreach ($grp['pendientes'] as $a): $dias = diasDesde($a['fecha_asignacion']); ?>
                                        <tr class="hover:bg-slate-50">
                                            <td class="p-3 font-bold text-slate-800 flex items-center gap-2"><?php if (!empty($a['producto_img'])): ?><img src="<?= htmlspecialchars($a['producto_img']) ?>" class="w-8 h-8 rounded-md object-cover border"><?php endif; ?><?= htmlspecialchars($a['producto_nombre'] ?? 'Producto eliminado') ?></td>
                                            <td class="p-3 text-center font-semibold"><?= intval($a['cantidad']) ?></td>
                                            <td class="p-3 text-center <?= ($a['prioridad'] === 'Urgente') ? 'text-red-600 font-bold' : 'text-slate-600' ?>"><?= htmlspecialchars($a['prioridad'] ?? 'Normal') ?></td>
                                            <td class="p-3 text-center"><?= date('d/m/Y', strtotime($a['fecha_asignacion'])) ?></td>
                                            <td class="p-3 text-center"><?= $dias ?></td>
                                            <td class="p-3 text-center flex justify-center gap-1">
                                                <?php if (!$es_armador): ?>
                                                    <button onclick="completarAsignacion(<?= intval($a['id']) ?>, <?= htmlspecialchars(json_encode($a['producto_nombre'] ?? ''), ENT_QUOTES) ?>, <?= intval($a['cantidad']) ?>)" class="px-3 py-1 bg-emerald-500 text-white font-bold rounded text-xs hover:bg-emerald-600">Completar</button>
                                                    <button onclick="abrirModalEditarProduccion(<?= htmlspecialchars(json_encode(['id' => intval($a['id']), 'usuario_id' => intval($a['usuario_id']), 'producto_id' => intval($a['producto_id']), 'cantidad' => intval($a['cantidad']), 'prioridad' => $a['prioridad'], 'fecha_asignacion' => date('Y-m-d', strtotime($a['fecha_asignacion']))], JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)" class="px-2 py-1 bg-blue-100 text-blue-600 rounded text-xs hover:bg-blue-200"><i class="fa-solid fa-pen"></i></button>
                                                    <button onclick='abrirModalEliminar(<?= htmlspecialchars(json_encode(["id" => intval($a["id"]), "producto" => $a["producto_nombre"] ?? "Producto eliminado", "cantidad" => intval($a["cantidad"]), "armador" => $a["armador_nombre"] ?? "Sin asignar"], JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)' class="px-2 py-1 bg-red-100 text-red-600 rounded text-xs hover:bg-red-200"><i class="fa-solid fa-trash"></i></button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot><tr class="bg-slate-50 font-bold"><td colspan="1" class="p-3 text-right">Total de Piezas</td><td class="p-3 text-center"><?= $grp['piezas_pendientes'] ?></td><td colspan="4"></td></tr></tfoot>
                            </table>
                        </div>
                    <?php else: ?><p class="text-sm text-slate-500 mb-6 italic">No hay tareas pendientes.</p><?php endif; ?>

                    <!-- COMPLETADAS -->
                    <h4 class="text-lg font-bold text-emerald-600 mb-2">Tareas Completadas (<?= $num_comp ?>)</h4>
                    <?php if ($num_comp > 0): ?>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm text-left border-collapse">
                                <thead class="bg-emerald-50 text-emerald-800">
                                    <tr>
                                        <th class="p-3 border-b">Personaje</th>
                                        <th class="p-3 border-b text-center">Piezas</th>
                                        <th class="p-3 border-b text-center">Prioridad</th>
                                        <th class="p-3 border-b text-center">Fecha de Asignación</th>
                                        <th class="p-3 border-b text-center">Fecha de Terminación</th>
                                        <th class="p-3 border-b text-center">Días que Tomó</th>
                                        <th class="p-3 border-b text-center">Completada</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    <?php foreach ($grp['completadas'] as $a):
                                        $dias_tomo = diasDesde($a['fecha_asignacion'], $a['fecha_fin']);
                                        $fecha_term_txt = !empty($a['fecha_fin']) ? date('d/m/Y', strtotime($a['fecha_fin'])) : '—';
                                    ?>
                                        <tr class="hover:bg-slate-50">
                                            <td class="p-3 font-bold text-slate-800 flex items-center gap-2"><?php if (!empty($a['producto_img'])): ?><img src="<?= htmlspecialchars($a['producto_img']) ?>" class="w-8 h-8 rounded-md object-cover border"><?php endif; ?><?= htmlspecialchars($a['producto_nombre'] ?? 'Producto eliminado') ?></td>
                                            <td class="p-3 text-center font-semibold"><?= intval($a['cantidad']) ?></td>
                                            <td class="p-3 text-center <?= ($a['prioridad'] === 'Urgente') ? 'text-red-600 font-bold' : 'text-slate-600' ?>"><?= htmlspecialchars($a['prioridad'] ?? 'Normal') ?></td>
                                            <td class="p-3 text-center"><?= date('d/m/Y', strtotime($a['fecha_asignacion'])) ?></td>
                                            <td class="p-3 text-center text-emerald-700 font-semibold"><?= $fecha_term_txt ?></td>
                                            <td class="p-3 text-center font-semibold"><?= $dias_tomo ?></td>
                                            <td class="p-3 text-center text-emerald-600 font-semibold"><i class="fa-solid fa-square-check text-lg"></i></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot><tr class="bg-emerald-50 font-bold"><td colspan="1" class="p-3 text-right">Total de Piezas</td><td class="p-3 text-center"><?= $grp['piezas_completadas'] ?></td><td colspan="5"></td></tr></tfoot>
                            </table>
                        </div>
                    <?php else: ?><p class="text-sm text-slate-500 italic">No hay tareas completadas en este periodo.</p><?php endif; ?>

                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="bg-white p-12 rounded-2xl shadow-sm border border-slate-200 text-center max-w-2xl mx-auto mb-5"><div class="w-20 h-20 bg-slate-100 text-slate-400 rounded-full flex items-center justify-center text-3xl mx-auto mb-4"><i class="fa-solid fa-hammer"></i></div><h2 class="text-xl font-bold text-slate-800 mb-2">Sin asignaciones</h2><p class="text-sm text-slate-500 mb-6">No hay tareas de producción que coincidan con los filtros.</p><button onclick="abrirModalProduccion()" class="inline-flex items-center gap-2 px-5 py-3 bg-pink-600 hover:bg-pink-700 text-white font-bold text-sm rounded-xl transition shadow-sm"><i class="fa-solid fa-plus"></i> Nueva asignación</button></div>
<?php endif; ?>

<!-- ================== MODALES Y SCRIPTS ================== -->
<div id="modal-produccion" class="hidden fixed inset-0 z-50"><div class="absolute inset-0 /50 hover:opacity-90" style="background-color:#6a0973;" onclick="cerrarModalProduccion()"></div><div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none"><div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg pointer-events-auto"><div class="h-14 px-5 border-b border-slate-200 flex items-center justify-between"><div><h3 id="prod-modal-titulo" class="font-black text-slate-900 text-base">Nueva asignación</h3><p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Producción</p></div><button onclick="cerrarModalProduccion()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition"><i class="fa-solid fa-xmark"></i></button></div><form method="POST" action="guardar_produccion.php" class="p-5 space-y-4"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>"><input type="hidden" name="accion" id="prod-accion" value="crear"><input type="hidden" name="id" id="prod-id" value=""><div><label class="block font-bold text-slate-700 text-xs mb-1">Producto *</label><select name="producto_id" id="prod-producto" required class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none"><option value="">-- Selecciona un producto --</option><?php foreach ($productos_lista as $p): ?><option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['nombre']) ?> (stock: <?= intval($p['cantidad_disponible']) ?>)</option><?php endforeach; ?></select></div><div><label class="block font-bold text-slate-700 text-xs mb-1">Armador *</label><select name="usuario_id" id="prod-armador" required class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none"><option value="">-- Selecciona un armador --</option><?php foreach ($armadores_lista as $arm): ?><option value="<?= $arm['id'] ?>"><?= htmlspecialchars($arm['nombre']) ?></option><?php endforeach; ?></select></div><div><label class="block font-bold text-slate-700 text-xs mb-1">Cantidad de piezas *</label><input type="number" min="1" name="cantidad" id="prod-cantidad" required placeholder="Ej. 10" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none"></div><div><label class="block font-bold text-slate-700 text-xs mb-1">Fecha de Asignación *</label><input type="date" name="fecha_asignacion" id="prod-fecha" min="<?= $hoy_ymd ?>" required class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none"><p class="text-[10px] text-slate-400 mt-1">Solo se permiten fechas iguales o posteriores al día de hoy.</p></div><div><label class="block font-bold text-slate-700 text-xs mb-1">Prioridad *</label><div class="grid grid-cols-2 gap-3"><label class="cursor-pointer"><input type="radio" name="prioridad" value="Normal" class="peer sr-only" checked><div class="px-3 py-3 rounded-xl border-2 border-slate-200 peer-checked:border-blue-500 peer-checked:bg-blue-50 transition text-center"><i class="fa-solid fa-flag text-blue-500 text-base mb-1"></i><div class="text-xs font-bold text-blue-700">Normal</div></div></label><label class="cursor-pointer"><input type="radio" name="prioridad" value="Urgente" class="peer sr-only"><div class="px-3 py-3 rounded-xl border-2 border-slate-200 peer-checked:border-red-500 peer-checked:bg-red-50 transition text-center"><i class="fa-solid fa-fire text-red-500 text-base mb-1"></i><div class="text-xs font-bold text-red-700">Urgente</div></div></label></div></div><div class="flex gap-2 pt-2"><button type="button" onclick="cerrarModalProduccion()" class="px-5 py-2.5 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">Cancelar</button><button type="submit" class="flex-1 py-2.5 bg-pink-600 hover:bg-pink-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider"><i class="fa-solid fa-floppy-disk"></i> <span id="prod-modal-btn-texto">Crear asignación</span></button></div></form></div></div></div>
<div id="modal-reasignar" class="hidden fixed inset-0 z-50"><div class="absolute inset-0 /50 hover:opacity-90" style="background-color:#6a0973;" onclick="cerrarModalReasignar()"></div><div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none"><div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg pointer-events-auto"><div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between"><div><h3 class="font-black text-slate-900 text-base"><i class="fa-solid fa-shuffle text-red-600"></i> Reasignar tareas</h3><p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider" id="reasig-nombre">—</p></div><button onclick="cerrarModalReasignar()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition"><i class="fa-solid fa-xmark"></i></button></div><div class="p-5 space-y-4"><div class="bg-red-50 border border-red-200 rounded-xl p-3"><div class="text-[10px] font-extrabold text-red-700 uppercase tracking-wider mb-1">Tareas a reasignar</div><div class="flex items-center gap-3 text-red-800"><div><div class="text-xl md:text-2xl font-black" id="reasig-tareas">0</div><div class="text-[10px] font-bold uppercase">tareas</div></div><div class="text-red-300 text-xl">·</div><div><div class="text-xl md:text-2xl font-black" id="reasig-piezas">0</div><div class="text-[10px] font-bold uppercase">piezas</div></div></div></div><div><label class="block font-bold text-slate-700 text-xs mb-2">Reasignar a:</label><div class="space-y-2" id="reasig-destinos"></div></div></div><div class="border-t border-slate-200 p-4 bg-slate-50 flex gap-2"><button type="button" onclick="cerrarModalReasignar()" class="px-5 py-3 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">Cancelar</button><button type="button" id="reasig-submit" onclick="ejecutarReasignacion()" class="flex-1 py-3 bg-red-600 hover:bg-red-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider"><i class="fa-solid fa-shuffle"></i> Reasignar tareas</button></div></div></div></div>
<div id="modal-eliminar" class="hidden fixed inset-0 z-50"><div class="absolute inset-0 /50 hover:opacity-90" style="background-color:#6a0973;" onclick="cerrarModalEliminar()"></div><div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none"><div class="bg-white rounded-2xl shadow-2xl w-full max-w-md pointer-events-auto"><div class="h-14 px-5 border-b border-slate-200 flex items-center justify-between"><div><h3 class="font-black text-slate-900 text-base"><i class="fa-solid fa-trash text-red-600"></i> Eliminar asignación</h3><p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Se guardará en el historial</p></div><button onclick="cerrarModalEliminar()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition"><i class="fa-solid fa-xmark"></i></button></div><form method="POST" action="guardar_produccion.php" class="p-5 space-y-4"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" id="elim-id" value=""><div class="bg-slate-50 border border-slate-200 rounded-xl p-3 text-xs space-y-1"><div><strong class="text-slate-500">Producto:</strong> <span id="elim-producto" class="font-bold text-slate-800">—</span></div><div><strong class="text-slate-500">Cantidad:</strong> <span id="elim-cantidad" class="font-bold text-slate-800">—</span> piezas</div><div><strong class="text-slate-500">Armador:</strong> <span id="elim-armador" class="font-bold text-slate-800">—</span></div></div><div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs flex items-start gap-2"><i class="fa-solid fa-circle-info text-amber-600 mt-0.5"></i><div class="text-amber-800">La asignación se ocultará del tablero, pero quedará en el historial de auditoría para consulta.</div></div><div><label class="block font-bold text-slate-700 text-xs mb-2">Motivo de la eliminación *</label><div class="space-y-2"><label class="cursor-pointer block"><input type="radio" name="motivo_eliminacion" value="Cancelación de asignación" class="peer sr-only" required><div class="flex items-center gap-3 px-3 py-2.5 rounded-xl border-2 border-slate-200 peer-checked:border-red-500 peer-checked:bg-red-50 transition"><i class="fa-solid fa-ban text-slate-400 peer-checked:text-red-600"></i><div><div class="font-bold text-slate-800 text-xs">Cancelación de asignación</div><div class="text-[10px] text-slate-500">El trabajo ya no aplica</div></div></div></label><label class="cursor-pointer block"><input type="radio" name="motivo_eliminacion" value="Cambio en la producción" class="peer sr-only"><div class="flex items-center gap-3 px-3 py-2.5 rounded-xl border-2 border-slate-200 peer-checked:border-red-500 peer-checked:bg-red-50 transition"><i class="fa-solid fa-arrows-rotate text-slate-400"></i><div><div class="font-bold text-slate-800 text-xs">Cambio en la producción</div><div class="text-[10px] text-slate-500">Se modificó el diseño, cantidad o armador</div></div></div></label></div></div><div><label class="block font-bold text-slate-700 text-xs mb-1">Nota <span class="text-slate-400 font-normal">(opcional)</span></label><textarea name="nota_eliminacion" id="elim-nota" rows="2" maxlength="500" placeholder="Agrega contexto adicional si es necesario..." class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs focus:ring-2 focus:ring-pink-500 focus:outline-none"></textarea></div><div class="flex gap-2 pt-2"><button type="button" onclick="cerrarModalEliminar()" class="px-5 py-2.5 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">Cancelar</button><button type="submit" class="flex-1 py-2.5 bg-red-600 hover:bg-red-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider"><i class="fa-solid fa-trash"></i> Eliminar asignación</button></div></form></div></div></div>

<script>
    const HOY_SERVIDOR = '<?= $hoy_ymd ?>';

    function toggleFechas() {
        var periodo = document.getElementById('filtro-fecha').value;
        document.getElementById('div-fecha-dia').classList.add('hidden');
        document.getElementById('div-fecha-mes').classList.add('hidden');
        document.getElementById('div-fecha-ano').classList.add('hidden');
        document.getElementById('div-fecha-rango').classList.add('hidden');
        if (periodo === 'dia') document.getElementById('div-fecha-dia').classList.remove('hidden');
        else if (periodo === 'mes') document.getElementById('div-fecha-mes').classList.remove('hidden');
        else if (periodo === 'ano') document.getElementById('div-fecha-ano').classList.remove('hidden');
        else if (periodo === 'rango') document.getElementById('div-fecha-rango').classList.remove('hidden');
    }
    document.addEventListener('DOMContentLoaded', toggleFechas);

    function abrirModalProduccion() {
        document.getElementById('prod-modal-titulo').textContent = 'Nueva asignación';
        document.getElementById('prod-modal-btn-texto').textContent = 'Crear asignación';
        document.getElementById('prod-accion').value = 'crear';
        document.getElementById('prod-id').value = '';
        document.getElementById('prod-producto').value = '';
        document.getElementById('prod-armador').value = '';
        document.getElementById('prod-cantidad').value = '';

        const inputFecha = document.getElementById('prod-fecha');
        inputFecha.min = HOY_SERVIDOR;
        inputFecha.value = HOY_SERVIDOR;

        document.querySelector('input[name="prioridad"][value="Normal"]').checked = true;
        document.getElementById('modal-produccion').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function abrirModalEditarProduccion(a) {
        document.getElementById('prod-modal-titulo').textContent = 'Editar asignación';
        document.getElementById('prod-modal-btn-texto').textContent = 'Guardar cambios';
        document.getElementById('prod-accion').value = 'editar';
        document.getElementById('prod-id').value = a.id || '';
        document.getElementById('prod-producto').value = a.producto_id || '';
        document.getElementById('prod-armador').value = a.usuario_id || '';
        document.getElementById('prod-cantidad').value = a.cantidad || '';

        const inputFecha = document.getElementById('prod-fecha');
        const fechaOrig = a.fecha_asignacion || HOY_SERVIDOR;
        inputFecha.min = (fechaOrig < HOY_SERVIDOR) ? fechaOrig : HOY_SERVIDOR;
        inputFecha.value = fechaOrig;

        const radio = document.querySelector('input[name="prioridad"][value="' + (a.prioridad || 'Normal') + '"]');
        if (radio) radio.checked = true;
        document.getElementById('modal-produccion').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function cerrarModalProduccion() { document.getElementById('modal-produccion').classList.add('hidden'); document.body.style.overflow = ''; }

    function completarAsignacion(id, producto, cantidad) { if (!confirm('¿Marcar "' + producto + '" × ' + cantidad + ' como COMPLETADO?\n\nSe sumarán ' + cantidad + ' piezas al stock del producto.')) return; enviarAccionProduccion(id, 'completar'); }
    function reabrirAsignacion(id, producto) { if (!confirm('¿Reabrir "' + producto + '"?\n\nSe restará del stock lo que se había sumado.')) return; enviarAccionProduccion(id, 'reabrir'); }

    function enviarAccionProduccion(id, accion) {
        const fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>'); fd.append('id', id); fd.append('accion', accion);
        document.querySelectorAll('button').forEach(b => b.disabled = true);
        fetch('produccion_acciones.php', { method: 'POST', body: fd })
            .then(r => r.json()).then(data => {
                if (data.ok) recargarManteniendoEstado();
                else { alert('Error: ' + (data.error || 'desconocido')); document.querySelectorAll('button').forEach(b => b.disabled = false); }
            }).catch(err => { alert('Error de red: ' + err.message); document.querySelectorAll('button').forEach(b => b.disabled = false); });
    }

    let _reasigOrigen = 0;
    function abrirModalReasignar(uid, nombre, numTareas, numPiezas) {
        _reasigOrigen = uid;
        document.getElementById('reasig-nombre').textContent = 'Armador: ' + nombre;
        document.getElementById('reasig-tareas').textContent = numTareas;
        document.getElementById('reasig-piezas').textContent = numPiezas;
        fetch('listar_armadores_activos.php?origen_id=' + uid).then(r => r.json()).then(data => {
            if (!data.ok) { alert('Error: ' + (data.error || 'desconocido')); return; }
            let html = '';
            data.armadores.forEach(a => {
                html += '<label class="cursor-pointer block"><input type="radio" name="reasig-destino" value="' + a.id + '" class="peer sr-only">';
                html += '<div class="flex items-center justify-between px-3 py-2 rounded-xl border-2 border-slate-200 peer-checked:border-red-500 peer-checked:bg-red-50 transition"><div class="flex items-center gap-2">';
                html += '<div class="w-8 h-8 rounded-lg bg-pink-600 text-white flex items-center justify-center font-black text-xs">' + a.inicial + '</div><div>';
                html += '<div class="font-bold text-slate-800 text-sm">' + a.nombre + '</div><div class="text-[10px] text-slate-500">' + a.carga_actual + ' pendientes actualmente</div></div></div>';
                html += '<i class="fa-solid fa-circle-check text-slate-200 peer-checked:text-red-500"></i></div></label>';
            });
            html += '<label class="cursor-pointer block"><input type="radio" name="reasig-destino" value="distribuir" class="peer sr-only">';
            html += '<div class="flex items-center justify-between px-3 py-2 rounded-xl border-2 border-slate-200 peer-checked:border-purple-500 peer-checked:bg-purple-50 transition"><div class="flex items-center gap-2">';
            html += '<div class="w-8 h-8 rounded-lg bg-purple-600 text-white flex items-center justify-center font-black text-xs"><i class="fa-solid fa-people-group"></i></div><div>';
            html += '<div class="font-bold text-purple-800 text-sm">Distribuir equitativamente</div><div class="text-[10px] text-purple-500">Repartir por menor carga</div></div></div>';
            html += '<i class="fa-solid fa-circle-check text-slate-200 peer-checked:text-purple-500"></i></div></label>';
            document.getElementById('reasig-destinos').innerHTML = html;
            const primero = document.querySelector('input[name="reasig-destino"]');
            if (primero) primero.checked = true;
        }).catch(err => { document.getElementById('reasig-destinos').innerHTML = '<div class="text-red-600 text-xs p-2">Error de red</div>'; });
        document.getElementById('modal-reasignar').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function cerrarModalReasignar() { document.getElementById('modal-reasignar').classList.add('hidden'); document.body.style.overflow = ''; }

    function ejecutarReasignacion() {
        const seleccionado = document.querySelector('input[name="reasig-destino"]:checked');
        if (!seleccionado) { alert('Selecciona a quién reasignar'); return; }
        const btn = document.getElementById('reasig-submit'); const origHTML = btn.innerHTML;
        btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Reasignando...';
        const fd = new FormData(); fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>'); fd.append('origen_id', _reasigOrigen); fd.append('destino', seleccionado.value);
        fetch('reasignar_produccion.php', { method: 'POST', body: fd }).then(r => r.json()).then(data => {
            if (data.ok) { alert(data.mensaje); recargarManteniendoEstado(); }
            else { alert('Error: ' + (data.error || 'desconocido')); btn.disabled = false; btn.innerHTML = origHTML; }
        }).catch(err => { alert('Error de red: ' + err.message); btn.disabled = false; btn.innerHTML = origHTML; });
    }

    function abrirModalEliminar(a) {
        document.getElementById('elim-id').value = a.id || '';
        document.getElementById('elim-producto').textContent = a.producto || '—';
        document.getElementById('elim-cantidad').textContent = a.cantidad || '0';
        document.getElementById('elim-armador').textContent = a.armador || '—';
        document.getElementById('elim-nota').value = '';
        document.querySelectorAll('input[name="motivo_eliminacion"]').forEach(r => r.checked = false);
        document.getElementById('modal-eliminar').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function cerrarModalEliminar() { document.getElementById('modal-eliminar').classList.add('hidden'); document.body.style.overflow = ''; }

    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { cerrarModalProduccion(); cerrarModalReasignar(); cerrarModalEliminar(); } });

    // ─── Acordeón desplegable por armador ─────────────────────
    const LS_KEY_PROD = 'prod_acordeon_abiertos_v2';

    function getAbiertosProd() {
        try {
            const raw = localStorage.getItem(LS_KEY_PROD);
            return raw ? JSON.parse(raw) : [];
        } catch(e) { return []; }
    }

    function setAbiertosProd(arr) {
        try { localStorage.setItem(LS_KEY_PROD, JSON.stringify(arr)); } catch(e) {}
    }

    function toggleGrupoProd(slug, btn) {
        const grupo = btn.closest('.acordeon-grupo');
        const body = grupo.querySelector('.acordeon-body');
        const chevron = grupo.querySelector('.acordeon-chevron');
        const abierto = !body.classList.contains('hidden');

        if (abierto) {
            body.classList.add('hidden');
            chevron.style.transform = '';
            let abiertos = getAbiertosProd().filter(s => s !== slug);
            setAbiertosProd(abiertos);
        } else {
            body.classList.remove('hidden');
            chevron.style.transform = 'rotate(90deg)';
            let abiertos = getAbiertosProd();
            if (!abiertos.includes(slug)) abiertos.push(slug);
            setAbiertosProd(abiertos);
        }
    }

    // Al cargar: si filtraste por un armador específico (o solo hay 1), se abre solo; si no, respeta lo que dejaste abierto
    (function initAcordeonProd() {
        const abiertos = getAbiertosProd();
        const grupos = document.querySelectorAll('.acordeon-grupo');
        const soloUnArmador = (grupos.length === 1);

        grupos.forEach(g => {
            const slug = g.dataset.slug;
            const body = g.querySelector('.acordeon-body');
            const chevron = g.querySelector('.acordeon-chevron');
            const debeAbrir = soloUnArmador || abiertos.includes(slug);

            if (debeAbrir) {
                body.classList.remove('hidden');
                chevron.style.transform = 'rotate(90deg)';
            }
        });
    })();
</script>