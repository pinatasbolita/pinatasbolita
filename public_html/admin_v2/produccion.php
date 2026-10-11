<?php
require_once __DIR__ . '/includes/guard.php';
// Módulo Producción — admin_v2 (vista Kanban)
// Espera: $conexion, $rol_usuario, $nombre_usuario, $modulo

if (!in_array($rol_usuario, ['superadmin', 'admin', 'armador'], true)) {
    echo '<div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded-xl">No tienes permiso para ver este módulo.</div>';
    return;
}

// Si es armador, solo ve SUS tareas (modo lectura)
$es_armador = ($rol_usuario === 'armador');
$usuario_actual_id = intval($_SESSION['admin_id'] ?? 0);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// ─── Filtros ────────────────────────────────────────────────
$buscar    = trim($_GET['buscar'] ?? '');
$armador_f = intval($_GET['armador'] ?? 0);
if ($es_armador && $usuario_actual_id > 0) {
    $armador_f = $usuario_actual_id;
}
$prior_f   = $_GET['prioridad'] ?? '';      // '', 'Urgente', 'Normal', 'Baja'
$fecha_f   = $_GET['fecha'] ?? '';          // '', 'hoy', 'semana', 'mes'
$ver_f     = 'activas';  // Forzado: solo se ven activas. Las eliminadas quedan en Auditoría.

// ─── WHERE dinámico ─────────────────────────────────────────
$where  = ['1=1'];
$params = [];
$types  = '';

if ($buscar !== '') {
    $where[]  = "(p.nombre LIKE ? OR u.nombre LIKE ?)";
    $like     = '%' . $buscar . '%';
    $params[] = $like; $params[] = $like;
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
if ($fecha_f === 'hoy') {
    $where[] = "DATE(pa.fecha_asignacion) = CURDATE()";
} elseif ($fecha_f === 'semana') {
    $where[] = "YEARWEEK(pa.fecha_asignacion, 1) = YEARWEEK(CURDATE(), 1)";
} elseif ($fecha_f === 'mes') {
    $where[] = "YEAR(pa.fecha_asignacion) = YEAR(CURDATE()) AND MONTH(pa.fecha_asignacion) = MONTH(CURDATE())";
}

// Siempre excluir eliminadas (quedan solo en Auditoría)
$where[] = "pa.deleted_at IS NULL";
$where[] = "(u.activo = 1 OR u.id IS NULL)";

$where_sql = 'WHERE ' . implode(' AND ', $where);

// ─── Columnas del Kanban ────────────────────────────────────
// Cargamos todas las asignaciones (normalmente son pocas decenas)
// y las agrupamos por estatus en PHP.
$sql = "
    SELECT pa.*,
           p.nombre AS producto_nombre,
           p.img AS producto_img,
           p.cantidad_disponible AS stock_actual,
           u.nombre AS armador_nombre
    FROM produccion_asignaciones pa
    LEFT JOIN productos p ON pa.producto_id = p.id
    LEFT JOIN usuarios u ON pa.usuario_id = u.id
    $where_sql
    ORDER BY
      CASE pa.prioridad WHEN 'Urgente' THEN 1 WHEN 'Normal' THEN 2 WHEN 'Baja' THEN 3 ELSE 4 END,
      pa.fecha_asignacion DESC
";
$stmt = $conexion->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$resultado = $stmt->get_result();
$stmt->close();

// Agrupación por armador con sub-grupos pendientes/completadas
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

// Calcular totales por armador
foreach ($por_armador as $k => $grp) {
    $piezas_pend = 0;
    foreach ($grp['pendientes'] as $pp) $piezas_pend += intval($pp['cantidad']);
    $personajes_pend = count($grp['pendientes']);

    $piezas_comp = 0;
    foreach ($grp['completadas'] as $cc) $piezas_comp += intval($cc['cantidad']);
    $personajes_comp = count($grp['completadas']);

    $por_armador[$k]['piezas_pendientes']    = $piezas_pend;
    $por_armador[$k]['personajes_pendientes'] = $personajes_pend;
    $por_armador[$k]['piezas_completadas']    = $piezas_comp;
    $por_armador[$k]['personajes_completados'] = $personajes_comp;
}

// Ordenar tareas dentro de cada armador: más antigua primero
foreach ($por_armador as $k => &$grp) {
    usort($grp['pendientes'], function($a, $b) {
        return strtotime($a['fecha_asignacion']) - strtotime($b['fecha_asignacion']);
    });
    usort($grp['completadas'], function($a, $b) {
        return strtotime($a['fecha_asignacion']) - strtotime($b['fecha_asignacion']);
    });
}
unset($grp);

// Ordenar armadores alfabéticamente (Sin asignar al final)
uasort($por_armador, function($x, $y) {
    $nx = $x['armador_nombre'];
    $ny = $y['armador_nombre'];
    if ($nx === 'Sin asignar' && $ny !== 'Sin asignar') return 1;
    if ($ny === 'Sin asignar' && $nx !== 'Sin asignar') return -1;
    return strcasecmp($nx, $ny);
});

// ─── KPIs (personalizados si es armador) ─────────────────
$kpi = ['pendientes' => 0, 'urgentes' => 0, 'completadas_semana' => 0, 'armadores_activos' => 0];

if ($es_armador && $usuario_actual_id > 0) {
    $stmt = $conexion->prepare("SELECT COUNT(*) AS n FROM produccion_asignaciones WHERE usuario_id = ? AND estatus = 'Pendiente' AND deleted_at IS NULL");
    $stmt->bind_param('i', $usuario_actual_id);
    $stmt->execute();
    $kpi['pendientes'] = intval($stmt->get_result()->fetch_assoc()['n']);
    $stmt->close();

    $stmt = $conexion->prepare("SELECT COUNT(*) AS n FROM produccion_asignaciones WHERE usuario_id = ? AND estatus = 'Pendiente' AND prioridad = 'Urgente' AND deleted_at IS NULL");
    $stmt->bind_param('i', $usuario_actual_id);
    $stmt->execute();
    $kpi['urgentes'] = intval($stmt->get_result()->fetch_assoc()['n']);
    $stmt->close();

    $stmt = $conexion->prepare("SELECT COUNT(*) AS n FROM produccion_asignaciones WHERE usuario_id = ? AND estatus = 'Completado' AND YEARWEEK(fecha_fin, 1) = YEARWEEK(CURDATE(), 1) AND deleted_at IS NULL");
    $stmt->bind_param('i', $usuario_actual_id);
    $stmt->execute();
    $kpi['completadas_semana'] = intval($stmt->get_result()->fetch_assoc()['n']);
    $stmt->close();
} else {
    $r = $conexion->query("SELECT COUNT(*) AS n FROM produccion_asignaciones WHERE estatus = 'Pendiente' AND deleted_at IS NULL");
    if ($r) $kpi['pendientes'] = intval($r->fetch_assoc()['n']);

    $r = $conexion->query("SELECT COUNT(*) AS n FROM produccion_asignaciones WHERE estatus = 'Pendiente' AND prioridad = 'Urgente' AND deleted_at IS NULL");
    if ($r) $kpi['urgentes'] = intval($r->fetch_assoc()['n']);

    $r = $conexion->query("SELECT COUNT(*) AS n FROM produccion_asignaciones WHERE estatus = 'Completado' AND YEARWEEK(fecha_fin, 1) = YEARWEEK(CURDATE(), 1) AND deleted_at IS NULL");
    if ($r) $kpi['completadas_semana'] = intval($r->fetch_assoc()['n']);

    $r = $conexion->query("SELECT COUNT(DISTINCT usuario_id) AS n FROM produccion_asignaciones WHERE estatus = 'Pendiente' AND deleted_at IS NULL");
    if ($r) $kpi['armadores_activos'] = intval($r->fetch_assoc()['n']);
}

// ─── Piezas totales (para KPI cards) ─────────────────────
if ($es_armador) {
    $stmt = $conexion->prepare("SELECT COALESCE(SUM(cantidad), 0) AS n FROM produccion_asignaciones WHERE usuario_id = ? AND estatus = 'Pendiente' AND deleted_at IS NULL");
    $stmt->bind_param('i', $usuario_actual_id);
    $stmt->execute();
    $kpi['piezas_pendientes'] = intval($stmt->get_result()->fetch_assoc()['n']);
    $stmt->close();

    $stmt = $conexion->prepare("SELECT COALESCE(SUM(cantidad), 0) AS n FROM produccion_asignaciones WHERE usuario_id = ? AND estatus = 'Pendiente' AND prioridad = 'Urgente' AND deleted_at IS NULL");
    $stmt->bind_param('i', $usuario_actual_id);
    $stmt->execute();
    $kpi['piezas_urgentes'] = intval($stmt->get_result()->fetch_assoc()['n']);
    $stmt->close();

    $stmt = $conexion->prepare("SELECT COALESCE(SUM(cantidad), 0) AS n FROM produccion_asignaciones WHERE usuario_id = ? AND estatus = 'Completado' AND YEARWEEK(fecha_fin, 1) = YEARWEEK(CURDATE(), 1) AND deleted_at IS NULL");
    $stmt->bind_param('i', $usuario_actual_id);
    $stmt->execute();
    $kpi['piezas_completadas_semana'] = intval($stmt->get_result()->fetch_assoc()['n']);
    $stmt->close();
} else {
    $r = $conexion->query("SELECT COALESCE(SUM(cantidad), 0) AS n FROM produccion_asignaciones WHERE estatus = 'Pendiente' AND deleted_at IS NULL");
    if ($r) $kpi['piezas_pendientes'] = intval($r->fetch_assoc()['n']);

    $r = $conexion->query("SELECT COALESCE(SUM(cantidad), 0) AS n FROM produccion_asignaciones WHERE estatus = 'Pendiente' AND prioridad = 'Urgente' AND deleted_at IS NULL");
    if ($r) $kpi['piezas_urgentes'] = intval($r->fetch_assoc()['n']);

    $r = $conexion->query("SELECT COALESCE(SUM(cantidad), 0) AS n FROM produccion_asignaciones WHERE estatus = 'Completado' AND YEARWEEK(fecha_fin, 1) = YEARWEEK(CURDATE(), 1) AND deleted_at IS NULL");
    if ($r) $kpi['piezas_completadas_semana'] = intval($r->fetch_assoc()['n']);
}

// ─── Reporte: productos con stock crítico (0-2) ─────────────
$productos_stock_critico = [];
$sql_critico = "SELECT p.id, p.nombre, p.codigo_interno, p.cantidad_disponible, GROUP_CONCAT(c.nombre_categoria SEPARATOR \", \") AS categoria, (SELECT MAX(pa.fecha_fin) FROM produccion_asignaciones pa WHERE pa.producto_id = p.id AND pa.estatus = 'Completado' AND pa.deleted_at IS NULL) AS ultima_produccion FROM productos p LEFT JOIN producto_categoria pc ON pc.producto_id = p.id LEFT JOIN categorias c ON c.id = pc.categoria_id WHERE p.cantidad_disponible >= 0 AND p.cantidad_disponible < 3 AND p.deleted_at IS NULL AND p.bajo_pedido = 0 GROUP BY p.id ORDER BY p.nombre ASC";
$r_critico = $conexion->query($sql_critico);
if ($r_critico) {
    while ($row = $r_critico->fetch_assoc()) $productos_stock_critico[] = $row;
}
$total_critico = count($productos_stock_critico);

// ─── Catálogos ──────────────────────────────────────────────
$armadores_lista = [];
$r = $conexion->query("SELECT id, nombre FROM usuarios WHERE rol = 'armador' AND activo = 1 AND deleted_at IS NULL ORDER BY nombre ASC");
if ($r) { while ($u = $r->fetch_assoc()) $armadores_lista[] = $u; }

$productos_lista = [];
$r = $conexion->query("SELECT id, nombre, cantidad_disponible FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC");
if ($r) { while ($p = $r->fetch_assoc()) $productos_lista[] = $p; }

// ─── Helpers ────────────────────────────────────────────────
function prioridadInfo($prio) {
    switch ($prio) {
        case 'Urgente': return ['bg-red-100 text-red-700 border-red-200', 'fa-fire', 'Urgente'];
        case 'Baja':    return ['bg-slate-100 text-slate-600 border-slate-200', 'fa-flag', 'Normal'];
        default:        return ['bg-blue-100 text-blue-700 border-blue-200', 'fa-flag', 'Normal'];
    }
}

function diasDesde($fecha) {
    if (!$fecha) return null;
    $d = new DateTime($fecha);
    $hoy = new DateTime();
    return $d->diff($hoy)->days;
}

$exito = $_GET['exito'] ?? '';
$error = $_GET['error'] ?? '';

// ─── Detectar armadores inactivos con tareas pendientes ─────
$armadores_inactivos = [];
$sql_inact = "
    SELECT u.id, u.nombre,
           COUNT(pa.id) AS tareas_pendientes,
           COALESCE(SUM(pa.cantidad), 0) AS piezas_pendientes
    FROM usuarios u
    INNER JOIN produccion_asignaciones pa ON pa.usuario_id = u.id AND pa.estatus = 'Pendiente' AND pa.deleted_at IS NULL
    WHERE u.rol = 'armador' AND u.activo = 0 AND u.deleted_at IS NULL
    GROUP BY u.id
    ORDER BY tareas_pendientes DESC
";
$r_inact = $conexion->query($sql_inact);
if ($r_inact) {
    while ($row = $r_inact->fetch_assoc()) $armadores_inactivos[] = $row;
}

// Totales para el banner
$total_tareas_huerfanas = 0;
$total_piezas_huerfanas = 0;
$nombres_huerfanos = [];
foreach ($armadores_inactivos as $ai) {
    $total_tareas_huerfanas += intval($ai['tareas_pendientes']);
    $total_piezas_huerfanas += intval($ai['piezas_pendientes']);
    $nombres_huerfanos[] = $ai['nombre'];
}

// IDs de armadores inactivos para lookup rápido en el acordeón
$inactivos_ids = [];
foreach ($armadores_inactivos as $ai) $inactivos_ids[intval($ai['id'])] = $ai;
?>

<?php if ($exito === 'asignacion_creada'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
        <div class="text-sm font-semibold">Asignación creada correctamente.</div>
    </div>
<?php elseif ($exito === 'asignacion_editada'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
        <div class="text-sm font-semibold">Asignación actualizada.</div>
    </div>
<?php elseif ($exito === 'asignacion_eliminada'): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-trash text-amber-600 text-xl"></i>
        <div class="text-sm font-semibold">Asignación eliminada.</div>
    </div>
<?php elseif ($error !== ''):
    $errores = [
        'datos_invalidos' => 'Datos incompletos. Verifica que hayas seleccionado armador, producto y cantidad.',
        'no_encontrada'   => 'Asignación no encontrada.',
    ];
    $msg = $errores[$error] ?? 'Error al procesar.';
?>
    <div class="bg-red-50 border border-red-200 text-red-800 p-4 rounded-2xl mb-5 flex items-start gap-3">
        <i class="fa-solid fa-circle-exclamation text-red-600 text-xl mt-0.5"></i>
        <div class="text-sm font-semibold"><?= htmlspecialchars($msg) ?></div>
    </div>
<?php endif; ?>

<!-- Banner: armadores inactivos con tareas pendientes -->
<?php if (!empty($armadores_inactivos) && !$es_armador): ?>
    <div class="bg-red-50 border-2 border-red-200 p-4 rounded-2xl mb-5">
        <div class="flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-red-100 text-red-600 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-triangle-exclamation text-lg"></i>
            </div>
            <div class="flex-1">
                <div class="font-black text-red-800 text-sm mb-1">
                    ⚠️ Atención: producción pendiente en armadores inactivos
                </div>
                <div class="text-xs text-red-700 mb-2">
                    <strong><?= $total_tareas_huerfanas ?></strong> tarea<?= $total_tareas_huerfanas === 1 ? '' : 's' ?>
                    (<strong><?= $total_piezas_huerfanas ?></strong> pieza<?= $total_piezas_huerfanas === 1 ? '' : 's' ?>)
                    asignada<?= $total_tareas_huerfanas === 1 ? '' : 's' ?> a:
                    <strong><?= htmlspecialchars(implode(', ', $nombres_huerfanos)) ?></strong>.
                    Reasígnalas para que no se atore la producción.
                </div>
                <div class="flex flex-wrap gap-1.5">
                    <?php foreach ($armadores_inactivos as $ai): ?>
                        <button type="button"
                                onclick="abrirModalReasignar(<?= intval($ai['id']) ?>, <?= htmlspecialchars(json_encode($ai['nombre']), ENT_QUOTES) ?>, <?= intval($ai['tareas_pendientes']) ?>, <?= intval($ai['piezas_pendientes']) ?>)"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-red-600 hover:bg-red-700 text-white font-bold text-xs transition shadow-sm">
                            <i class="fa-solid fa-shuffle"></i>
                            Reasignar <?= $ai['tareas_pendientes'] ?> de <?= htmlspecialchars($ai['nombre']) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- KPIs -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Pendientes</span>
            <i class="fa-solid fa-clock text-amber-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi['pendientes']) ?></div>
        <div class="text-[10px] text-slate-400 font-semibold mt-1"><i class="fa-solid fa-cubes"></i> <?= number_format($kpi['piezas_pendientes'] ?? 0) ?> piezas</div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Urgentes</span>
            <i class="fa-solid fa-fire text-red-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-red-600 num"><?= number_format($kpi['urgentes']) ?></div>
        <div class="text-[10px] text-red-400 font-semibold mt-1"><i class="fa-solid fa-cubes"></i> <?= number_format($kpi['piezas_urgentes'] ?? 0) ?> piezas</div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Completadas esta semana</span>
            <i class="fa-solid fa-circle-check text-emerald-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-emerald-600 num"><?= number_format($kpi['completadas_semana']) ?></div>
        <div class="text-[10px] text-emerald-500 font-semibold mt-1"><i class="fa-solid fa-cubes"></i> <?= number_format($kpi['piezas_completadas_semana'] ?? 0) ?> piezas</div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Armadores activos</span>
            <i class="fa-solid fa-hammer text-indigo-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-indigo-600 num"><?= number_format($kpi['armadores_activos']) ?></div>
    </div>
</div>

<!-- Encabezado -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
    <div>
        <h2 class="text-xl font-black text-slate-900">Producción</h2>
        <p class="text-xs text-slate-500 mt-0.5">Tablero kanban de tareas asignadas a los armadores</p>
    </div>
    <?php if (!$es_armador): ?>
    <button onclick="abrirModalProduccion()"
            class="inline-flex items-center justify-center gap-2 px-5 py-3 bg-pink-600 hover:bg-pink-700 text-white font-bold text-sm rounded-xl shadow-sm transition">
        <i class="fa-solid fa-plus"></i>
        Nueva asignación
    </button>
    <?php endif; ?>
</div>

<!-- Filtros -->
<form method="GET" action="index.php" class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200 mb-5">
    <input type="hidden" name="modulo" value="produccion">
    <input type="hidden" name="prioridad" id="filtro-prior" value="<?= htmlspecialchars($prior_f) ?>">
    <input type="hidden" name="fecha" id="filtro-fecha" value="<?= htmlspecialchars($fecha_f) ?>">
    <input type="hidden" name="ver" id="filtro-ver" value="<?= htmlspecialchars($ver_f) ?>">

    <!-- Chips de prioridad -->
    <div class="flex flex-wrap gap-2 mb-3">
        <?php
        $chips_prio = [
            ['',         'Todas',    'bg-slate-800 text-white',   'bg-slate-100 text-slate-700 hover:bg-slate-200'],
            ['Urgente',  'Urgentes', 'bg-red-600 text-white',     'bg-red-50 text-red-700 hover:bg-red-100'],
            ['Normal',   'Normales', 'bg-blue-600 text-white',    'bg-blue-50 text-blue-700 hover:bg-blue-100'],
        ];
        foreach ($chips_prio as $c):
            $val = $c[0]; $lbl = $c[1];
            $activo = ($prior_f === $val);
        ?>
            <button type="button"
                    onclick="document.getElementById('filtro-prior').value='<?= $val ?>'; this.form.submit();"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $activo ? $c[2] : $c[3] ?>">
                <?= $lbl ?>
            </button>
        <?php endforeach; ?>

        <div class="border-l border-slate-200 mx-1"></div>

        <?php
        $chips_fecha = [
            ['',       'Todo',    'bg-slate-800 text-white',    'bg-slate-100 text-slate-700 hover:bg-slate-200'],
            ['hoy',    'Hoy',     'bg-emerald-600 text-white',  'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'],
            ['semana', 'Semana',  'bg-indigo-600 text-white',   'bg-indigo-50 text-indigo-700 hover:bg-indigo-100'],
            ['mes',    'Mes',     'bg-purple-600 text-white',   'bg-purple-50 text-purple-700 hover:bg-purple-100'],
        ];
        foreach ($chips_fecha as $c):
            $val = $c[0]; $lbl = $c[1];
            $activo = ($fecha_f === $val);
        ?>
            <button type="button"
                    onclick="document.getElementById('filtro-fecha').value='<?= $val ?>'; this.form.submit();"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $activo ? $c[2] : $c[3] ?>">
                <?= $lbl ?>
            </button>
        <?php endforeach; ?>

        <div class="border-l border-slate-200 mx-1"></div>

        <?php
        $chips_ver = $es_armador ? [
            ['activas', 'Mis tareas', 'bg-slate-800 text-white', 'bg-slate-100 text-slate-700'],
        ] : [
            ['activas',    'Activas',    'bg-slate-800 text-white',    'bg-slate-100 text-slate-700 hover:bg-slate-200'],
        ];
        foreach ($chips_ver as $c):
            $val = $c[0]; $lbl = $c[1];
            $activo = ($ver_f === $val);
        ?>
            <button type="button"
                    onclick="document.getElementById('filtro-ver').value='<?= $val ?>'; this.form.submit();"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $activo ? $c[2] : $c[3] ?>">
                <?= $lbl ?>
            </button>
        <?php endforeach; ?>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
        <div class="sm:col-span-2">
            <label class="block font-bold text-slate-600 mb-1">Buscar</label>
            <div style="position:relative;width:100%;"><input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>"
                   placeholder="🔍 Producto o armador..."
                   class="w-full border border-slate-200 rounded-lg px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none" style="padding-right:60px;"><button type="button" class="voice-search-btn" onclick="(function(b){if(!('webkitSpeechRecognition'in window||'SpeechRecognition'in window)){alert('Tu navegador no soporta busqueda por voz. Usa Chrome, Edge o Safari.');return;}var SR=window.SpeechRecognition||window.webkitSpeechRecognition;var r=new SR();r.lang='es-MX';r.continuous=false;r.interimResults=false;var input=b.parentNode.querySelector('input[name=buscar]');b.style.background='#ef4444';b.style.color='#fff';r.onresult=function(e){var t=e.results[0][0].transcript;input.value=t;input.dispatchEvent(new Event('input'));b.style.background='#e2e8f0';b.style.color='#64748b';var f=input.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}};r.onerror=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.onend=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.start();})(this)" title="Buscar por voz" style="position:absolute;right:34px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;">&#127908;</button><button type="button" class="clear-search-btn" onclick="var i=this.parentNode.querySelector('input[name=buscar]');i.value='';this.style.display='none';var f=i.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}else i.focus();" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:none;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;font-weight:700;">&times;</button><script>(function(){var s=document.currentScript;var b=s.previousElementSibling;var i=b.parentNode.querySelector("input[name=buscar]");function u(){b.style.display=i.value.trim()?'flex':'none';}u();i.addEventListener('input',u);i.addEventListener('change',u);i.addEventListener('keydown',function(e){if(e.key==='Escape'&&i.value.trim()){e.preventDefault();b.click();}});})();</script></div>
        </div>
        <?php if (!$es_armador): ?>
        <div>
            <label class="block font-bold text-slate-600 mb-1">Armador</label>
            <select name="armador" class="w-full border border-slate-200 rounded-lg px-3 py-2 bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                <option value="0">Todos</option>
                <?php foreach ($armadores_lista as $arm): ?>
                    <option value="<?= $arm['id'] ?>" <?= $armador_f === intval($arm['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($arm['nombre']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
    </div>

    <div class="flex justify-end gap-2 mt-3">
        <a href="index.php?modulo=produccion"
           class="px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-lg transition">
            Limpiar
        </a>
        <button type="submit"
                class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-lg transition">
            <i class="fa-solid fa-magnifying-glass"></i> Filtrar
        </button>
    </div>
</form>

<!-- Reporte: Stock crítico (0-2) -->
<?php if (!$es_armador): ?>
<div id="reporte-critico" class="bg-white rounded-2xl shadow-sm border border-slate-200 mb-5">
    <div class="flex items-center justify-between p-4 cursor-pointer" onclick="toggleReporteCritico()">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-red-100 text-red-600 flex items-center justify-center">
                <i class="fa-solid fa-triangle-exclamation"></i>
            </div>
            <div>
                <h3 class="text-base font-black text-slate-900">Modelos con stock crítico (0-2)</h3>
                <p class="text-xs text-slate-500 font-semibold">
                    <?= $total_critico ?> modelo<?= $total_critico === 1 ? '' : 's' ?> requieren producción
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2" onclick="event.stopPropagation()">
            <button onclick="imprimirReporteCritico()" class="px-3 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded-xl text-xs transition shadow-sm flex items-center gap-2">
                <i class="fa-solid fa-print"></i> Imprimir
            </button>
            <i class="fa-solid fa-chevron-down text-slate-400 text-sm transition-transform" id="chevron-critico"></i>
        </div>
    </div>

    <div id="reporte-critico-body" class="hidden border-t border-slate-100 p-4">
        <?php if ($total_critico > 0): ?>
        <div class="overflow-x-auto">
            <table class="text-left text-sm">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 text-xs uppercase">
                        <th class="p-2 w-10 text-center font-bold">#</th>
                        <th class="p-2 font-bold">Producto</th>
                        <th class="p-2 text-center font-bold w-20">Stock</th>
                        <th class="p-2 text-center font-bold w-28">Última prod.</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php $i = 1; foreach ($productos_stock_critico as $p):
                        $stock = intval($p['cantidad_disponible']);
                        if ($stock === 0) { $cls = 'bg-red-100 text-red-700'; }
                        elseif ($stock === 1) { $cls = 'bg-amber-100 text-amber-700'; }
                        else { $cls = 'bg-slate-100 text-slate-700'; }
                        $ult = $p['ultima_produccion']
                            ? date('d/m/Y', strtotime($p['ultima_produccion']))
                            : '—';
                    ?>
                        <tr class="hover:bg-slate-50 align-middle">
                            <td class="p-2 text-center text-slate-400 font-medium"><?= $i++ ?></td>
                            <td class="p-2 font-bold text-slate-800 text-xs"><?= htmlspecialchars($p['nombre']) ?></td>
                            <td class="p-2 text-center">
                                <span class="inline-block px-3 py-1 rounded-full text-xs font-black <?= $cls ?>"><?= $stock ?></span>
                            </td>
                            <td class="p-2 text-center text-xs text-slate-500"><?= $ult ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="p-6 text-center text-slate-500 font-bold bg-slate-50 rounded-xl">
                <i class="fa-solid fa-circle-check text-emerald-500 text-2xl mb-2"></i>
                <p class="text-sm">¡Excelente! No hay modelos con stock crítico.</p>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<script>
function toggleReporteCritico() {
    var body = document.getElementById('reporte-critico-body');
    var chevron = document.getElementById('chevron-critico');
    if (!body) return;
    var abierto = !body.classList.contains('hidden');
    if (abierto) {
        body.classList.add('hidden');
        if (chevron) chevron.style.transform = 'rotate(0deg)';
    } else {
        body.classList.remove('hidden');
        if (chevron) chevron.style.transform = 'rotate(180deg)';
    }
}

function imprimirReporteCritico() {
    window.open('reporte_critico_print.php', '_blank', 'width=900,height=700');
}

</script>


<!-- Acordeón por armador -->
<?php if (!empty($por_armador)): ?>

    <div id="acordeon-produccion" class="space-y-3 mb-5">
        <?php foreach ($por_armador as $key => $grp):
            $uid = $grp['usuario_id'];
            $num_pend = count($grp['pendientes']);
            $num_comp = count($grp['completadas']);
            $total = $num_pend + $num_comp;
            $slug = 'arm-' . $uid;
            $inicial = mb_strtoupper(mb_substr($grp['armador_nombre'], 0, 1));
            $es_inactivo = isset($inactivos_ids[$uid]);
        ?>
            <div class="acordeon-grupo bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden"
                 data-slug="<?= $slug ?>">

                <!-- Header del armador (div, no button) -->
                <div role="button" tabindex="0"
                     onclick="toggleGrupoProd('<?= $slug ?>', this)"
                     onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault(); toggleGrupoProd('<?= $slug ?>', this);}"
                     class="acordeon-header cursor-pointer w-full flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 px-4 py-4 hover:bg-slate-50 transition">

                    <div class="flex items-center gap-3 min-w-0 flex-1">
                        <span class="acordeon-chevron w-7 h-7 flex items-center justify-center rounded-lg bg-indigo-50 text-indigo-700 transition-transform">
                            <i class="fa-solid fa-chevron-right text-xs"></i>
                        </span>
                        <div class="w-10 h-10 rounded-xl <?= $es_inactivo ? 'bg-slate-300 text-slate-600' : 'bg-gradient-to-br from-indigo-500 to-purple-600 text-white' ?> flex items-center justify-center font-black text-sm shrink-0">
                            <?= $inicial ?>
                        </div>
                        <div class="min-w-0">
                            <div class="font-black <?= $es_inactivo ? 'text-slate-500' : 'text-slate-900' ?> text-sm flex items-center gap-2">
                                <?= htmlspecialchars($grp['armador_nombre']) ?>
                                <?php if ($es_inactivo): ?>
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-red-100 text-red-700 text-[9px] font-bold">
                                        <i class="fa-solid fa-user-slash"></i> INACTIVO
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="text-[11px] text-slate-500 font-semibold mt-0.5">
                                <?= $total ?> tarea<?= $total === 1 ? '' : 's' ?> en total
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 w-full sm:w-auto sm:shrink-0">
                        <?php if ($num_pend > 0): ?>
                            <div class="flex flex-col items-end">
                                <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-100 text-amber-800 text-sm font-bold">
                                    <i class="fa-solid fa-hourglass-half"></i>
                                    <span><?= $grp['personajes_pendientes'] ?> personaje<?= $grp['personajes_pendientes'] === 1 ? '' : 's' ?></span>
                                    <span class="text-amber-400">·</span>
                                    <span><?= $grp['piezas_pendientes'] ?> pieza<?= $grp['piezas_pendientes'] === 1 ? '' : 's' ?></span>
                                </div>
                                <span class="text-xs text-amber-600 font-semibold mt-1">por armar</span>
                            </div>
                        <?php endif; ?>

                        <?php if ($num_comp > 0): ?>
                            <div class="flex flex-col items-end">
                                <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-100 text-emerald-800 text-sm font-bold">
                                    <i class="fa-solid fa-circle-check"></i>
                                    <span><?= $grp['personajes_completados'] ?> personaje<?= $grp['personajes_completados'] === 1 ? '' : 's' ?></span>
                                    <span class="text-emerald-400">·</span>
                                    <span><?= $grp['piezas_completadas'] ?> pieza<?= $grp['piezas_completadas'] === 1 ? '' : 's' ?></span>
                                </div>
                                <span class="text-xs text-emerald-600 font-semibold mt-1">completados</span>
                            </div>
                        <?php endif; ?>

                        <?php if ($es_inactivo && $num_pend > 0): ?>
                            <button type="button"
                                    onclick="event.stopPropagation(); abrirModalReasignar(<?= intval($uid) ?>, <?= htmlspecialchars(json_encode($grp['armador_nombre']), ENT_QUOTES) ?>, <?= $num_pend ?>, <?= $grp['piezas_pendientes'] ?>)"
                                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white font-bold text-xs transition shadow-sm">
                                <i class="fa-solid fa-shuffle"></i>
                                Reasignar todas
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Body del acordeón -->
                <div class="acordeon-body hidden border-t border-slate-100 bg-slate-50/40">

                    <?php if ($num_pend > 0): ?>
                        <div class="p-4 border-b border-slate-100">
                            <div class="flex items-center gap-2 mb-3">
                                <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                                <h4 class="font-black text-amber-700 text-xs uppercase tracking-wider">
                                    Pendientes (<?= $num_pend ?>)
                                </h4>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-2">
                                <?php foreach ($grp['pendientes'] as $a):
                                    $prio_info = prioridadInfo($a['prioridad'] ?? 'Normal');
                                    $dias = diasDesde($a['fecha_asignacion']);
                                    $es_urgente = ($a['prioridad'] === 'Urgente');
                                ?>
                                    <div class="bg-white border border-slate-200 rounded-xl p-3 hover:shadow-md transition <?= $es_urgente ? 'border-l-4 border-l-red-500' : '' ?>">
                                        <div class="flex items-start gap-2 mb-2">
                                            <?php if (!empty($a['producto_img'])): ?>
                                                <img src="<?= htmlspecialchars($a['producto_img']) ?>"
                                                     class="w-9 h-9 object-cover rounded-lg border border-slate-200 shrink-0"
                                                     onerror="this.style.display='none'">
                                            <?php endif; ?>
                                            <div class="flex-1 min-w-0">
                                                <div class="font-bold text-slate-800 text-xs truncate" title="<?= htmlspecialchars($a['producto_nombre'] ?? 'Producto eliminado') ?>">
                                                    <?= htmlspecialchars($a['producto_nombre'] ?? 'Producto eliminado') ?>
                                                </div>
                                                <div class="text-[10px] text-slate-500 mt-0.5">
                                                    <i class="fa-solid fa-cubes"></i>
                                                    <strong><?= intval($a['cantidad']) ?></strong> piezas
                                                    · <i class="fa-solid fa-hourglass-half"></i> <?= $dias ?>d
                                                </div>
                                                <div class="text-xs text-slate-500 mt-1">
                                                    <i class="fa-solid fa-calendar-day"></i>
                                                    Asignada: <?= date('d/m/Y H:i', strtotime($a['fecha_asignacion'])) ?>
                                                </div>
                                            </div>
                                            <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded text-[9px] font-bold border <?= $prio_info[0] ?> shrink-0">
                                                <i class="fa-solid <?= $prio_info[1] ?>"></i>
                                            </span>
                                        </div>
                                        <div class="flex gap-1 pt-2 border-t border-slate-100">
                                            <?php if (!$es_armador): ?>
                                            <button type="button"
                                                    onclick="completarAsignacion(<?= intval($a['id']) ?>, <?= htmlspecialchars(json_encode($a['producto_nombre'] ?? ''), ENT_QUOTES) ?>, <?= intval($a['cantidad']) ?>)"
                                                    class="flex-1 py-1.5 rounded-lg bg-emerald-500 hover:bg-emerald-600 text-white font-bold text-[10px] transition">
                                                <i class="fa-solid fa-check"></i> Completar
                                            </button>
                                            <button type="button"
                                                    onclick="abrirModalEditarProduccion(<?= htmlspecialchars(json_encode([
                                                        'id' => intval($a['id']),
                                                        'usuario_id' => intval($a['usuario_id']),
                                                        'producto_id' => intval($a['producto_id']),
                                                        'cantidad' => intval($a['cantidad']),
                                                        'prioridad' => $a['prioridad'],
                                                    ], JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)"
                                                    class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-blue-100 text-slate-500 hover:text-blue-600 text-[10px] transition"
                                                    title="Editar">
                                                <i class="fa-solid fa-pen"></i>
                                            </button>
                                            <?php if (in_array($rol_usuario, ['superadmin', 'admin'], true)): ?>
                                                <button type="button"
                                                        onclick='abrirModalEliminar(<?= htmlspecialchars(json_encode([
                                                            "id" => intval($a["id"]),
                                                            "producto" => $a["producto_nombre"] ?? "Producto eliminado",
                                                            "cantidad" => intval($a["cantidad"]),
                                                            "armador" => $a["armador_nombre"] ?? "Sin asignar",
                                                        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)'
                                                        class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-red-100 text-slate-500 hover:text-red-600 text-[10px] transition"
                                                        title="Eliminar">
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($num_comp > 0): ?>
                        <div class="p-4">
                            <div class="flex items-center gap-2 mb-3">
                                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                <h4 class="font-black text-emerald-700 text-xs uppercase tracking-wider">
                                    Completadas (<?= $num_comp ?>)
                                </h4>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-2 max-h-[400px] overflow-y-auto">
                                <?php foreach ($grp['completadas'] as $a): ?>
                                    <div class="bg-white border border-slate-200 rounded-xl p-3 hover:shadow-sm transition opacity-90">
                                        <div class="flex items-start gap-2 mb-2">
                                            <?php if (!empty($a['producto_img'])): ?>
                                                <img src="<?= htmlspecialchars($a['producto_img']) ?>"
                                                     class="w-9 h-9 object-cover rounded-lg border border-slate-200 shrink-0"
                                                     onerror="this.style.display='none'">
                                            <?php endif; ?>
                                            <div class="flex-1 min-w-0">
                                                <div class="font-bold text-slate-700 text-xs truncate">
                                                    <?= htmlspecialchars($a['producto_nombre'] ?? 'Producto eliminado') ?>
                                                </div>
                                                <div class="text-[10px] text-slate-400 mt-0.5">
                                                    <i class="fa-solid fa-cubes"></i>
                                                    <strong><?= intval($a['cantidad']) ?></strong> piezas
                                                </div>
                                                <div class="text-xs text-slate-500 mt-1 space-y-1">
                                                    <div>
                                                        <i class="fa-solid fa-calendar-day"></i>
                                                        Asignada: <?= date('d/m/Y H:i', strtotime($a['fecha_asignacion'])) ?>
                                                    </div>
                                                    <?php if ($a['fecha_fin']): ?>
                                                    <div class="text-emerald-600 font-semibold">
                                                        <i class="fa-solid fa-check"></i>
                                                        Concluida: <?= date('d/m/Y H:i', strtotime($a['fecha_fin'])) ?>
                                                    </div>
                                                    <?php
                                                        $t_asig = strtotime($a['fecha_asignacion']);
                                                        $t_fin  = strtotime($a['fecha_fin']);
                                                        $dias_totales = max(1, (int)ceil(($t_fin - $t_asig) / 86400));
                                                    ?>
                                                    <div class="text-blue-600 font-semibold">
                                                        <i class="fa-solid fa-bolt"></i>
                                                        Producido en <?= $dias_totales ?> día<?= $dias_totales === 1 ? '' : 's' ?>
                                                    </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-emerald-100 text-emerald-600 text-[10px] shrink-0">
                                                <i class="fa-solid fa-check"></i>
                                            </span>
                                        </div>
                                        <div class="flex gap-1 pt-2 border-t border-slate-100">
                                            <?php if (!$es_armador): ?>
                                            <button type="button"
                                                    onclick="reabrirAsignacion(<?= intval($a['id']) ?>, <?= htmlspecialchars(json_encode($a['producto_nombre'] ?? ''), ENT_QUOTES) ?>)"
                                                    class="flex-1 py-1.5 rounded-lg bg-slate-100 hover:bg-amber-100 text-slate-600 hover:text-amber-700 font-bold text-[10px] transition">
                                                <i class="fa-solid fa-rotate-left"></i> Reabrir
                                            </button>
                                            <button type="button"
                                                    onclick="abrirModalEditarProduccion(<?= htmlspecialchars(json_encode([
                                                        'id' => intval($a['id']),
                                                        'usuario_id' => intval($a['usuario_id']),
                                                        'producto_id' => intval($a['producto_id']),
                                                        'cantidad' => intval($a['cantidad']),
                                                        'prioridad' => $a['prioridad'],
                                                    ], JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)"
                                                    class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-slate-100 hover:bg-blue-100 text-slate-500 hover:text-blue-600 text-[10px] transition"
                                                    title="Editar">
                                                <i class="fa-solid fa-pen"></i>
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>
            </div>
        <?php endforeach; ?>
    </div>

<?php else: ?>
    <div class="bg-white p-12 rounded-2xl shadow-sm border border-slate-200 text-center max-w-2xl mx-auto mb-5">
        <div class="w-20 h-20 bg-slate-100 text-slate-400 rounded-full flex items-center justify-center text-3xl mx-auto mb-4">
            <i class="fa-solid fa-hammer"></i>
        </div>
        <h2 class="text-xl font-bold text-slate-800 mb-2">Sin asignaciones</h2>
        <p class="text-sm text-slate-500 mb-6">No hay tareas de producción que coincidan con los filtros.</p>
        <button onclick="abrirModalProduccion()"
                class="inline-flex items-center gap-2 px-5 py-3 bg-pink-600 hover:bg-pink-700 text-white font-bold text-sm rounded-xl transition shadow-sm">
            <i class="fa-solid fa-plus"></i> Nueva asignación
        </button>
    </div>
<?php endif; ?>
<!-- Modal: Nueva/Editar asignación -->
<div id="modal-produccion" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalProduccion()"></div>
    <div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg pointer-events-auto">

            <div class="h-14 px-5 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h3 id="prod-modal-titulo" class="font-black text-slate-900 text-base">Nueva asignación</h3>
                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Producción</p>
                </div>
                <button onclick="cerrarModalProduccion()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form method="POST" action="guardar_produccion.php" class="p-5 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="accion" id="prod-accion" value="crear">
                <input type="hidden" name="id" id="prod-id" value="">

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Producto *</label>
                    <select name="producto_id" id="prod-producto" required
                            class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        <option value="">-- Selecciona un producto --</option>
                        <?php foreach ($productos_lista as $p): ?>
                            <option value="<?= $p['id'] ?>">
                                <?= htmlspecialchars($p['nombre']) ?> (stock: <?= intval($p['cantidad_disponible']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Armador *</label>
                    <select name="usuario_id" id="prod-armador" required
                            class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        <option value="">-- Selecciona un armador --</option>
                        <?php foreach ($armadores_lista as $arm): ?>
                            <option value="<?= $arm['id'] ?>">
                                <?= htmlspecialchars($arm['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Cantidad de piezas *</label>
                    <input type="number" min="1" name="cantidad" id="prod-cantidad" required
                           placeholder="Ej. 10"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Prioridad *</label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="cursor-pointer">
                            <input type="radio" name="prioridad" value="Normal" class="peer sr-only" checked>
                            <div class="px-3 py-3 rounded-xl border-2 border-slate-200 peer-checked:border-blue-500 peer-checked:bg-blue-50 transition text-center">
                                <i class="fa-solid fa-flag text-blue-500 text-base mb-1"></i>
                                <div class="text-xs font-bold text-blue-700">Normal</div>
                                <div class="text-[9px] text-slate-400">Ritmo habitual</div>
                            </div>
                        </label>
                        <label class="cursor-pointer">
                            <input type="radio" name="prioridad" value="Urgente" class="peer sr-only">
                            <div class="px-3 py-3 rounded-xl border-2 border-slate-200 peer-checked:border-red-500 peer-checked:bg-red-50 transition text-center">
                                <i class="fa-solid fa-fire text-red-500 text-base mb-1"></i>
                                <div class="text-xs font-bold text-red-700">Urgente</div>
                                <div class="text-[9px] text-slate-400">Máxima prioridad</div>
                            </div>
                        </label>
                    </div>
                </div>

                <div class="flex gap-2 pt-2">
                    <button type="button" onclick="cerrarModalProduccion()"
                            class="px-5 py-2.5 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">
                        Cancelar
                    </button>
                    <button type="submit"
                            class="flex-1 py-2.5 bg-gradient-to-r from-pink-600 to-purple-600 hover:from-pink-700 hover:to-purple-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                        <i class="fa-solid fa-floppy-disk"></i>
                        <span id="prod-modal-btn-texto">Crear asignación</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<!-- Modal: Reasignar tareas de armador inactivo -->
<div id="modal-reasignar" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalReasignar()"></div>
    <div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg pointer-events-auto">

            <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h3 class="font-black text-slate-900 text-base">
                        <i class="fa-solid fa-shuffle text-red-600"></i>
                        Reasignar tareas
                    </h3>
                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider" id="reasig-nombre">—</p>
                </div>
                <button onclick="cerrarModalReasignar()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="p-5 space-y-4">

                <!-- Resumen de tareas a reasignar -->
                <div class="bg-red-50 border border-red-200 rounded-xl p-3">
                    <div class="text-[10px] font-extrabold text-red-700 uppercase tracking-wider mb-1">Tareas a reasignar</div>
                    <div class="flex items-center gap-3 text-red-800">
                        <div>
                            <div class="text-xl md:text-2xl font-black" id="reasig-tareas">0</div>
                            <div class="text-[10px] font-bold uppercase">tareas</div>
                        </div>
                        <div class="text-red-300 text-xl">·</div>
                        <div>
                            <div class="text-xl md:text-2xl font-black" id="reasig-piezas">0</div>
                            <div class="text-[10px] font-bold uppercase">piezas</div>
                        </div>
                    </div>
                </div>

                <!-- Destino -->
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-2">Reasignar a:</label>
                    <div class="space-y-2" id="reasig-destinos">
                        <!-- Se genera dinámicamente con JS -->
                    </div>
                </div>

            </div>

            <div class="border-t border-slate-200 p-4 bg-slate-50 flex gap-2">
                <button type="button" onclick="cerrarModalReasignar()"
                        class="px-5 py-3 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">
                    Cancelar
                </button>
                <button type="button" id="reasig-submit" onclick="ejecutarReasignacion()"
                        class="flex-1 py-3 bg-gradient-to-r from-red-600 to-pink-600 hover:from-red-700 hover:to-pink-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                    <i class="fa-solid fa-shuffle"></i>
                    Reasignar tareas
                </button>
            </div>
        </div>
    </div>
</div>
<!-- Modal: Eliminar asignación -->
<div id="modal-eliminar" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalEliminar()"></div>
    <div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md pointer-events-auto">

            <div class="h-14 px-5 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h3 class="font-black text-slate-900 text-base">
                        <i class="fa-solid fa-trash text-red-600"></i>
                        Eliminar asignación
                    </h3>
                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Se guardará en el historial</p>
                </div>
                <button onclick="cerrarModalEliminar()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form method="POST" action="guardar_produccion.php" class="p-5 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="accion" value="eliminar">
                <input type="hidden" name="id" id="elim-id" value="">

                <!-- Info de la asignación -->
                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 text-xs space-y-1">
                    <div><strong class="text-slate-500">Producto:</strong> <span id="elim-producto" class="font-bold text-slate-800">—</span></div>
                    <div><strong class="text-slate-500">Cantidad:</strong> <span id="elim-cantidad" class="font-bold text-slate-800">—</span> piezas</div>
                    <div><strong class="text-slate-500">Armador:</strong> <span id="elim-armador" class="font-bold text-slate-800">—</span></div>
                </div>

                <!-- Aviso -->
                <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs flex items-start gap-2">
                    <i class="fa-solid fa-circle-info text-amber-600 mt-0.5"></i>
                    <div class="text-amber-800">
                        La asignación se ocultará del tablero, pero quedará en el historial de auditoría para consulta.
                    </div>
                </div>

                <!-- Motivo -->
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-2">Motivo de la eliminación *</label>
                    <div class="space-y-2">
                        <label class="cursor-pointer block">
                            <input type="radio" name="motivo_eliminacion" value="Cancelación de asignación" class="peer sr-only" required>
                            <div class="flex items-center gap-3 px-3 py-2.5 rounded-xl border-2 border-slate-200 peer-checked:border-red-500 peer-checked:bg-red-50 transition">
                                <i class="fa-solid fa-ban text-slate-400 peer-checked:text-red-600"></i>
                                <div>
                                    <div class="font-bold text-slate-800 text-xs">Cancelación de asignación</div>
                                    <div class="text-[10px] text-slate-500">El trabajo ya no aplica</div>
                                </div>
                            </div>
                        </label>
                        <label class="cursor-pointer block">
                            <input type="radio" name="motivo_eliminacion" value="Cambio en la producción" class="peer sr-only">
                            <div class="flex items-center gap-3 px-3 py-2.5 rounded-xl border-2 border-slate-200 peer-checked:border-red-500 peer-checked:bg-red-50 transition">
                                <i class="fa-solid fa-arrows-rotate text-slate-400"></i>
                                <div>
                                    <div class="font-bold text-slate-800 text-xs">Cambio en la producción</div>
                                    <div class="text-[10px] text-slate-500">Se modificó el diseño, cantidad o armador</div>
                                </div>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Nota opcional -->
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">
                        Nota <span class="text-slate-400 font-normal">(opcional)</span>
                    </label>
                    <textarea name="nota_eliminacion" id="elim-nota" rows="2" maxlength="500"
                              placeholder="Agrega contexto adicional si es necesario..."
                              class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs focus:ring-2 focus:ring-pink-500 focus:outline-none"></textarea>
                </div>

                <div class="flex gap-2 pt-2">
                    <button type="button" onclick="cerrarModalEliminar()"
                            class="px-5 py-2.5 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">
                        Cancelar
                    </button>
                    <button type="submit"
                            class="flex-1 py-2.5 bg-gradient-to-r from-red-600 to-pink-600 hover:from-red-700 hover:to-pink-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                        <i class="fa-solid fa-trash"></i>
                        Eliminar asignación
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
    // ─── Modal Producción ─────────────────────────────────────
    function abrirModalProduccion() {
        document.getElementById('prod-modal-titulo').textContent = 'Nueva asignación';
        document.getElementById('prod-modal-btn-texto').textContent = 'Crear asignación';
        document.getElementById('prod-accion').value = 'crear';
        document.getElementById('prod-id').value = '';
        document.getElementById('prod-producto').value = '';
        document.getElementById('prod-armador').value = '';
        document.getElementById('prod-cantidad').value = '';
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

        const radio = document.querySelector('input[name="prioridad"][value="' + (a.prioridad || 'Normal') + '"]');
        if (radio) radio.checked = true;

        document.getElementById('modal-produccion').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function cerrarModalProduccion() {
        document.getElementById('modal-produccion').classList.add('hidden');
        document.body.style.overflow = '';
    }

    // ─── Completar / Reabrir ──────────────────────────────────
    function completarAsignacion(id, producto, cantidad) {
        if (!confirm('¿Marcar "' + producto + '" × ' + cantidad + ' como COMPLETADO?\n\nSe sumarán ' + cantidad + ' piezas al stock del producto.')) return;
        enviarAccionProduccion(id, 'completar');
    }

    function reabrirAsignacion(id, producto) {
        if (!confirm('¿Reabrir "' + producto + '"?\n\nSe restará del stock lo que se había sumado.')) return;
        enviarAccionProduccion(id, 'reabrir');
    }

    function enviarAccionProduccion(id, accion) {
        const fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
        fd.append('id', id);
        fd.append('accion', accion);

        // Feedback visual: deshabilitar botón
        document.querySelectorAll('button').forEach(b => b.disabled = true);

        fetch('produccion_acciones.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    recargarManteniendoEstado();
                } else {
                    alert('Error: ' + (data.error || 'desconocido'));
                    document.querySelectorAll('button').forEach(b => b.disabled = false);
                }
            })
            .catch(err => {
                alert('Error de red: ' + err.message);
                document.querySelectorAll('button').forEach(b => b.disabled = false);
            });
    }

    // ─── Modal Reasignación ───────────────────────────────────
    let _reasigOrigen = 0;
    let _reasigNombre = '';

    function abrirModalReasignar(uid, nombre, numTareas, numPiezas) {
        _reasigOrigen = uid;
        _reasigNombre = nombre;

        document.getElementById('reasig-nombre').textContent = 'Armador: ' + nombre;
        document.getElementById('reasig-tareas').textContent = numTareas;
        document.getElementById('reasig-piezas').textContent = numPiezas;

        // Cargar destinos disponibles vía AJAX
        fetch('listar_armadores_activos.php?origen_id=' + uid)
            .then(r => r.json())
            .then(data => {
                if (!data.ok) {
                    alert('Error: ' + (data.error || 'desconocido'));
                    return;
                }
                let html = '';
                data.armadores.forEach(a => {
                    html += '<label class="cursor-pointer block">';
                    html += '<input type="radio" name="reasig-destino" value="' + a.id + '" class="peer sr-only">';
                    html += '<div class="flex items-center justify-between px-3 py-2 rounded-xl border-2 border-slate-200 peer-checked:border-red-500 peer-checked:bg-red-50 transition">';
                    html += '<div class="flex items-center gap-2">';
                    html += '<div class="w-8 h-8 rounded-lg bg-gradient-to-br from-indigo-500 to-purple-600 text-white flex items-center justify-center font-black text-xs">' + a.inicial + '</div>';
                    html += '<div>';
                    html += '<div class="font-bold text-slate-800 text-sm">' + a.nombre + '</div>';
                    html += '<div class="text-[10px] text-slate-500">' + a.carga_actual + ' pendientes actualmente</div>';
                    html += '</div></div>';
                    html += '<i class="fa-solid fa-circle-check text-slate-200 peer-checked:text-red-500"></i>';
                    html += '</div></label>';
                });
                // Opción distribuir
                html += '<label class="cursor-pointer block">';
                html += '<input type="radio" name="reasig-destino" value="distribuir" class="peer sr-only">';
                html += '<div class="flex items-center justify-between px-3 py-2 rounded-xl border-2 border-slate-200 peer-checked:border-purple-500 peer-checked:bg-purple-50 transition">';
                html += '<div class="flex items-center gap-2">';
                html += '<div class="w-8 h-8 rounded-lg bg-purple-500 text-white flex items-center justify-center font-black text-xs"><i class="fa-solid fa-people-group"></i></div>';
                html += '<div>';
                html += '<div class="font-bold text-purple-800 text-sm">Distribuir equitativamente</div>';
                html += '<div class="text-[10px] text-purple-500">Repartir por menor carga</div>';
                html += '</div></div>';
                html += '<i class="fa-solid fa-circle-check text-slate-200 peer-checked:text-purple-500"></i>';
                html += '</div></label>';

                document.getElementById('reasig-destinos').innerHTML = html;

                // Seleccionar el primero por default
                const primero = document.querySelector('input[name="reasig-destino"]');
                if (primero) primero.checked = true;
            })
            .catch(err => {
                document.getElementById('reasig-destinos').innerHTML = '<div class="text-red-600 text-xs p-2">Error de red</div>';
            });

        document.getElementById('modal-reasignar').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function cerrarModalReasignar() {
        document.getElementById('modal-reasignar').classList.add('hidden');
        document.body.style.overflow = '';
    }

    function ejecutarReasignacion() {
        const seleccionado = document.querySelector('input[name="reasig-destino"]:checked');
        if (!seleccionado) {
            alert('Selecciona a quién reasignar');
            return;
        }

        const btn = document.getElementById('reasig-submit');
        const origHTML = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Reasignando...';

        const fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
        fd.append('origen_id', _reasigOrigen);
        fd.append('destino', seleccionado.value);

        fetch('reasignar_produccion.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    alert(data.mensaje);
                    recargarManteniendoEstado();
                } else {
                    alert('Error: ' + (data.error || 'desconocido'));
                    btn.disabled = false;
                    btn.innerHTML = origHTML;
                }
            })
            .catch(err => {
                alert('Error de red: ' + err.message);
                btn.disabled = false;
                btn.innerHTML = origHTML;
            });
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            cerrarModalReasignar();
            cerrarModalEliminar();
        }
    });

    // ─── Modal Eliminar ───────────────────────────────────────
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

    function cerrarModalEliminar() {
        document.getElementById('modal-eliminar').classList.add('hidden');
        document.body.style.overflow = '';
    }

    // ─── Acordeón por armador ─────────────────────────────────
    const LS_KEY_PROD = 'prod_acordeon_abiertos_v1';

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

    // Al cargar, aplicar estado guardado (o abrir los que tienen pendientes)
    (function initAcordeonProd() {
        const abiertos = getAbiertosProd();
        document.querySelectorAll('.acordeon-grupo').forEach(g => {
            const slug = g.dataset.slug;
            const body = g.querySelector('.acordeon-body');
            const chevron = g.querySelector('.acordeon-chevron');

            // Si hay algo guardado → respetar; si no, abrir por default los que tienen pendientes
            const tienePendientes = g.querySelector('.acordeon-body').innerHTML.indexOf('Pendientes (') !== -1;
            const debeAbrir = abiertos.length > 0 ? abiertos.includes(slug) : tienePendientes;

            if (debeAbrir) {
                body.classList.remove('hidden');
                chevron.style.transform = 'rotate(90deg)';
            }
        });
    })();
</script>
