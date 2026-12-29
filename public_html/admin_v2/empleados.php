<?php
require_once __DIR__ . '/includes/guard.php';
// Módulo Empleados — admin_v2
// Espera: $conexion, $rol_usuario, $nombre_usuario, $modulo

if ($rol_usuario !== 'superadmin') {
    echo '<div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded-xl">Solo el superadmin puede ver este módulo.</div>';
    return;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

if (!function_exists('formatoMoneda')) {
    function formatoMoneda($valor) {
        $v = floatval($valor);
        if (abs($v - round($v)) < 0.001) return number_format($v, 0, '.', ',');
        return number_format($v, 2, '.', ',');
    }
}

// ─── Semana actual (lunes a domingo) ───────────────────────
$hoy = new DateTime();
$dia_semana = intval($hoy->format('N')); // 1=lunes, 7=domingo
$lunes = (clone $hoy)->modify('-' . ($dia_semana - 1) . ' days');
$domingo = (clone $lunes)->modify('+6 days');
$semana_actual_inicio = $lunes->format('Y-m-d');
$semana_actual_fin    = $domingo->format('Y-m-d');

// Viernes de esta semana (fecha de pago)
$viernes = (clone $lunes)->modify('+4 days');
$fecha_pago_default = $viernes->format('Y-m-d');

// ─── Filtros ────────────────────────────────────────────────
$buscar   = trim($_GET['buscar'] ?? '');
$estado   = $_GET['estado'] ?? '';   // '', 'activos', 'inactivos'
$pago     = $_GET['pago'] ?? '';     // '', 'pagados', 'pendientes'

// ─── WHERE ──────────────────────────────────────────────────
$where  = ['e.deleted_at IS NULL'];
$params = [];
$types  = '';

if ($buscar !== '') {
    $where[]  = "(e.nombre LIKE ? OR e.apellido_paterno LIKE ? OR e.apellido_materno LIKE ? OR e.posicion_actual LIKE ?)";
    $like     = '%' . $buscar . '%';
    $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
    $types   .= 'ssss';
}

if ($estado === 'activos')   $where[] = "(e.fecha_salida IS NULL OR e.fecha_salida = '')";
if ($estado === 'inactivos') $where[] = "e.fecha_salida IS NOT NULL AND e.fecha_salida != ''";

if ($pago === 'pagados') {
    $where[] = "EXISTS (SELECT 1 FROM empleado_pagos p WHERE p.empleado_id = e.id AND p.semana_inicio = '$semana_actual_inicio' AND p.tipo_pago = 'nomina' AND p.deleted_at IS NULL)";
} elseif ($pago === 'pendientes') {
    $where[] = "NOT EXISTS (SELECT 1 FROM empleado_pagos p WHERE p.empleado_id = e.id AND p.semana_inicio = '$semana_actual_inicio' AND p.tipo_pago = 'nomina' AND p.deleted_at IS NULL)";
}

$where_sql = 'WHERE ' . implode(' AND ', $where);

// ─── Query principal ────────────────────────────────────────
$sql = "
    SELECT e.*,
      COALESCE((SELECT h.salario_semanal FROM empleado_salarios_historial h WHERE h.empleado_id = e.id AND h.fecha_inicio <= '$semana_actual_inicio' ORDER BY h.fecha_inicio DESC, h.id DESC LIMIT 1), e.salario) AS salario,
      (SELECT COUNT(*) FROM empleado_pagos p
       WHERE p.empleado_id = e.id AND p.semana_inicio = '$semana_actual_inicio' AND p.tipo_pago = 'nomina'
         AND p.deleted_at IS NULL) AS num_pagos_semana,
      (SELECT COALESCE(SUM(monto_neto), 0) FROM empleado_pagos p
       WHERE p.empleado_id = e.id AND p.semana_inicio = '$semana_actual_inicio' AND p.tipo_pago = 'nomina'
         AND p.deleted_at IS NULL) AS monto_pagado_semana,
      (SELECT SUM(monto_neto) FROM empleado_pagos p WHERE p.empleado_id = e.id AND p.tipo_pago = 'nomina' AND p.deleted_at IS NULL) AS total_pagado_historico,
      (SELECT COUNT(*) FROM empleado_pagos p WHERE p.empleado_id = e.id AND p.tipo_pago = 'nomina' AND p.deleted_at IS NULL) AS num_pagos,
      (SELECT p.factor_semana FROM empleado_pagos p
       WHERE p.empleado_id = e.id AND p.semana_inicio = '$semana_actual_inicio' AND p.tipo_pago = 'nomina'
         AND p.deleted_at IS NULL
       ORDER BY p.id DESC LIMIT 1) AS factor_semana_actual
,
      (SELECT a.tipo FROM empleado_ausencias a
       WHERE a.empleado_id = e.id AND a.deleted_at IS NULL
         AND NOT (a.fecha_fin < '$semana_actual_inicio' OR a.fecha_inicio > '$semana_actual_fin')
       ORDER BY a.id DESC LIMIT 1) AS ausencia_tipo,
      (SELECT a.porcentaje_pago FROM empleado_ausencias a
       WHERE a.empleado_id = e.id AND a.deleted_at IS NULL
         AND NOT (a.fecha_fin < '$semana_actual_inicio' OR a.fecha_inicio > '$semana_actual_fin')
       ORDER BY a.id DESC LIMIT 1) AS ausencia_porcentaje,
      (SELECT a.fecha_inicio FROM empleado_ausencias a
       WHERE a.empleado_id = e.id AND a.deleted_at IS NULL
         AND NOT (a.fecha_fin < '$semana_actual_inicio' OR a.fecha_inicio > '$semana_actual_fin')
       ORDER BY a.id DESC LIMIT 1) AS ausencia_inicio,
      (SELECT a.fecha_fin FROM empleado_ausencias a
       WHERE a.empleado_id = e.id AND a.deleted_at IS NULL
         AND NOT (a.fecha_fin < '$semana_actual_inicio' OR a.fecha_inicio > '$semana_actual_fin')
       ORDER BY a.id DESC LIMIT 1) AS ausencia_fin
    FROM empleados e
    $where_sql
    ORDER BY (e.fecha_salida IS NULL OR e.fecha_salida = '') DESC, e.nombre ASC
";

$stmt = $conexion->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$empleados = $stmt->get_result();
$stmt->close();

// ─── KPIs ───────────────────────────────────────────────────
$kpi = ['total' => 0, 'activos' => 0, 'nomina_semanal' => 0, 'pagado_semana' => 0];

$r = $conexion->query("SELECT COUNT(*) AS n FROM empleados WHERE deleted_at IS NULL");
if ($r) $kpi['total'] = intval($r->fetch_assoc()['n']);

$r = $conexion->query("SELECT COUNT(*) AS n FROM empleados WHERE deleted_at IS NULL AND (fecha_salida IS NULL OR fecha_salida = '')");
if ($r) $kpi['activos'] = intval($r->fetch_assoc()['n']);

// Nómina semanal esperada = (salario/7 × días_default) de activos
$r = $conexion->query("SELECT COALESCE(SUM(ROUND((COALESCE((SELECT h.salario_semanal FROM empleado_salarios_historial h WHERE h.empleado_id = empleados.id AND h.fecha_inicio <= '$semana_actual_inicio' ORDER BY h.fecha_inicio DESC, h.id DESC LIMIT 1), salario) / 7) * dias_trabajo_default, 2)), 0) AS v FROM empleados WHERE deleted_at IS NULL AND (fecha_salida IS NULL OR fecha_salida = '')");
if ($r) $kpi['nomina_semanal'] = floatval($r->fetch_assoc()['v']);

// Total pagado en la semana actual
$stmt = $conexion->prepare("SELECT COALESCE(SUM(monto_neto), 0) AS v FROM empleado_pagos WHERE semana_inicio = ? AND tipo_pago = 'nomina' AND deleted_at IS NULL");
$stmt->bind_param('s', $semana_actual_inicio);
$stmt->execute();
$kpi['pagado_semana'] = floatval($stmt->get_result()->fetch_assoc()['v']);
$stmt->close();

$exito = $_GET['exito'] ?? '';
$error = $_GET['error'] ?? '';
// ─── Reporte anual de aguinaldo (recurrente por año) ────────
$aguinaldo_anio = preg_match('/^\d{4}$/', $_GET['aguinaldo_anio'] ?? '')
    ? intval($_GET['aguinaldo_anio'])
    : intval($hoy->format('Y'));
$aguinaldo_base = (($_GET['aguinaldo_base'] ?? '365') === '360') ? 360 : 365;
$aguinaldo_incluir_bajas = !empty($_GET['aguinaldo_bajas']);

$fecha_corte_default = sprintf('%04d-12-31', $aguinaldo_anio);
$aguinaldo_corte = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['aguinaldo_corte'] ?? '')
    ? $_GET['aguinaldo_corte']
    : $fecha_corte_default;
if (substr($aguinaldo_corte, 0, 4) !== sprintf('%04d', $aguinaldo_anio)) {
    $aguinaldo_corte = $fecha_corte_default;
}

$inicio_anio_dt = new DateTime(sprintf('%04d-01-01', $aguinaldo_anio));
$corte_dt = new DateTime($aguinaldo_corte);
if ($corte_dt < $inicio_anio_dt) {
    $corte_dt = clone $inicio_anio_dt;
}

$sql_ag = "SELECT id, nombre, apellido_paterno, apellido_materno, posicion_actual, COALESCE((SELECT h.salario_semanal FROM empleado_salarios_historial h WHERE h.empleado_id = empleados.id AND h.fecha_inicio <= '$semana_actual_inicio' ORDER BY h.fecha_inicio DESC, h.id DESC LIMIT 1), salario) AS salario, fecha_ingreso, fecha_salida
           FROM empleados
           WHERE deleted_at IS NULL
             AND fecha_ingreso IS NOT NULL AND fecha_ingreso <> ''";
if (!$aguinaldo_incluir_bajas) {
    $sql_ag .= " AND (fecha_salida IS NULL OR fecha_salida = '')";
}
$sql_ag .= " ORDER BY fecha_salida IS NOT NULL ASC, nombre ASC, apellido_paterno ASC";

$reporte_aguinaldo = [];
$total_aguinaldo_monto = 0.0;
$total_aguinaldo_dias_prop = 0.0;

$res_ag = $conexion->query($sql_ag);
if ($res_ag) {
    while ($emp = $res_ag->fetch_assoc()) {
        $f_ing = new DateTime($emp['fecha_ingreso']);
        $eff_ini = ($f_ing > $inicio_anio_dt) ? clone $f_ing : clone $inicio_anio_dt;

        $eff_fin = clone $corte_dt;
        $es_baja = false;
        if (!empty($emp['fecha_salida']) && $emp['fecha_salida'] !== '0000-00-00') {
            $f_sal = new DateTime($emp['fecha_salida']);
            $es_baja = true;
            if ($f_sal < $eff_fin) {
                $eff_fin = clone $f_sal;
            }
        }

        if ($eff_fin < $eff_ini) {
            $dias_trab = 0;
        } else {
            $dias_trab = intval($eff_ini->diff($eff_fin)->days) + 1;
        }
        $dias_computo = min($dias_trab, $aguinaldo_base);
        $proporcion = ($aguinaldo_base > 0) ? ($dias_computo / $aguinaldo_base) : 0;
        $dias_aguinaldo = $proporcion * 15.0;

        $salario_sem = floatval($emp['salario']);
        $salario_dia = $salario_sem / 7.0;
        $monto_aguinaldo = round($dias_aguinaldo * $salario_dia, 2);

        $nombre_completo = trim($emp['nombre'] . ' ' . $emp['apellido_paterno'] . ' ' . $emp['apellido_materno']);
        $reporte_aguinaldo[] = [
            'id' => intval($emp['id']),
            'nombre' => $nombre_completo,
            'puesto' => $emp['posicion_actual'] ?: '-',
            'fecha_ingreso' => $emp['fecha_ingreso'],
            'fecha_salida' => $emp['fecha_salida'] ?: '',
            'es_baja' => $es_baja,
            'dias_trab' => $dias_trab,
            'dias_computo' => $dias_computo,
            'salario_sem' => $salario_sem,
            'salario_dia' => $salario_dia,
            'dias_aguinaldo' => $dias_aguinaldo,
            'monto' => $monto_aguinaldo,
        ];

        $total_aguinaldo_monto += $monto_aguinaldo;
        $total_aguinaldo_dias_prop += $dias_aguinaldo;
    }
}


// Helper: nombres de días de la semana en español
$dias_es = [
    'Monday' => 'Lunes', 'Tuesday' => 'Martes', 'Wednesday' => 'Miércoles',
    'Thursday' => 'Jueves', 'Friday' => 'Viernes', 'Saturday' => 'Sábado', 'Sunday' => 'Domingo'
];
?>

<?php if ($exito === 'empleado_guardado'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
        <div class="text-sm font-semibold">Empleado guardado correctamente.</div>
    </div>
<?php elseif ($exito === 'empleado_eliminado'): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-trash text-amber-600 text-xl"></i>
        <div class="text-sm font-semibold">Empleado eliminado (soft delete).</div>
    </div>
<?php elseif ($exito === 'pago_registrado'): ?>
    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-money-bill-wave text-emerald-600 text-xl"></i>
        <div class="text-sm font-semibold">Pago registrado correctamente.</div>
    </div>
<?php elseif ($exito === 'pago_eliminado'): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-800 p-4 rounded-2xl mb-5 flex items-center gap-3">
        <i class="fa-solid fa-trash text-amber-600 text-xl"></i>
        <div class="text-sm font-semibold">Pago eliminado.</div>
    </div>
<?php elseif ($error !== ''):
    $errores = [
        'semana_ya_pagada' => 'Esa semana ya fue pagada para este empleado.',
        'datos_invalidos'  => 'Datos inválidos.',
        'sin_empleado'     => 'Empleado no encontrado.',
    ];
    $msg = $errores[$error] ?? 'Error al procesar la solicitud.';
?>
    <div class="bg-red-50 border border-red-200 text-red-800 p-4 rounded-2xl mb-5 flex items-start gap-3">
        <i class="fa-solid fa-circle-exclamation text-red-600 text-xl mt-0.5"></i>
        <div class="text-sm font-semibold"><?= htmlspecialchars($msg) ?></div>
    </div>
<?php endif; ?>

<!-- Semana actual destacada -->
<div class="bg-gradient-to-r from-purple-50 to-pink-50 border border-purple-100 p-4 rounded-2xl mb-5 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
    <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-white flex items-center justify-center text-purple-600 shrink-0">
            <i class="fa-solid fa-calendar-week"></i>
        </div>
        <div>
            <div class="text-[10px] font-extrabold text-purple-700 uppercase tracking-wider">Semana actual</div>
            <div class="font-bold text-slate-800 text-sm">
                <?= date('d/m/Y', strtotime($semana_actual_inicio)) ?> — <?= date('d/m/Y', strtotime($semana_actual_fin)) ?>
            </div>
        </div>
    </div>
    <div class="text-xs text-purple-700">
        <i class="fa-solid fa-money-bill-wave"></i>
        Pago el <strong>viernes <?= date('d/m/Y', strtotime($fecha_pago_default)) ?></strong>
    </div>
</div>

<!-- KPIs -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Empleados</span>
            <i class="fa-solid fa-id-badge text-pink-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-slate-900 num"><?= number_format($kpi['total']) ?></div>
        <div class="text-[10px] text-slate-400 mt-1"><?= $kpi['activos'] ?> activos</div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Nómina semanal</span>
            <i class="fa-solid fa-calculator text-indigo-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-indigo-600 num">$<?= formatoMoneda($kpi['nomina_semanal']) ?></div>
        <div class="text-[10px] text-slate-400 mt-1">esperado</div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Pagado esta semana</span>
            <i class="fa-solid fa-circle-check text-emerald-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-emerald-600 num">$<?= formatoMoneda($kpi['pagado_semana']) ?></div>
    </div>
    <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Pendiente</span>
            <i class="fa-solid fa-hourglass-half text-amber-500"></i>
        </div>
        <div class="text-xl md:text-2xl font-black text-amber-600 num">
            $<?= formatoMoneda(max(0, $kpi['nomina_semanal'] - $kpi['pagado_semana'])) ?>
        </div>
    </div>
</div>

<!-- Encabezado -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
    <div>
        <h2 class="text-xl font-black text-slate-900">Empleados</h2>
        <p class="text-xs text-slate-500 mt-0.5">Gestiona el equipo y registra los pagos semanales</p>
    </div>
    <div class="flex items-center gap-2">
<button onclick="abrirModalEmpleado()"
            class="inline-flex items-center justify-center gap-2 px-5 py-3 bg-pink-600 hover:bg-pink-700 text-white font-bold text-sm rounded-xl shadow-sm transition">
        <i class="fa-solid fa-plus"></i>
        Nuevo empleado
    </button>
    </div>
</div>

<!-- Filtros -->
<form method="GET" action="index.php" class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200 mb-5">
    <input type="hidden" name="modulo" value="empleados">
    <input type="hidden" name="estado" id="filtro-estado" value="<?= htmlspecialchars($estado) ?>">
    <input type="hidden" name="pago" id="filtro-pago" value="<?= htmlspecialchars($pago) ?>">

    <!-- Chips estado -->
    <div class="flex flex-wrap gap-2 mb-3">
        <?php
        $chips_e = [
            ['',          'Todos',     'bg-slate-800 text-white',    'bg-slate-100 text-slate-700 hover:bg-slate-200'],
            ['activos',   'Activos',   'bg-emerald-600 text-white',  'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'],
            ['inactivos', 'Inactivos', 'bg-slate-600 text-white',    'bg-slate-50 text-slate-600 hover:bg-slate-100'],
        ];
        foreach ($chips_e as $c):
            $val = $c[0]; $lbl = $c[1];
            $activo = ($estado === $val);
        ?>
            <button type="button"
                    onclick="document.getElementById('filtro-estado').value='<?= $val ?>'; this.form.submit();"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $activo ? $c[2] : $c[3] ?>">
                <?= $lbl ?>
            </button>
        <?php endforeach; ?>

        <div class="border-l border-slate-200 mx-1"></div>

        <?php
        $chips_p = [
            ['',            'Todos',       'bg-slate-800 text-white',    'bg-slate-100 text-slate-700 hover:bg-slate-200'],
            ['pagados',     'Pagados',     'bg-emerald-600 text-white',  'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'],
            ['pendientes',  'Pendientes',  'bg-amber-500 text-white',    'bg-amber-50 text-amber-700 hover:bg-amber-100'],
        ];
        foreach ($chips_p as $c):
            $val = $c[0]; $lbl = $c[1];
            $activo = ($pago === $val);
        ?>
            <button type="button"
                    onclick="document.getElementById('filtro-pago').value='<?= $val ?>'; this.form.submit();"
                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $activo ? $c[2] : $c[3] ?>">
                <?= $lbl ?> esta semana
            </button>
        <?php endforeach; ?>
    </div>

    <div class="flex flex-col sm:flex-row gap-3 text-xs">
        <div class="flex-1">
            <div style="position:relative;width:100%;"><input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>"
                   placeholder="🔍 Buscar por nombre, apellido o puesto..."
                   class="w-full border border-slate-200 rounded-lg px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none" style="padding-right:60px;"><button type="button" class="voice-search-btn" onclick="(function(b){if(!('webkitSpeechRecognition'in window||'SpeechRecognition'in window)){alert('Tu navegador no soporta búsqueda por voz. Usa Chrome, Edge o Safari.');return;}var SR=window.SpeechRecognition||window.webkitSpeechRecognition;var r=new SR();r.lang='es-MX';r.continuous=false;r.interimResults=false;var input=b.parentNode.querySelector('input[name=buscar]');b.style.background='#ef4444';b.style.color='#fff';r.onresult=function(e){var t=e.results[0][0].transcript;input.value=t;input.dispatchEvent(new Event('input'));b.style.background='#e2e8f0';b.style.color='#64748b';var f=input.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}};r.onerror=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.onend=function(){b.style.background='#e2e8f0';b.style.color='#64748b';};r.start();})(this)" title="Buscar por voz" style="position:absolute;right:34px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;">&#127908;</button><button type="button" class="clear-search-btn" onclick="var i=this.parentNode.querySelector('input[name=buscar]');i.value='';this.style.display='none';var f=i.closest('form');if(f){if(f.requestSubmit)f.requestSubmit();else f.submit();}else i.focus();" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);width:22px;height:22px;border:0;border-radius:50%;background:#e2e8f0;color:#64748b;cursor:pointer;display:none;align-items:center;justify-content:center;padding:0;font-size:11px;line-height:1;font-weight:700;">&times;</button><script>(function(){var s=document.currentScript;var b=s.previousElementSibling;var i=b.parentNode.querySelector("input[name=buscar]");function u(){b.style.display=i.value.trim()?'flex':'none';}u();i.addEventListener('input',u);i.addEventListener('change',u);i.addEventListener('keydown',function(e){if(e.key==='Escape'&&i.value.trim()){e.preventDefault();b.click();}});})();</script></div>
        </div>
        <div class="flex gap-2">
            <a href="index.php?modulo=empleados"
               class="px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-lg transition whitespace-nowrap">
                Limpiar
            </a>
            <button type="submit"
                    class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-lg transition whitespace-nowrap">
                <i class="fa-solid fa-magnifying-glass"></i> Filtrar
            </button>
        </div>
    </div>
</form>

<!-- Tabla -->
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden mb-5">
    <style id="pb-salarios-fiusha-style">
#seccion-salarios { background-color: #ffffff; border-color: #e2e8f0 !important; }
#seccion-salarios > .cursor-pointer { background-color: #ffffff !important; color: inherit; }
#seccion-salarios > .cursor-pointer h3,
#seccion-salarios > .cursor-pointer h3.pb-text-morado,
#seccion-salarios > .cursor-pointer h3 i { color: #d90d98 !important; }
#seccion-salarios > .cursor-pointer p { color: #64748b !important; opacity: 1; }
#btn-toggle-salarios { background-color: #6a0973 !important; color: #ffffff !important; border: none !important; }
#btn-ojito-salarios { background-color: #ffffff !important; color: #334155 !important; border: 1px solid #cbd5e1 !important; }
#btn-ojito-salarios:hover { background-color: #f8fafc !important; }
</style>
<div id="seccion-salarios" class="mt-6 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="p-5 flex flex-wrap items-center justify-between gap-4 cursor-pointer select-none" onclick="toggleSeccionSalarios()">
        <div>
            <h3 class="text-base font-black pb-text-morado flex items-center gap-2">
                <i class="fa-solid fa-money-bill-wave"></i>
                Salarios y Pagos Semanales
            </h3>
            <p class="text-xs text-slate-500">
                Salario semanal · Desglose diario (÷ 7) · Filtros y registro de pagos
            </p>
        </div>
        <button type="button" id="btn-ojito-salarios" title="Ocultar o mostrar salarios" onclick="event.stopPropagation(); toggleOjitoSalarios();" class="no-print inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 text-xs font-bold transition"><i id="ico-ojito-salarios" class="fa-solid fa-eye text-[11px]"></i><span id="txt-ojito-salarios">Mostrar montos</span></button>
                <a href="reporte_pasivo_laboral.php" target="_blank" class="rounded-lg font-bold text-xs transition inline-flex items-center whitespace-nowrap" style="padding: 8px 14px; gap: 6px; background-color: #ffffff; color: #6a0973; border: 1px solid #d8b4fe;" onmouseover="this.style.backgroundColor='#faf5ff'; this.style.borderColor='#6a0973';" onmouseout="this.style.backgroundColor='#ffffff'; this.style.borderColor='#d8b4fe';"><i class="fa-solid fa-scale-balanced"></i><span>Pasivo Laboral</span></a>
        <button type="button" id="btn-toggle-salarios" class="no-print inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg pb-btn-morado text-xs font-bold transition">
            <i id="ico-toggle-salarios" class="fa-solid fa-chevron-down text-[10px]"></i>
            <span id="txt-toggle-salarios">Mostrar</span>
        </button>
    </div>
    <div id="sal-panel-colapsable" class="hidden border-t border-slate-200"><div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200">
                <tr class="text-left text-[10px] font-extrabold text-slate-500 uppercase tracking-wider">
                    <th class="px-4 py-3">Empleado</th>
                    <th class="px-4 py-3 hidden md:table-cell">Puesto</th>
                    <th class="px-4 py-3 text-right hidden sm:table-cell">Salario semanal</th>
                    <th class="px-4 py-3 text-center">Esta semana</th>
                    <th class="px-4 py-3 text-center hidden lg:table-cell">Historial</th>
                    <th class="px-4 py-3 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if ($empleados && $empleados->num_rows > 0): ?>
                <?php $separador_mostrado = false; ?>
                    <?php while ($e = $empleados->fetch_assoc()):
                        $nombre_completo = trim($e['nombre'] . ' ' . $e['apellido_paterno'] . ' ' . ($e['apellido_materno'] ?? ''));
                        $inicial_1 = mb_strtoupper(mb_substr($e['nombre'], 0, 1));
                        $inicial_2 = mb_strtoupper(mb_substr($e['apellido_paterno'], 0, 1));
                        $salario_sem = floatval($e['salario']);
                        $dias_default = intval($e['dias_trabajo_default'] ?? 5);
                        $salario_diario = $salario_sem / 7;
                        $pago_estimado = round($salario_diario * $dias_default, 2);
                        $num_pagos_semana = intval($e['num_pagos_semana'] ?? 0);
                        $monto_pagado = floatval($e['monto_pagado_semana'] ?? 0);
                        $num_pagos = intval($e['num_pagos'] ?? 0);
                        $total_hist = floatval($e['total_pagado_historico'] ?? 0);
                        $es_activo = empty($e['fecha_salida']);
                        if (!$es_activo && !$separador_mostrado && $estado !== 'inactivos') {
                            $separador_mostrado = true;
                            echo '<tr><td colspan="6" class="bg-slate-100 px-4 py-3 border-t-2 border-slate-300"><div class="flex items-center gap-2 text-slate-700 text-xs font-black uppercase tracking-wider"><i class="fa-solid fa-user-slash text-red-500"></i> Dados de baja</div></td></tr>';
                        }
                    ?>
                        <tr class="hover:bg-slate-50 transition <?= !$es_activo ? 'opacity-60' : '' ?>">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-pink-500 to-purple-600 text-white flex items-center justify-center font-black text-sm shrink-0">
                                        <?= $inicial_1 . $inicial_2 ?>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="font-bold text-slate-800 truncate"><?= htmlspecialchars($nombre_completo) ?></div>
                                        <div class="text-[10px] text-slate-400">
                                            <?php if (!$es_activo): ?>
                                                <span class="text-red-500 font-bold"><i class="fa-solid fa-user-slash"></i> Inactivo</span>
                                            <?php else: ?>
                                                <span class="text-emerald-600 font-bold"><i class="fa-solid fa-circle-check"></i> Activo</span>
                                            <?php endif; ?>
                                            <?php if (($e['tipo_jornada'] ?? 'completo') === 'parcial'): ?>
                                                · <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded bg-blue-100 text-blue-700 text-[9px] font-bold">
                                                    <i class="fa-solid fa-clock"></i> Medio tiempo
                                                </span>
                                            <?php else: ?>
                                                · <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 text-[9px] font-bold">
                                                    <i class="fa-solid fa-briefcase"></i> Completo
                                                </span>
                                            <?php endif; ?>
                                            · desde <?= $e['fecha_ingreso'] ? date('d/m/Y', strtotime($e['fecha_ingreso'])) : 'N/D' ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 hidden md:table-cell">
                                <?php if (!empty($e['posicion_actual'])): ?>
                                    <span class="inline-flex px-2 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-700">
                                        <?= htmlspecialchars($e['posicion_actual']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-slate-300 text-xs">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-right hidden sm:table-cell">
                                <div class="font-extrabold text-slate-800 num">$<?= formatoMoneda($salario_sem) ?></div>
                                <div class="text-[10px] text-slate-400">
                                    $<?= formatoMoneda($salario_diario) ?>/día × <?= $dias_default ?>d
                                </div>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <?php
                                $factor_sem = isset($e['factor_semana_actual']) && $e['factor_semana_actual'] !== null 
                                    ? floatval($e['factor_semana_actual']) 
                                    : 1.00;
                                $factor_aus = 1.00;
                                if (!empty($e['ausencia_tipo']) && $e['ausencia_porcentaje'] !== null) {
                                    $factor_aus = floatval($e['ausencia_porcentaje']) / 100;
                                }
                                $monto_esperado = round(($salario_sem / 7) * $dias_default * $factor_sem * $factor_aus, 2);
                                $pagado_total = $monto_pagado;
                                $saldo = max(0, $monto_esperado - $pagado_total);
                                $es_completo = ($pagado_total >= $monto_esperado - 0.01 && $pagado_total > 0);
                                $es_parcial = ($pagado_total > 0 && !$es_completo);
                                $es_sin_pago = ($pagado_total <= 0);

                                $aus_tipo = $e['ausencia_tipo'] ?? null;
                                $aus_pct  = $e['ausencia_porcentaje'] !== null ? floatval($e['ausencia_porcentaje']) : null;
                                $aus_badge = null;
                                if ($aus_tipo === 'vacaciones') {
                                    $aus_badge = ['bg-blue-100 text-blue-700', 'fa-umbrella-beach', 'Vacaciones'];
                                } elseif ($aus_tipo === 'permiso') {
                                    $aus_badge = ['bg-slate-200 text-slate-700', 'fa-user-slash', 'Permiso sin goce'];
                                } elseif ($aus_tipo === 'descanso') {
                                    $aus_badge = ['bg-amber-100 text-amber-700', 'fa-mug-hot', 'Descanso' . ($aus_pct !== null && $aus_pct < 100 ? ' ' . intval($aus_pct) . '%' : '')];
                                } elseif ($aus_tipo === 'otra') {
                                    $aus_badge = ['bg-purple-100 text-purple-700', 'fa-circle-info', 'Otra' . ($aus_pct !== null ? ' ' . intval($aus_pct) . '%' : '')];
                                }
                                ?>
                                <?php if ($aus_badge): ?>
                                    <div class="mb-1">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[9px] font-bold <?= $aus_badge[0] ?>" title="Ausencia activa: <?= htmlspecialchars($e['ausencia_inicio'] ?? '') ?> a <?= htmlspecialchars($e['ausencia_fin'] ?? '') ?>">
                                            <i class="fa-solid <?= $aus_badge[1] ?>"></i> <?= $aus_badge[2] ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                                <?php if ($es_completo): ?>
                                    <div class="inline-flex flex-col items-center gap-0.5">
                                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-[10px] font-bold bg-emerald-100 text-emerald-700">
                                            <i class="fa-solid fa-check-circle"></i> Completo
                                        </span>
                                        <span class="text-[10px] text-emerald-600 font-bold">$<?= formatoMoneda($pagado_total) ?></span>
                                        <button type="button"
                                                title="Registrar pago adicional (bono tardío, ajuste, etc.)"
                                                onclick='abrirModalPago(<?= htmlspecialchars(json_encode([
                                                    "id" => intval($e["id"]),
                                                    "nombre" => $nombre_completo,
                                                    "salario" => $salario_sem,
                                                    "dias_default" => $dias_default,
                                                    "jornada" => $e["tipo_jornada"] ?? "completo",
                                                    "pagado" => $pagado_total,
                                                    "esperado" => $monto_esperado,
                                                    "saldo" => 0,
                                                ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>) '
                                                class="mt-0.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-100 hover:bg-slate-200 text-slate-600 hover:text-slate-800 font-bold text-[9px] transition">
                                            <i class="fa-solid fa-plus"></i> Pago extra
                                        </button>
                                    </div>
                                <?php elseif ($monto_esperado <= 0.01): ?>
                                    <div class="inline-flex flex-col items-center gap-0.5">
                                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-[10px] font-bold bg-slate-200 text-slate-600">
                                            <i class="fa-solid fa-ban"></i> Sin pago
                                        </span>
                                        <span class="text-[10px] text-slate-500">No aplica esta semana</span>
                                    </div>
                                <?php elseif ($es_parcial): ?>
                                    <div class="inline-flex flex-col items-center gap-0.5">
                                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-[10px] font-bold bg-amber-100 text-amber-700">
                                            <i class="fa-solid fa-hourglass-half"></i> Parcial
                                        </span>
                                        <span class="text-[10px] text-slate-600">
                                            <strong class="text-amber-700">$<?= formatoMoneda($pagado_total) ?></strong>
                                            de $<?= formatoMoneda($monto_esperado) ?>
                                        </span>
                                        <button type="button"
                                                onclick='abrirModalPago(<?= htmlspecialchars(json_encode([
                                                    "id" => intval($e["id"]),
                                                    "nombre" => $nombre_completo,
                                                    "salario" => $salario_sem,
                                                    "dias_default" => $dias_default,
                                                    "jornada" => $e["tipo_jornada"] ?? "completo",
                                                    "pagado" => $pagado_total,
                                                    "esperado" => $monto_esperado,
                                                    "saldo" => $saldo,
                                                ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>) '
                                                class="mt-0.5 inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-500 hover:bg-amber-600 text-white font-bold text-[10px] shadow-sm transition">
                                            <i class="fa-solid fa-plus-circle"></i> Abonar $<?= formatoMoneda($saldo) ?>
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <div class="inline-flex flex-col items-center gap-0.5">
                                        <button type="button"
                                                onclick='abrirModalPago(<?= htmlspecialchars(json_encode([
                                                    "id" => intval($e["id"]),
                                                    "nombre" => $nombre_completo,
                                                    "salario" => $salario_sem,
                                                    "dias_default" => $dias_default,
                                                    "jornada" => $e["tipo_jornada"] ?? "completo",
                                                    "pagado" => 0,
                                                    "esperado" => $monto_esperado,
                                                    "saldo" => $monto_esperado,
                                                ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>) '
                                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-gradient-to-r from-pink-600 to-purple-600 hover:from-pink-700 hover:to-purple-700 text-white font-bold text-[10px] shadow-sm transition">
                                            <i class="fa-solid fa-money-bill-wave"></i> Pagar
                                        </button>
                                        <span class="text-[10px] text-slate-400">≈ $<?= formatoMoneda($monto_esperado) ?></span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-center hidden lg:table-cell">
                                <?php if ($num_pagos === 0): ?>
                                    <span class="text-slate-300 text-xs">Sin pagos</span>
                                <?php else: ?>
                                    <button type="button"
                                            onclick="verHistorial(<?= intval($e['id']) ?>, '<?= htmlspecialchars(addslashes($nombre_completo)) ?>')"
                                            class="text-pink-600 hover:underline text-xs font-bold">
                                        <i class="fa-solid fa-clock-rotate-left"></i> <?= $num_pagos ?> pagos
                                    </button>
                                        <button type="button" onclick="abrirHistorialSalarios(<?= (int)$e['id'] ?>)" title="Historial salarial y aumentos" class="w-8 h-8 rounded-lg bg-purple-50 hover:bg-[#6a0973] text-[#6a0973] hover:text-white transition inline-flex items-center justify-center"><i class="fa-solid fa-money-bill-trend-up text-xs"></i></button>
                                        <button type="button" onclick="abrirCalculadoraSalida(<?= (int)$e['id'] ?>)" title="Calcular finiquito o liquidación (LFT)" class="w-8 h-8 rounded-lg transition inline-flex items-center justify-center cursor-pointer" style="background-color:#fef3c7; color:#b45309;" onmouseover="this.style.backgroundColor='#d97706';this.style.color='#ffffff'" onmouseout="this.style.backgroundColor='#fef3c7';this.style.color='#b45309'"><i class="fa-solid fa-calculator text-xs"></i></button>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex justify-end gap-1">
                                    <button type="button"
                                            onclick='abrirModalEditarEmpleado(<?= htmlspecialchars(json_encode($e, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)'
                                            class="inline-flex w-8 h-8 items-center justify-center rounded-lg bg-slate-100 hover:bg-blue-100 text-slate-500 hover:text-blue-600 transition"
                                            title="Editar">
                                        <i class="fa-solid fa-pen text-xs"></i>
                                    </button>
                                    <button type="button"
                                            onclick='abrirModalAusencia(<?= intval($e["id"]) ?>, <?= htmlspecialchars(json_encode($nombre_completo), ENT_QUOTES) ?>)'
                                            class="inline-flex w-8 h-8 items-center justify-center rounded-lg bg-slate-100 hover:bg-purple-100 text-slate-500 hover:text-purple-600 transition"
                                            title="Registrar ausencia">
                                        <i class="fa-solid fa-umbrella-beach text-xs"></i>
                                    </button>
                                    <button type="button"
                                            onclick="verHistorialAusencias(<?= intval($e['id']) ?>, '<?= htmlspecialchars(addslashes($nombre_completo)) ?>')"
                                            class="inline-flex w-8 h-8 items-center justify-center rounded-lg bg-slate-100 hover:bg-teal-100 text-slate-500 hover:text-teal-600 transition"
                                            title="Ver historial de ausencias">
                                        <i class="fa-solid fa-clock-rotate-left text-xs"></i>
                                    </button>
                                    <?php if ($es_activo && $rol_usuario === 'superadmin'): ?>
                                        <button type="button"
                                                onclick='abrirModalDarBaja(<?= intval($e["id"]) ?>, <?= htmlspecialchars(json_encode($nombre_completo), ENT_QUOTES) ?>)'
                                                class="inline-flex w-8 h-8 items-center justify-center rounded-lg bg-slate-100 hover:bg-amber-100 text-slate-500 hover:text-amber-600 transition"
                                                title="Dar de baja">
                                            <i class="fa-solid fa-door-open text-xs"></i>
                                        </button>
                                    <?php endif; ?>
                                    <form method="POST" action="../guardar_empleado.php" class="inline"
                                          onsubmit="return confirm('¿Eliminar al empleado &quot;<?= htmlspecialchars(addslashes($nombre_completo)) ?>&quot;?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                        <input type="hidden" name="volver" value="admin_v2">
                                        <input type="hidden" name="volver_url" value="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">
                                        <input type="hidden" name="eliminar" value="<?= intval($e['id']) ?>">
                                        <button type="submit"
                                                class="inline-flex w-8 h-8 items-center justify-center rounded-lg bg-slate-100 hover:bg-red-100 text-slate-500 hover:text-red-600 transition"
                                                title="Eliminar">
                                            <i class="fa-solid fa-trash text-xs"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="px-4 py-12 text-center text-slate-400">
                            <i class="fa-solid fa-id-badge text-3xl mb-2 block"></i>
                            No hay empleados que coincidan con los filtros.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<!-- Reporte Anual de Aguinaldo -->
<style>
@media print {
    body * { visibility: hidden; }
    #seccion-aguinaldo, #seccion-aguinaldo * { visibility: visible; }
    #seccion-aguinaldo { position: absolute; left: 0; top: 0; width: 100%; box-shadow: none !important; border: none !important; }
    .no-print { display: none !important; }
}
</style>
<?php
// Pagos y metas de aguinaldo registrados para el año del reporte
$ag_pagos_map = [];
$ag_metas_map = [];
$stmtAgP = $conexion->prepare("
    SELECT empleado_id, COALESCE(SUM(monto_neto), 0) AS pagado
    FROM empleado_pagos
    WHERE tipo_pago = 'aguinaldo' AND anio_correspondiente = ? AND deleted_at IS NULL
    GROUP BY empleado_id
");
if ($stmtAgP) {
    $stmtAgP->bind_param('i', $aguinaldo_anio);
    $stmtAgP->execute();
    $resAgP = $stmtAgP->get_result();
    while ($rp = $resAgP->fetch_assoc()) {
        $ag_pagos_map[intval($rp['empleado_id'])] = floatval($rp['pagado']);
    }
    $stmtAgP->close();
}
$stmtAgM = $conexion->prepare("SELECT empleado_id, monto_asignado FROM empleado_aguinaldos_meta WHERE anio = ?");
if ($stmtAgM) {
    $stmtAgM->bind_param('i', $aguinaldo_anio);
    $stmtAgM->execute();
    $resAgM = $stmtAgM->get_result();
    while ($rm = $resAgM->fetch_assoc()) {
        $ag_metas_map[intval($rm['empleado_id'])] = floatval($rm['monto_asignado']);
    }
    $stmtAgM->close();
}
$total_aguinaldo_pagado = 0.0;
$total_aguinaldo_saldo  = 0.0;
?>
<style>
.pb-bg-magenta  { background-color: #d90d98 !important; color: #ffffff !important; }
.pb-bg-morado   { background-color: #6a0973 !important; color: #ffffff !important; }
.pb-bg-turquesa { background-color: #09cddb !important; color: #ffffff !important; }
.pb-bg-dorado   { background-color: #f6eaf8 !important; color: #6a0973 !important; border: 1px solid #6a0973 !important; }
.pb-btn-magenta { background-color: #d90d98 !important; color: #ffffff !important; }
.pb-btn-magenta:hover { background-color: #6a0973 !important; }
.pb-btn-morado  { background-color: #6a0973 !important; color: #ffffff !important; }
.pb-btn-morado:hover { background-color: #d90d98 !important; }
.pb-text-magenta  { color: #d90d98 !important; }
.pb-text-morado   { color: #6a0973 !important; }
.pb-text-turquesa { color: #0694a2 !important; }
.pb-text-dorado   { color: #6a0973 !important; }
.pb-border-morado   { border-color: #6a0973 !important; }
.pb-border-turquesa { border-color: #09cddb !important; }
.pb-border-dorado   { border-color: #6a0973 !important; }
.pb-border-magenta-soft { border-color: rgba(217, 13, 152, 0.35) !important; }
</style>

    </div>
</div>
<div id="seccion-aguinaldo" class="mt-8 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="p-5 flex flex-wrap items-center justify-between gap-4 cursor-pointer select-none" onclick="toggleSeccionAguinaldo()">
        <div>
            <h3 class="text-base font-black pb-text-morado flex items-center gap-2">
                <i class="fa-solid fa-gift"></i>
                Reporte de Aguinaldo <?= htmlspecialchars((string)$aguinaldo_anio) ?>
            </h3>
            <p class="text-xs text-slate-500">
                15 días por año proporcionales · Base <?= $aguinaldo_base ?> días · Salario diario = Salario semanal ÷ 7 · Corte al <?= htmlspecialchars($corte_dt->format('d/m/y')) ?>
            </p>
        </div>
        <button type="button" id="btn-toggle-aguinaldo" class="no-print inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg pb-btn-morado text-xs font-bold transition">
            <i id="ico-toggle-aguinaldo" class="fa-solid fa-chevron-down text-[10px]"></i>
            <span id="txt-toggle-aguinaldo">Mostrar</span>
        </button>
    </div>

    <div id="ag-panel-colapsable" class="hidden border-t border-slate-200">
        <div class="px-5 py-3 bg-slate-50/70 border-b border-slate-200 flex flex-wrap items-center justify-end gap-2 no-print">
            <form method="GET" onsubmit="sessionStorage.setItem('ag_reopen','1')" class="flex flex-wrap items-center gap-2">
                <?php foreach ($_GET as $k => $v): ?>
                    <?php if (!in_array($k, ['aguinaldo_anio', 'aguinaldo_base', 'aguinaldo_corte', 'aguinaldo_bajas'], true) && is_scalar($v)): ?>
                        <input type="hidden" name="<?= htmlspecialchars($k) ?>" value="<?= htmlspecialchars((string)$v) ?>">
                    <?php endif; ?>
                <?php endforeach; ?>
                <label class="text-xs font-semibold text-slate-600">Año:
                    <input type="number" name="aguinaldo_anio" min="2020" max="2099" value="<?= $aguinaldo_anio ?>" class="ml-1 w-20 px-2 py-1.5 text-xs border border-slate-300 rounded-lg">
                </label>
                <label class="text-xs font-semibold text-slate-600">Corte:
                    <input type="date" name="aguinaldo_corte" value="<?= htmlspecialchars($corte_dt->format('Y-m-d')) ?>" class="ml-1 px-2 py-1.5 text-xs border border-slate-300 rounded-lg">
                </label>
                <select name="aguinaldo_base" class="px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                    <option value="365" <?= $aguinaldo_base === 365 ? 'selected' : '' ?>>Base 365</option>
                    <option value="360" <?= $aguinaldo_base === 360 ? 'selected' : '' ?>>Base 360</option>
                </select>
                <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 px-2">
                    <input type="checkbox" name="aguinaldo_bajas" value="1" <?= $aguinaldo_incluir_bajas ? 'checked' : '' ?>>
                    Incluir bajas
                </label>
                <button type="submit" class="px-3 py-1.5 text-xs font-bold rounded-lg bg-slate-900 text-white hover:bg-slate-800 transition">
                    Calcular
                </button>
            </form>
            <button type="button" onclick="exportarAguinaldoCSV()" class="px-3 py-1.5 text-xs font-bold rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 transition">
                Exportar CSV
            </button>
            <button type="button" onclick="window.print()" class="px-3 py-1.5 text-xs font-bold rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 transition">
                Imprimir
            </button>
        </div>

    <div class="overflow-x-auto">
        <table id="tabla-aguinaldo" class="w-full text-sm">
            <thead class="bg-slate-50 text-slate-600 text-xs uppercase border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3 text-left">Empleado</th>
                    <th class="px-4 py-3 text-center">Ingreso</th>
                    <th class="px-4 py-3 text-right">Días <?= $aguinaldo_anio ?></th>
                    <th class="px-4 py-3 text-right">Sal. semanal</th>
                    <th class="px-4 py-3 text-right">Sal. diario (÷7)</th>
                    <th class="px-4 py-3 text-right">Días aguinaldo</th>
                    <th class="px-4 py-3 text-right">Aguinaldo</th>
                    <th class="px-4 py-3 text-right">Pagado</th>
                    <th class="px-4 py-3 text-right">Saldo</th>
                    <th class="px-4 py-3 text-center">Estado</th>
                    <th class="px-4 py-3 text-center no-print">Acción</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (!empty($reporte_aguinaldo)): ?>
                    <?php foreach ($reporte_aguinaldo as $row): ?>
                        <tr class="<?= $row['es_baja'] ? 'bg-amber-50/40 text-slate-500' : 'hover:bg-slate-50/70' ?>">
                            <td class="px-4 py-2.5 font-medium text-slate-800">
                                <?= htmlspecialchars($row['nombre']) ?>
                                <?php if ($row['es_baja']): ?>
                                    <span class="ml-1.5 px-1.5 py-0.5 text-[10px] font-bold rounded pb-bg-dorado">Baja <?= htmlspecialchars($row['fecha_salida']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-2.5 text-center text-xs text-slate-600 whitespace-nowrap"><?= !empty($row['fecha_ingreso']) ? date('d/m/y', strtotime($row['fecha_ingreso'])) : '-' ?></td>
                            <td class="px-4 py-2.5 text-right tabular-nums"><?= $row['dias_computo'] ?><?= $row['dias_trab'] > $row['dias_computo'] ? ' (' . $row['dias_trab'] . ')' : '' ?></td>
                            <td class="px-4 py-2.5 text-right tabular-nums">$<?= number_format($row['salario_sem'], 2) ?></td>
                            <td class="px-4 py-2.5 text-right tabular-nums">$<?= number_format($row['salario_dia'], 2) ?></td>
                            <td class="px-4 py-2.5 text-right tabular-nums"><?= number_format($row['dias_aguinaldo'], 2) ?></td>
                            <td class="px-4 py-2.5 text-right font-bold tabular-nums text-slate-900">$<?= number_format($row['monto'], 2) ?></td>
                            <?php
                                $ag_emp_id   = intval($row['id']);
                                $ag_meta_man = $ag_metas_map[$ag_emp_id] ?? 0.0;
                                $ag_objetivo = ($ag_meta_man > 0) ? $ag_meta_man : floatval($row['monto']);
                                $ag_pagado   = $ag_pagos_map[$ag_emp_id] ?? 0.0;
                                $ag_saldo    = max(0.0, round($ag_objetivo - $ag_pagado, 2));
                                $total_aguinaldo_pagado += $ag_pagado;
                                $total_aguinaldo_saldo  += $ag_saldo;
                                if ($ag_objetivo > 0 && $ag_pagado >= $ag_objetivo) {
                                    $ag_st_txt = 'Liquidado';
                                    $ag_st_cls = 'pb-bg-morado';
                                } elseif ($ag_pagado > 0) {
                                    $ag_st_txt = 'Parcial';
                                    $ag_st_cls = 'pb-bg-turquesa';
                                } else {
                                    $ag_st_txt = 'Pendiente';
                                    $ag_st_cls = 'pb-bg-dorado';
                                }
                            ?>
                            <td class="px-4 py-2.5 text-right tabular-nums <?= $ag_pagado > 0 ? 'font-bold pb-text-turquesa' : 'text-slate-400' ?>">$<?= number_format($ag_pagado, 2) ?></td>
                            <td class="px-4 py-2.5 text-right tabular-nums <?= $ag_saldo > 0 ? 'font-bold pb-text-dorado' : 'pb-text-morado' ?>">$<?= number_format($ag_saldo, 2) ?></td>
                            <td class="px-4 py-2.5 text-center">
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold <?= $ag_st_cls ?>"><?= $ag_st_txt ?></span>
                            </td>
                            <td class="px-4 py-2.5 text-center no-print">
                                <?php if ($rol_usuario === 'superadmin'): ?>
                                    <button type="button"
                                            onclick='abrirModalAguinaldo(<?= $ag_emp_id ?>, <?= htmlspecialchars(json_encode($row["nombre"]), ENT_QUOTES) ?>, <?= intval($aguinaldo_anio) ?>, <?= number_format($ag_objetivo, 2, ".", "") ?>)'
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg pb-btn-magenta text-[11px] font-bold transition">
                                        <i class="fa-solid fa-gift text-[10px]"></i> <?= $ag_pagado > 0 ? 'Pagar / Ver' : 'Pagar' ?>
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="11" class="px-4 py-6 text-center text-slate-400 text-xs">No hay empleados elegibles para el año y filtros seleccionados.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
            <tfoot class="bg-slate-50 border-t-2 border-slate-200 font-bold text-slate-900">
                <tr>
                    <td colspan="5" class="px-4 py-3 text-right text-xs uppercase">Total (<?= count($reporte_aguinaldo) ?> empleados)</td>
                    <td class="px-4 py-3 text-right tabular-nums"><?= number_format($total_aguinaldo_dias_prop, 2) ?> d</td>
                    <td class="px-4 py-3 text-right tabular-nums pb-text-morado">$<?= number_format($total_aguinaldo_monto, 2) ?></td>
                    <td class="px-4 py-3 text-right tabular-nums pb-text-turquesa">$<?= number_format($total_aguinaldo_pagado, 2) ?></td>
                    <td class="px-4 py-3 text-right tabular-nums pb-text-dorado">$<?= number_format($total_aguinaldo_saldo, 2) ?></td>
                    <td colspan="2" class="px-4 py-3 no-print"></td>
                </tr>
            </tfoot>
        </table>
    </div>
    </div>
</div>


<!-- Modal: Nuevo/Editar empleado -->
<div id="modal-empleado" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalEmpleado()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-lg bg-white shadow-2xl flex flex-col">
        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 id="emp-modal-titulo" class="font-black text-slate-900 text-base">Nuevo empleado</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Los campos con * son obligatorios</p>
            </div>
            <button onclick="cerrarModalEmpleado()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" action="../guardar_empleado.php" class="flex flex-col flex-1 min-h-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="volver" value="admin_v2">
                                        <input type="hidden" name="volver_url" value="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">
            <input type="hidden" name="id_empleado" id="emp-id" value="">

            <div class="flex-1 overflow-y-auto p-5 space-y-4 text-sm">

                <div class="text-[10px] font-extrabold text-slate-500 uppercase tracking-wider">Datos personales</div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Nombre *</label>
                        <input type="text" name="nombre" id="emp-nombre" required maxlength="100"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Apellido paterno *</label>
                        <input type="text" name="apellido_paterno" id="emp-ap" required maxlength="100"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Apellido materno</label>
                    <input type="text" name="apellido_materno" id="emp-am" maxlength="100"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Fecha de nacimiento</label>
                    <input type="date" name="fecha_nacimiento" id="emp-fnac"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div class="text-[10px] font-extrabold text-slate-500 uppercase tracking-wider pt-2">Puesto y salario</div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Puesto inicial</label>
                        <input type="text" name="posicion_inicial" id="emp-pos-ini" maxlength="100"
                               placeholder="Ej. Empapelado"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Puesto actual</label>
                        <input type="text" name="posicion_actual" id="emp-pos-act" maxlength="100"
                               placeholder="Ej. Armador"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Salario semanal *</label>
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm">$</span>
                            <input type="number" step="0.01" min="0" name="salario" id="emp-salario" required
                                   oninput="actualizarCalculoSemanal()"
                                   class="w-full border border-slate-200 rounded-xl pl-7 pr-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Días por semana</label>
                        <input type="number" min="1" max="7" name="dias_trabajo_default" id="emp-dias" value="5"
                               oninput="actualizarCalculoSemanal()"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Tipo de jornada *</label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="cursor-pointer">
                            <input type="radio" name="tipo_jornada" value="completo" class="peer sr-only" checked>
                            <div class="px-3 py-3 rounded-xl border-2 border-slate-200 peer-checked:border-emerald-500 peer-checked:bg-emerald-50 transition text-center">
                                <i class="fa-solid fa-briefcase text-emerald-500 text-base mb-1"></i>
                                <div class="text-[11px] font-bold text-emerald-700">Tiempo completo</div>
                                <div class="text-[9px] text-slate-400">Jornada de 8 hrs</div>
                            </div>
                        </label>
                        <label class="cursor-pointer">
                            <input type="radio" name="tipo_jornada" value="parcial" class="peer sr-only">
                            <div class="px-3 py-3 rounded-xl border-2 border-slate-200 peer-checked:border-blue-500 peer-checked:bg-blue-50 transition text-center">
                                <i class="fa-solid fa-clock text-blue-500 text-base mb-1"></i>
                                <div class="text-[11px] font-bold text-blue-700">Medio tiempo</div>
                                <div class="text-[9px] text-slate-400">Media jornada (50%)</div>
                            </div>
                        </label>
                    </div>
                </div>

                <div class="bg-indigo-50 border border-indigo-100 rounded-xl p-3 text-xs">
                    <div class="text-[10px] font-extrabold text-indigo-700 uppercase tracking-wider mb-1">Cálculo semanal</div>
                    <div class="text-indigo-900">
                        Salario diario: <strong>$<span id="calc-diario">0.00</span></strong>
                        · Pago esperado: <strong>$<span id="calc-pago">0.00</span></strong>
                    </div>
                </div>

                <div class="text-[10px] font-extrabold text-slate-500 uppercase tracking-wider pt-2">Fechas</div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Fecha de ingreso</label>
                        <input type="date" name="fecha_ingreso" id="emp-fing"
                               oninput="actualizarAntiguedad()"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        <div id="emp-antiguedad" class="text-[10px] text-slate-500 mt-1 italic hidden">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                            Antigüedad: <span id="emp-antiguedad-txt">—</span>
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Fecha de salida</label>
                        <input type="date" name="fecha_salida" id="emp-fsal"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                </div>

                <div class="text-[10px] font-extrabold text-slate-500 uppercase tracking-wider pt-2">Documentos (opcional)</div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Número de seguro social</label>
                    <input type="text" name="numero_seguro" id="emp-nss" maxlength="50"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">RFC</label>
                        <input type="text" name="rfc" id="emp-rfc" maxlength="20"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">CURP</label>
                        <input type="text" name="curp" id="emp-curp" maxlength="25"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Comentarios</label>
                    <textarea name="comentarios" id="emp-comentarios" rows="2"
                              class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none"></textarea>
                </div>

            </div>

            <div class="border-t border-slate-200 p-4 shrink-0 bg-slate-50 flex gap-2">
                <button type="button" onclick="cerrarModalEmpleado()"
                        class="px-5 py-3 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">
                    Cancelar
                </button>
                <button type="submit"
                        class="flex-1 py-3 bg-gradient-to-r from-pink-600 to-purple-600 hover:from-pink-700 hover:to-purple-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span id="emp-modal-btn-texto">Crear empleado</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Dar de baja -->
<div id="modal-dar-baja" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalDarBaja()"></div>
    <div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md pointer-events-auto max-h-[90vh] flex flex-col">

            <div class="h-14 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
                <div>
                    <h3 class="font-black text-slate-900 text-base">
                        <i class="fa-solid fa-door-open text-amber-600"></i>
                        Dar de baja
                    </h3>
                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider">Proceso formal de baja</p>
                </div>
                <button onclick="cerrarModalDarBaja()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-amber-100 text-slate-600 hover:text-amber-600 transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form method="POST" action="../guardar_empleado.php" class="p-5 space-y-4 overflow-y-auto">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="volver" value="admin_v2">
                                        <input type="hidden" name="volver_url" value="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">
                <input type="hidden" name="accion" value="dar_baja">
                <input type="hidden" name="id_empleado" id="baja-id" value="">

                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 text-xs">
                    <div><strong class="text-slate-500">Empleado:</strong> <span id="baja-nombre" class="font-bold text-slate-800">—</span></div>
                </div>

                <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs flex items-start gap-2">
                    <i class="fa-solid fa-triangle-exclamation text-amber-600 mt-0.5"></i>
                    <div class="text-amber-800">
                        Esta acción <strong>desactiva al empleado y su acceso al sistema</strong>. El registro queda en historial.
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-2">Tipo de baja *</label>
                    <div class="space-y-2">
                        <label class="cursor-pointer block">
                            <input type="radio" name="tipo_baja" value="voluntaria" class="peer sr-only" required>
                            <div class="flex items-center gap-3 px-3 py-2.5 rounded-xl border-2 border-slate-200 peer-checked:border-amber-500 peer-checked:bg-amber-50 transition">
                                <i class="fa-solid fa-hand-peace text-slate-400"></i>
                                <div>
                                    <div class="font-bold text-slate-800 text-xs">Baja voluntaria</div>
                                    <div class="text-[10px] text-slate-500">El empleado renunció</div>
                                </div>
                            </div>
                        </label>
                        <label class="cursor-pointer block">
                            <input type="radio" name="tipo_baja" value="cese" class="peer sr-only">
                            <div class="flex items-center gap-3 px-3 py-2.5 rounded-xl border-2 border-slate-200 peer-checked:border-red-500 peer-checked:bg-red-50 transition">
                                <i class="fa-solid fa-user-slash text-slate-400"></i>
                                <div>
                                    <div class="font-bold text-slate-800 text-xs">Cese</div>
                                    <div class="text-[10px] text-slate-500">Terminación por la empresa</div>
                                </div>
                            </div>
                        </label>
                        <label class="cursor-pointer block">
                            <input type="radio" name="tipo_baja" value="jubilacion" class="peer sr-only">
                            <div class="flex items-center gap-3 px-3 py-2.5 rounded-xl border-2 border-slate-200 peer-checked:border-blue-500 peer-checked:bg-blue-50 transition">
                                <i class="fa-solid fa-cake-candles text-slate-400"></i>
                                <div>
                                    <div class="font-bold text-slate-800 text-xs">Jubilación</div>
                                    <div class="text-[10px] text-slate-500">Retiro por edad o tiempo</div>
                                </div>
                            </div>
                        </label>
                        <label class="cursor-pointer block">
                            <input type="radio" name="tipo_baja" value="otro" class="peer sr-only">
                            <div class="flex items-center gap-3 px-3 py-2.5 rounded-xl border-2 border-slate-200 peer-checked:border-slate-500 peer-checked:bg-slate-100 transition">
                                <i class="fa-solid fa-ellipsis text-slate-400"></i>
                                <div>
                                    <div class="font-bold text-slate-800 text-xs">Otro</div>
                                    <div class="text-[10px] text-slate-500">Especifica en el motivo</div>
                                </div>
                            </div>
                        </label>
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Motivo de la baja *</label>
                    <textarea name="motivo_baja" id="baja-motivo" rows="3" maxlength="500" required
                              placeholder="Describe brevemente el motivo..."
                              class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs focus:ring-2 focus:ring-amber-500 focus:outline-none"></textarea>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Fecha de salida *</label>
                    <input type="date" name="fecha_salida" id="baja-fecha" required
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-amber-500 focus:outline-none">
                </div>

                <div class="flex gap-2 pt-2 border-t border-slate-200">
                    <button type="button" onclick="cerrarModalDarBaja()"
                            class="px-5 py-2.5 bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl transition">
                        Cancelar
                    </button>
                    <button type="submit"
                            class="flex-1 py-2.5 bg-gradient-to-r from-amber-600 to-orange-600 hover:from-amber-700 hover:to-orange-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                        <i class="fa-solid fa-door-open"></i>
                        Confirmar baja
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: Pagar semana -->
<div id="modal-pago" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalPago()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-md bg-white shadow-2xl flex flex-col">

        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 class="font-black text-slate-900 text-base">Pagar semana</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider" id="pago-nombre">—</p>
            </div>
            <button onclick="cerrarModalPago()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" action="pagar_semana.php" class="flex flex-col flex-1 min-h-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="empleado_id" id="pago-empleado-id" value="">

            <div class="flex-1 overflow-y-auto p-5 space-y-4 text-sm">

                <div class="bg-purple-50 border border-purple-100 rounded-xl p-3 text-xs">
                    <div class="text-[10px] font-extrabold text-purple-700 uppercase tracking-wider mb-1">Semana a pagar</div>
                    <div class="font-bold text-slate-800">
                        <?= date('d/m/Y', strtotime($semana_actual_inicio)) ?> — <?= date('d/m/Y', strtotime($semana_actual_fin)) ?>
                    </div>
                    <div class="text-purple-600 text-[10px] mt-0.5">Viernes: <?= date('d/m/Y', strtotime($fecha_pago_default)) ?></div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Salario semanal base</label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm">$</span>
                        <input type="number" step="0.01" name="salario_base" id="pago-salario" required readonly
                               class="w-full border border-slate-200 rounded-xl pl-7 pr-3 py-2 bg-slate-100 font-bold text-slate-800 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Días a pagar *</label>
                    <input type="number" step="1" min="0" max="7" name="dias_trabajados" id="pago-dias" required
                           oninput="actualizarPago()"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    <div class="text-[10px] text-slate-500 mt-1">Salario diario: $<span id="pago-diario">0.00</span> (semanal ÷ 7)</div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Jornada de esta semana *</label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="cursor-pointer">
                            <input type="radio" name="factor_semana" value="1.00" class="peer sr-only" checked
                                   onchange="actualizarPago()">
                            <div class="px-3 py-2 border-2 border-slate-200 rounded-xl text-center text-xs font-bold text-slate-600 peer-checked:border-emerald-500 peer-checked:bg-emerald-50 peer-checked:text-emerald-700 transition">
                                💼 100% (normal)
                            </div>
                        </label>
                        <label class="cursor-pointer">
                            <input type="radio" name="factor_semana" value="0.50" class="peer sr-only"
                                   onchange="actualizarPago()">
                            <div class="px-3 py-2 border-2 border-slate-200 rounded-xl text-center text-xs font-bold text-slate-600 peer-checked:border-amber-500 peer-checked:bg-amber-50 peer-checked:text-amber-700 transition">
                                🌓 50% (media jornada)
                            </div>
                        </label>
                        <label class="cursor-pointer">
                            <input type="radio" name="factor_semana" value="0.75" class="peer sr-only"
                                   onchange="actualizarPago()">
                            <div class="px-3 py-2 border-2 border-slate-200 rounded-xl text-center text-xs font-bold text-slate-600 peer-checked:border-indigo-500 peer-checked:bg-indigo-50 peer-checked:text-indigo-700 transition">
                                ⚡ 75%
                            </div>
                        </label>
                        <label class="cursor-pointer">
                            <input type="radio" name="factor_semana" value="0.25" class="peer sr-only"
                                   onchange="actualizarPago()">
                            <div class="px-3 py-2 border-2 border-slate-200 rounded-xl text-center text-xs font-bold text-slate-600 peer-checked:border-purple-500 peer-checked:bg-purple-50 peer-checked:text-purple-700 transition">
                                🔻 25%
                            </div>
                        </label>
                    </div>
                    <div class="text-[10px] text-slate-500 mt-1">Se multiplica por el salario semanal (ej: 50% = media jornada).</div>
                </div>

                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3">
                    <div class="flex justify-between text-xs mb-1">
                        <span class="text-slate-500">Monto semana completa</span>
                        <span class="font-bold text-slate-800 num">$<span id="pago-bruto">0.00</span></span>
                    </div>
                </div>

                <div id="pago-bloque-pagado" class="hidden bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs">
                    <div class="flex justify-between mb-1">
                        <span class="text-amber-700">Ya pagado esta semana</span>
                        <span class="font-bold text-amber-800 num">$<span id="pago-ya-pagado">0.00</span></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-amber-700 font-bold">Saldo pendiente</span>
                        <span class="font-black text-amber-900 num text-sm">$<span id="pago-saldo">0.00</span></span>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Bono (opcional)</label>
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm">$</span>
                            <input type="number" step="0.01" min="0" name="bono" id="pago-bono" value="0"
                                   oninput="actualizarPago()"
                                   class="w-full border border-slate-200 rounded-xl pl-7 pr-3 py-2 text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Descuento (opcional)</label>
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm">$</span>
                            <input type="number" step="0.01" min="0" name="descuento" id="pago-descuento" value="0"
                                   oninput="actualizarPago()"
                                   class="w-full border border-slate-200 rounded-xl pl-7 pr-3 py-2 text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Motivo del descuento</label>
                    <input type="text" name="motivo_descuento" id="pago-motivo" maxlength="200"
                           placeholder="Ej. Falta del martes"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>

                <div class="bg-emerald-50 border-2 border-emerald-200 rounded-xl p-3">
                    <label class="block font-bold text-emerald-700 text-xs mb-1">
                        <i class="fa-solid fa-hand-holding-dollar"></i>
                        Monto a pagar HOY *
                    </label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-emerald-600 font-bold text-lg">$</span>
                        <input type="number" step="0.01" min="0.01" name="monto_a_pagar" id="pago-monto-hoy" required
                               oninput="actualizarPago()"
                               class="w-full border border-emerald-300 rounded-xl pl-9 pr-3 py-3 text-lg font-black text-emerald-800 bg-white focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    </div>
                    <div class="text-[10px] text-emerald-600 mt-1 italic">
                        Puedes pagar menos (abono parcial) o el saldo completo.
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Fecha de pago</label>
                        <input type="date" name="fecha_pago" id="pago-fecha" required
                               value="<?= $fecha_pago_default ?>"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Método</label>
                        <select name="metodo_pago" id="pago-metodo"
                                class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                            <option value="efectivo">Efectivo</option>
                            <option value="transferencia">Transferencia</option>
                            <option value="cheque">Cheque</option>
                            <option value="otro">Otro</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Nota</label>
                    <textarea name="nota" id="pago-nota" rows="2"
                              class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none"></textarea>
                </div>

            </div>

            <div class="border-t border-slate-200 p-4 shrink-0 bg-slate-50">
                <div class="flex justify-between items-center mb-3">
                    <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Total a pagar</span>
                    <span class="text-xl md:text-2xl font-black text-emerald-600 num">$<span id="pago-neto">0.00</span></span>
                </div>
                <button type="submit"
                        class="w-full py-3 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                    <i class="fa-solid fa-money-bill-wave"></i>
                    Registrar pago
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Registrar/Editar ausencia -->
<div id="modal-ausencia" class="hidden fixed inset-0 z-[60]">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalAusencia()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-md bg-white shadow-2xl flex flex-col">
        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 class="font-black text-slate-900 text-base" id="ausencia-titulo">Registrar ausencia</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider" id="ausencia-nombre">—</p>
            </div>
            <button onclick="cerrarModalAusencia()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form id="form-ausencia" class="flex flex-col flex-1 min-h-0">
            <input type="hidden" id="ausencia-id">
            <input type="hidden" id="ausencia-empleado-id">
            <div class="flex-1 overflow-y-auto p-5 space-y-4 text-sm">
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Tipo de ausencia *</label>
                    <select id="ausencia-tipo" required onchange="actualizarTipoAusencia()"
                            class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white focus:ring-2 focus:ring-purple-500 focus:outline-none">
                        <option value="permiso">Permiso (sin goce, 0%)</option>
                        <option value="descanso">Descanso (por bajas ventas)</option>
                        <option value="vacaciones">Vacaciones (con goce, 100%)</option>
                        <option value="otra">Otra situacion</option>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Fecha inicio *</label>
                        <input type="date" id="ausencia-inicio" required
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Fecha fin *</label>
                        <input type="date" id="ausencia-fin" required
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 focus:outline-none">
                    </div>
                </div>

                <div id="ausencia-bloque-pct">
                    <label class="block font-bold text-slate-700 text-xs mb-1">% del sueldo que se paga</label>
                    <div class="flex items-center gap-2">
                        <input type="range" id="ausencia-pct-slider" min="0" max="100" step="5" value="100"
                               oninput="document.getElementById('ausencia-pct').value = this.value"
                               class="flex-1">
                        <input type="number" id="ausencia-pct" min="0" max="100" step="1" value="100"
                               oninput="document.getElementById('ausencia-pct-slider').value = this.value"
                               class="w-20 border border-slate-200 rounded-xl px-3 py-2 text-sm font-bold text-center focus:ring-2 focus:ring-purple-500 focus:outline-none">
                        <span class="text-sm font-bold text-slate-600">%</span>
                    </div>
                    <div class="text-[10px] text-slate-500 mt-1" id="ausencia-pct-ayuda">100% = se paga completo, 0% = no se paga.</div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Motivo / Nota</label>
                    <textarea id="ausencia-motivo" rows="3" maxlength="255"
                              placeholder="Ej: Vacaciones anuales, baja de ventas, etc."
                              class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 focus:outline-none"></textarea>
                </div>

                <div id="ausencia-msg" class="hidden p-3 rounded-xl text-sm"></div>
            </div>
            <div class="border-t border-slate-200 p-4 shrink-0 bg-slate-50">
                <button type="submit" class="w-full py-3 bg-gradient-to-r from-purple-600 to-pink-600 hover:from-purple-700 hover:to-pink-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                    <i class="fa-solid fa-save"></i> Guardar ausencia
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Historial de ausencias -->
<div id="modal-historial-ausencias" class="hidden fixed inset-0 z-[55]">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarHistorialAusencias()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-lg bg-white shadow-2xl flex flex-col">
        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 class="font-black text-slate-900 text-base">Historial de ausencias</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider" id="hist-aus-nombre">—</p>
            </div>
            <button onclick="cerrarHistorialAusencias()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <div id="hist-aus-cuerpo" class="flex-1 overflow-y-auto p-5">
            <div class="text-center text-slate-400 py-12">
                <i class="fa-solid fa-spinner fa-spin text-2xl"></i>
                <p class="mt-2 text-xs">Cargando...</p>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Calculadora de Finiquito / Liquidación (LFT) -->
<div id="modal-calculadora-salida" class="hidden fixed inset-0" style="z-index: 9999;">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarCalculadoraSalida()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-xl bg-white shadow-2xl flex flex-col">
        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 class="font-black text-slate-900 text-base">Calculadora de Finiquito / Liquidación (LFT)</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider" id="calc-sal-nombre">—</p>
            </div>
            <button type="button" onclick="cerrarCalculadoraSalida()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="p-4 border-b border-slate-200 bg-slate-50 space-y-3 shrink-0">
            <div class="grid grid-cols-2 gap-2">
                <button type="button" id="btn-tipo-renuncia" onclick="setTipoSalida('renuncia')" class="px-3 py-2 rounded-lg text-xs font-black border-2 transition cursor-pointer">
                    Renuncia (Finiquito)
                </button>
                <button type="button" id="btn-tipo-liquidacion" onclick="setTipoSalida('liquidacion')" class="px-3 py-2 rounded-lg text-xs font-black border-2 transition cursor-pointer">
                    Despido (Liquidación)
                </button>
            </div>
            <div class="grid grid-cols-3 gap-2">
                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Fecha de salida</label>
                    <input type="date" id="calc-fecha-salida" onchange="recalcularSalida()" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Días pend. pago</label>
                    <input type="number" step="0.5" min="0" id="calc-dias-pend" value="0" oninput="recalcularSalida()" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Vac. ya tomadas</label>
                    <input type="number" step="0.5" min="0" id="calc-vac-tomadas" value="0" oninput="recalcularSalida()" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
                <input type="checkbox" id="calc-ag-pagado" onchange="_calcAgManual=true; recalcularSalida();" class="rounded">
                <label for="calc-ag-pagado" class="text-[11px] font-bold text-slate-700 cursor-pointer">Aguinaldo del año ya fue pagado (excluir del cálculo)</label>
            </div>
            <div id="wrap-20-dias" class="hidden flex items-center gap-2 pt-1">
                <input type="checkbox" id="calc-20-dias" onchange="recalcularSalida()" class="rounded">
                <label for="calc-20-dias" class="text-[11px] font-bold text-slate-700 cursor-pointer">Incluir indemnización de 20 días por año (negativa de reinstalación)</label>
            </div>
        </div>

        <div id="calc-sal-cuerpo" class="flex-1 overflow-y-auto p-5">
            <div class="text-center text-slate-400 py-10">
                <i class="fa-solid fa-spinner fa-spin text-2xl"></i>
                <p class="mt-2 text-xs">Calculando...</p>
            </div>
        </div>

        <div class="p-4 border-t border-slate-200 bg-white flex items-center justify-between shrink-0">
            <div>
                <div class="text-[10px] font-bold uppercase text-slate-400">Total estimado</div>
                <div class="text-xl font-black text-slate-900" id="calc-sal-total">$0.00</div>
            </div>
            <button type="button" onclick="imprimirReciboSalida()" class="px-4 py-2 rounded-lg text-white text-xs font-bold cursor-pointer" style="background-color:#6a0973;">
                <i class="fa-solid fa-print mr-1"></i> Imprimir recibo
            </button>
        </div>
    </div>
</div>
<!-- Modal: Historial de salarios -->
<div id="modal-historial-salarios" class="hidden fixed inset-0" style="z-index: 9999;">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarHistorialSalarios()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-lg bg-white shadow-2xl flex flex-col">
        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 class="font-black text-slate-900 text-base">Historial salarial</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider" id="hist-sal-nombre">—</p>
            </div>
            <button type="button" onclick="cerrarHistorialSalarios()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="p-5 border-b border-slate-200 bg-slate-50 shrink-0">
            <p class="text-xs font-black text-[#6a0973] uppercase tracking-wider mb-3">Programar cambio o aumento salarial</p>
            <form id="form-nuevo-salario" onsubmit="guardarSalarioHistorial(event)" class="space-y-3">
                <input type="hidden" id="hist-sal-emp-id" value="">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Salario diario base ($)</label>
                        <input type="number" step="0.01" min="1" id="hist-sal-diario" required oninput="syncSalarioSemanal()" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:border-[#6a0973]" placeholder="348.12">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Equivalente semanal (×7)</label>
                        <input type="text" id="hist-sal-semanal-preview" readonly class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg bg-slate-100 text-slate-600 font-bold" value="$0.00">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Vigente a partir de</label>
                        <input type="date" id="hist-sal-fecha" required class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:border-[#6a0973]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Motivo</label>
                        <input type="text" id="hist-sal-motivo" maxlength="120" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:border-[#6a0973]" placeholder="Ajuste salarial 2027">
                    </div>
                </div>
                <p id="hist-sal-nota-parcial" class="hidden text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-1.5 font-medium"></p>
                <div class="flex justify-end">
                    <button type="submit" id="btn-guardar-sal-hist" class="px-4 py-2 rounded-lg text-white text-xs font-bold transition cursor-pointer" style="background-color:#6a0973;" onmouseover="this.style.backgroundColor='#d90d98'" onmouseout="this.style.backgroundColor='#6a0973'">
                        <i class="fa-solid fa-plus mr-1"></i> Guardar en historial
                    </button>
                </div>
            </form>
        </div>

        <div id="hist-sal-cuerpo" class="flex-1 overflow-y-auto p-5 space-y-3">
            <div class="text-center text-slate-400 py-10">
                <i class="fa-solid fa-spinner fa-spin text-2xl"></i>
                <p class="mt-2 text-xs">Cargando...</p>
            </div>
        </div>
    </div>
</div>
<!-- Modal: Historial de pagos -->
<div id="modal-historial" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarHistorial()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-lg bg-white shadow-2xl flex flex-col">

        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 class="font-black text-slate-900 text-base">Historial de pagos</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider" id="hist-nombre">—</p>
            </div>
            <button onclick="cerrarHistorial()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div id="hist-cuerpo" class="flex-1 overflow-y-auto p-5">
            <div class="text-center text-slate-400 py-12">
                <i class="fa-solid fa-spinner fa-spin text-2xl"></i>
                <p class="mt-2 text-xs">Cargando...</p>
            </div>
        </div>

    </div>
</div>

<!-- Modal: Editar pago -->
<div id="modal-editar-pago" class="hidden fixed inset-0 z-[60]">
    <div class="absolute inset-0 bg-slate-900/60" onclick="cerrarModalEditarPago()"></div>
    <div class="absolute right-0 top-0 h-full w-full max-w-md bg-white shadow-2xl flex flex-col">
        <div class="h-16 px-5 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
                <h3 class="font-black text-slate-900 text-base">Editar pago</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wider" id="editpago-semana">—</p>
            </div>
            <button onclick="cerrarModalEditarPago()" class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form id="form-editar-pago" class="flex flex-col flex-1 min-h-0">
            <input type="hidden" id="editpago-id">
            <div class="flex-1 overflow-y-auto p-5 space-y-4 text-sm">
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Días trabajados *</label>
                    <input type="number" step="1" min="0" max="7" id="editpago-dias" required
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Factor jornada *</label>
                    <select id="editpago-factor" class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                        <option value="1.00">100% (normal)</option>
                        <option value="0.75">75%</option>
                        <option value="0.50">50% (media jornada)</option>
                        <option value="0.25">25%</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Bono</label>
                        <input type="number" step="0.01" min="0" id="editpago-bono" value="0"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Descuento</label>
                        <input type="number" step="0.01" min="0" id="editpago-descuento" value="0"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Motivo descuento</label>
                    <input type="text" id="editpago-motivo" maxlength="200"
                           class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none">
                </div>
                <div class="bg-emerald-50 border-2 border-emerald-200 rounded-xl p-3">
                    <label class="block font-bold text-emerald-700 text-xs mb-1">Monto neto pagado *</label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-emerald-600 font-bold text-lg">$</span>
                        <input type="number" step="0.01" min="0.01" id="editpago-monto" required
                               class="w-full border border-emerald-300 rounded-xl pl-9 pr-3 py-3 text-lg font-black text-emerald-800 bg-white focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Fecha de pago *</label>
                        <input type="date" id="editpago-fecha" required
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 text-xs mb-1">Método</label>
                        <select id="editpago-metodo" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm bg-white focus:ring-2 focus:ring-pink-500 focus:outline-none">
                            <option value="efectivo">Efectivo</option>
                            <option value="transferencia">Transferencia</option>
                            <option value="cheque">Cheque</option>
                            <option value="otro">Otro</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 text-xs mb-1">Nota</label>
                    <textarea id="editpago-nota" rows="2"
                              class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-pink-500 focus:outline-none"></textarea>
                </div>
                <div id="editpago-msg" class="hidden p-3 rounded-xl text-sm"></div>
            </div>
            <div class="border-t border-slate-200 p-4 shrink-0 bg-slate-50">
                <button type="submit" class="w-full py-3 bg-gradient-to-r from-pink-600 to-purple-600 hover:from-pink-700 hover:to-purple-700 text-white font-bold rounded-xl shadow-sm transition text-xs uppercase tracking-wider">
                    <i class="fa-solid fa-save"></i> Guardar cambios
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Form oculto para eliminar -->
<form id="form-eliminar-pago" method="POST" action="eliminar_pago_empleado.php" class="hidden">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
    <input type="hidden" name="id" id="delpago-id">
</form>

<script>
    // ─── Modal Empleado ────────────────────────────────────────
    function abrirModalEmpleado() {
        document.getElementById('emp-modal-titulo').textContent = 'Nuevo empleado';
        document.getElementById('emp-modal-btn-texto').textContent = 'Crear empleado';
        document.getElementById('emp-id').value = '';
        ['emp-nombre','emp-ap','emp-am','emp-fnac','emp-pos-ini','emp-pos-act','emp-salario','emp-fing','emp-fsal','emp-nss','emp-rfc','emp-curp','emp-comentarios'].forEach(id => {
            document.getElementById(id).value = '';
        });
        document.getElementById('emp-antiguedad').classList.add('hidden');
        document.getElementById('emp-dias').value = '5';
        document.querySelector('input[name="tipo_jornada"][value="completo"]').checked = true;
        actualizarCalculoSemanal();
        document.getElementById('modal-empleado').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('emp-nombre').focus(), 100);
    }

    function abrirModalEditarEmpleado(e) {
        document.getElementById('emp-modal-titulo').textContent = 'Editar empleado';
        document.getElementById('emp-modal-btn-texto').textContent = 'Guardar cambios';
        document.getElementById('emp-id').value = e.id || '';
        document.getElementById('emp-nombre').value = e.nombre || '';
        document.getElementById('emp-ap').value = e.apellido_paterno || '';
        document.getElementById('emp-am').value = e.apellido_materno || '';
        document.getElementById('emp-fnac').value = e.fecha_nacimiento || '';
        document.getElementById('emp-pos-ini').value = e.posicion_inicial || '';
        document.getElementById('emp-pos-act').value = e.posicion_actual || '';
        document.getElementById('emp-salario').value = e.salario || '';
        document.getElementById('emp-dias').value = e.dias_trabajo_default || 5;
        const rJorn = document.querySelector('input[name="tipo_jornada"][value="' + (e.tipo_jornada || 'completo') + '"]');
        if (rJorn) rJorn.checked = true;
        document.getElementById('emp-fing').value = e.fecha_ingreso || '';
        actualizarAntiguedad();
        document.getElementById('emp-fsal').value = e.fecha_salida || '';
        document.getElementById('emp-nss').value = e.numero_seguro || '';
        document.getElementById('emp-rfc').value = e.rfc || '';
        document.getElementById('emp-curp').value = e.curp || '';
        document.getElementById('emp-comentarios').value = e.comentarios || '';
        actualizarCalculoSemanal();
        document.getElementById('modal-empleado').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(() => document.getElementById('emp-nombre').focus(), 100);
    }

    function cerrarModalEmpleado() {
        document.getElementById('modal-empleado').classList.add('hidden');
        document.body.style.overflow = '';
    }

    function abrirModalDarBaja(id, nombre) {
        document.getElementById('baja-id').value = id;
        document.getElementById('baja-nombre').textContent = nombre;
        document.getElementById('baja-motivo').value = '';
        document.getElementById('baja-fecha').value = new Date().toLocaleDateString('en-CA');
        document.querySelectorAll('input[name="tipo_baja"]').forEach(r => r.checked = false);
        document.getElementById('modal-dar-baja').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function cerrarModalDarBaja() {
        document.getElementById('modal-dar-baja').classList.add('hidden');
        document.body.style.overflow = '';
    }

    function actualizarAntiguedad() {
        const fecha = document.getElementById('emp-fing').value;
        const contenedor = document.getElementById('emp-antiguedad');
        const txt = document.getElementById('emp-antiguedad-txt');
        if (!fecha) { contenedor.classList.add('hidden'); return; }

        const ingreso = new Date(fecha);
        const hoy = new Date();
        if (ingreso > hoy) { txt.textContent = 'Fecha futura (no válida)'; contenedor.classList.remove('hidden'); return; }

        let anos = hoy.getFullYear() - ingreso.getFullYear();
        let meses = hoy.getMonth() - ingreso.getMonth();
        let dias = hoy.getDate() - ingreso.getDate();

        if (dias < 0) { meses--; dias += 30; }
        if (meses < 0) { anos--; meses += 12; }

        let partes = [];
        if (anos > 0) partes.push(anos + (anos === 1 ? ' año' : ' años'));
        if (meses > 0) partes.push(meses + (meses === 1 ? ' mes' : ' meses'));
        if (dias > 0 && anos === 0) partes.push(dias + (dias === 1 ? ' día' : ' días'));

        txt.textContent = partes.length > 0 ? partes.join(' ') : 'menos de 1 día';
        contenedor.classList.remove('hidden');
    }

    function actualizarCalculoSemanal() {
        const semanal = parseFloat(document.getElementById('emp-salario').value) || 0;
        const dias = parseInt(document.getElementById('emp-dias').value) || 0;
        const parcial = document.querySelector('input[name="tipo_jornada"][value="parcial"]').checked;
        const factor = parcial ? 0.5 : 1.0;
        const diario = (semanal / 7) * factor;
        const pago = diario * dias;
        document.getElementById('calc-diario').textContent = diario.toFixed(2);
        document.getElementById('calc-pago').textContent = pago.toFixed(2) + (parcial ? ' (medio tiempo)' : '');
    }

    // ─── Modal Pago ────────────────────────────────────────────
    function abrirModalPago(e) {
        document.getElementById('pago-nombre').textContent = e.nombre;
        document.getElementById('pago-empleado-id').value = e.id;
        document.getElementById('pago-salario').value = e.salario;
        document.getElementById('pago-dias').value = e.dias_default;
        document.getElementById('pago-bono').value = 0;
        document.getElementById('pago-descuento').value = 0;
        document.getElementById('pago-motivo').value = '';
        document.getElementById('pago-nota').value = '';
        document.getElementById('pago-metodo').value = 'efectivo';

        window._pagoYaPagado = parseFloat(e.pagado || 0);
        window._pagoJornada = e.jornada || 'completo';

        // Reset radio factor: 100% default (o 50% si jornada parcial)
        const factorDefault = (window._pagoJornada === 'parcial') ? '0.50' : '1.00';
        document.querySelectorAll('input[name="factor_semana"]').forEach(function(r) {
            r.checked = (r.value === factorDefault);
        });

        const bloque = document.getElementById('pago-bloque-pagado');
        if (window._pagoYaPagado > 0) {
            bloque.classList.remove('hidden');
            document.getElementById('pago-ya-pagado').textContent = window._pagoYaPagado.toFixed(2);
        } else {
            bloque.classList.add('hidden');
        }

        const inputHoy = document.getElementById('pago-monto-hoy');
        inputHoy.dataset.tocado = '';

        actualizarPago();
        document.getElementById('modal-pago').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function cerrarModalPago() {
        document.getElementById('modal-pago').classList.add('hidden');
        document.body.style.overflow = '';
    }

    function actualizarPago() {
        const salario = parseFloat(document.getElementById('pago-salario').value) || 0;
        const dias = parseFloat(document.getElementById('pago-dias').value) || 0;
        const bono = parseFloat(document.getElementById('pago-bono').value) || 0;
        const desc = parseFloat(document.getElementById('pago-descuento').value) || 0;
        const radioFactor = document.querySelector('input[name="factor_semana"]:checked');
        const factor = radioFactor ? parseFloat(radioFactor.value) : 1.0;
        const diario = (salario / 7) * factor;
        const bruto = diario * dias;
        const neto = bruto + bono - desc;
        document.getElementById('pago-diario').textContent = diario.toFixed(2);
        document.getElementById('pago-bruto').textContent = bruto.toFixed(2);

        const yaPagado = window._pagoYaPagado || 0;
        const saldo = Math.max(0, neto - yaPagado);

        const elSaldo = document.getElementById('pago-saldo');
        if (elSaldo) elSaldo.textContent = saldo.toFixed(2);

        const inputHoy = document.getElementById('pago-monto-hoy');
        if (inputHoy && !inputHoy.dataset.tocado) {
            inputHoy.value = (saldo > 0 ? saldo : neto).toFixed(2);
        }

        const montoHoy = inputHoy ? (parseFloat(inputHoy.value) || 0) : neto;
        document.getElementById('pago-neto').textContent = montoHoy.toFixed(2);
    }

    // ─── Modal Historial ───────────────────────────────────────
    function verHistorial(empleado_id, nombre) {
        document.getElementById('hist-nombre').textContent = nombre;
        document.getElementById('modal-historial').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        const cuerpo = document.getElementById('hist-cuerpo');
        cuerpo.innerHTML = '<div class="text-center text-slate-400 py-12"><i class="fa-solid fa-spinner fa-spin text-2xl"></i><p class="mt-2 text-xs">Cargando...</p></div>';

        fetch('historial_pagos.php?empleado_id=' + empleado_id)
            .then(r => r.json())
            .then(data => {
                if (!data.ok) {
                    cuerpo.innerHTML = '<div class="text-red-600 text-center py-8">Error: ' + (data.error || 'desconocido') + '</div>';
                    return;
                }
                if (data.pagos.length === 0) {
                    cuerpo.innerHTML = '<div class="text-slate-400 text-center py-12"><i class="fa-solid fa-receipt text-3xl mb-2 block"></i><p class="text-xs">No hay pagos registrados</p></div>';
                    return;
                }
                let html = '';
                data.pagos.forEach(p => {
                    html += '<div class="bg-white rounded-xl border border-slate-200 p-3 mb-2">';
                    html += '<div class="flex justify-between items-start mb-1">';
                    html += '<div>';
                    if (p.tipo_pago === 'aguinaldo') { html += '<div class="font-bold pb-text-morado text-xs"><span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full pb-bg-dorado"><i class="fa-solid fa-gift text-[10px]"></i> Aguinaldo ' + (p.anio_correspondiente || '') + '</span></div>'; } else { html += '<div class="font-bold text-slate-800 text-xs">Semana ' + p.semana_inicio_fmt + ' — ' + p.semana_fin_fmt + '</div>'; }
                    html += '<div class="text-[10px] text-slate-400">Pagado el ' + p.fecha_pago_fmt + ' · ' + p.metodo_pago + '</div>';
                    html += '</div>';
                    html += '<div class="text-right">';
                    html += '<div class="font-black text-emerald-600 text-sm">$' + p.monto_neto_fmt + '</div>';
                    if (p.tipo_pago === 'aguinaldo') { html += '<div class="text-[10px] pb-text-dorado font-semibold">Pago de aguinaldo</div>'; } else { html += '<div class="text-[10px] text-slate-400">' + p.dias_trabajados + 'd × $' + p.salario_diario_fmt + '</div>'; }
                    html += '</div></div>';
                    html += '<div class="flex justify-end gap-2 mt-2 pt-2 border-t border-slate-100">';
                    if (p.tipo_pago !== 'aguinaldo') { html += '<button onclick=\'abrirModalEditarPago(' + JSON.stringify(p) + ')\' class="text-[10px] text-slate-500 hover:text-pink-600 font-bold transition"><i class="fa-solid fa-pen"></i> Editar</button>'; }
                    if (p.tipo_pago === 'aguinaldo') { html += '<button onclick="reversarPagoAguinaldo(' + p.id + ', \'' + p.monto_neto_fmt + '\', ' + (p.anio_correspondiente || 0) + ', \'historial\')" class="text-[10px] text-red-600 hover:text-red-700 font-bold transition"><i class="fa-solid fa-rotate-left"></i> Reversar</button>'; } else { html += '<button onclick="confirmarEliminarPago(' + p.id + ', \'' + p.monto_neto_fmt + '\', \'' + p.semana_inicio_fmt + '\')" class="text-[10px] text-slate-500 hover:text-red-600 font-bold transition"><i class="fa-solid fa-trash"></i> Eliminar</button>'; }
                    html += '</div>';
                    if (p.bono > 0) html += '<div class="text-[10px] text-emerald-600 mt-1"><i class="fa-solid fa-plus-circle"></i> Bono: $' + p.bono_fmt + '</div>';
                    if (p.descuento > 0) html += '<div class="text-[10px] text-red-500 mt-1"><i class="fa-solid fa-minus-circle"></i> Descuento: $' + p.descuento_fmt + (p.motivo_descuento ? ' (' + p.motivo_descuento + ')' : '') + '</div>';
                    html += '</div>';
                });
                cuerpo.innerHTML = html;
            })
            .catch(() => {
                cuerpo.innerHTML = '<div class="text-red-600 text-center py-8">Error de red</div>';
            });
    }

    function cerrarHistorial() {
        document.getElementById('modal-historial').classList.add('hidden');
        document.body.style.overflow = '';
    }

    // ─── Editar pago ───────────────────────────────────────────
    function abrirModalEditarPago(p) {
        document.getElementById('editpago-id').value = p.id;
        document.getElementById('editpago-semana').textContent = 'Semana ' + p.semana_inicio_fmt + ' — ' + p.semana_fin_fmt;
        document.getElementById('editpago-dias').value = p.dias_trabajados;
        document.getElementById('editpago-factor').value = (p.factor_semana || 1.0).toFixed(2);
        document.getElementById('editpago-bono').value = p.bono || 0;
        document.getElementById('editpago-descuento').value = p.descuento || 0;
        document.getElementById('editpago-motivo').value = p.motivo_descuento || '';
        document.getElementById('editpago-monto').value = p.monto_neto;
        document.getElementById('editpago-fecha').value = p.fecha_pago || '';
        document.getElementById('editpago-metodo').value = p.metodo_pago || 'efectivo';
        document.getElementById('editpago-nota').value = p.nota || '';
        document.getElementById('editpago-msg').classList.add('hidden');
        document.getElementById('modal-editar-pago').classList.remove('hidden');
    }

    function cerrarModalEditarPago() {
        document.getElementById('modal-editar-pago').classList.add('hidden');
    }

    async function confirmarEliminarPago(id, monto, semana) {
        if (!confirm('¿Eliminar el pago de $' + monto + ' de la semana ' + semana + '?')) return;

        var fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
        fd.append('id', id);

        try {
            var r = await fetch('eliminar_pago_empleado.php', { method: 'POST', body: fd });
            var data = await r.json();
            if (data.ok) {
                alert('Pago eliminado correctamente.');
                location.reload();
            } else {
                alert('Error: ' + (data.error || 'desconocido'));
            }
        } catch (err) {
            alert('Error de conexion');
        }
    }

    // ─── Modal Ausencia ────────────────────────────────────────
    function abrirModalAusencia(empleado_id, nombre) {
        document.getElementById('ausencia-titulo').textContent = 'Registrar ausencia';
        document.getElementById('ausencia-nombre').textContent = nombre;
        document.getElementById('ausencia-id').value = '';
        document.getElementById('ausencia-empleado-id').value = empleado_id;
        document.getElementById('ausencia-tipo').value = 'permiso';
        document.getElementById('ausencia-inicio').value = '';
        document.getElementById('ausencia-fin').value = '';
        document.getElementById('ausencia-pct').value = '0';
        document.getElementById('ausencia-pct-slider').value = '0';
        document.getElementById('ausencia-motivo').value = '';
        document.getElementById('ausencia-msg').classList.add('hidden');
        actualizarTipoAusencia();
        document.getElementById('modal-ausencia').classList.remove('hidden');
    }

    function cerrarModalAusencia() {
        document.getElementById('modal-ausencia').classList.add('hidden');
    }

    function actualizarTipoAusencia() {
        var tipo = document.getElementById('ausencia-tipo').value;
        var pct = document.getElementById('ausencia-pct');
        var slider = document.getElementById('ausencia-pct-slider');
        var bloque = document.getElementById('ausencia-bloque-pct');
        var ayuda = document.getElementById('ausencia-pct-ayuda');

        if (tipo === 'permiso') {
            pct.value = 0; slider.value = 0;
            pct.readOnly = true; slider.disabled = true;
            bloque.style.opacity = '0.5';
            ayuda.textContent = 'Permiso: sin goce de sueldo (0%).';
        } else if (tipo === 'vacaciones') {
            pct.value = 100; slider.value = 100;
            pct.readOnly = true; slider.disabled = true;
            bloque.style.opacity = '0.5';
            ayuda.textContent = 'Vacaciones: con goce de sueldo (100%).';
        } else {
            pct.readOnly = false; slider.disabled = false;
            bloque.style.opacity = '1';
            ayuda.textContent = '100% = se paga completo, 0% = no se paga.';
        }
    }

    document.getElementById('form-ausencia').addEventListener('submit', async function(e) {
        e.preventDefault();
        var msg = document.getElementById('ausencia-msg');
        msg.classList.add('hidden');

        var fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
        fd.append('id', document.getElementById('ausencia-id').value);
        fd.append('empleado_id', document.getElementById('ausencia-empleado-id').value);
        fd.append('tipo', document.getElementById('ausencia-tipo').value);
        fd.append('fecha_inicio', document.getElementById('ausencia-inicio').value);
        fd.append('fecha_fin', document.getElementById('ausencia-fin').value);
        fd.append('porcentaje_pago', document.getElementById('ausencia-pct').value);
        fd.append('motivo', document.getElementById('ausencia-motivo').value);

        try {
            var r = await fetch('guardar_ausencia.php', { method: 'POST', body: fd });
            var data = await r.json();
            if (data.ok) {
                msg.className = 'p-3 rounded-xl text-sm bg-emerald-50 text-emerald-700';
                msg.textContent = 'Ausencia guardada. Recargando...';
                msg.classList.remove('hidden');
                setTimeout(function(){ location.reload(); }, 800);
            } else {
                msg.className = 'p-3 rounded-xl text-sm bg-rose-50 text-rose-700';
                msg.textContent = data.error || 'Error al guardar';
                msg.classList.remove('hidden');
            }
        } catch (err) {
            msg.className = 'p-3 rounded-xl text-sm bg-rose-50 text-rose-700';
            msg.textContent = 'Error de conexion';
            msg.classList.remove('hidden');
        }
    });

    // ─── Historial de Ausencias ────────────────────────────────
    function verHistorialAusencias(empleado_id, nombre) {
        document.getElementById('hist-aus-nombre').textContent = nombre;
        document.getElementById('modal-historial-ausencias').classList.remove('hidden');
        var cuerpo = document.getElementById('hist-aus-cuerpo');
        cuerpo.innerHTML = '<div class="text-center text-slate-400 py-12"><i class="fa-solid fa-spinner fa-spin text-2xl"></i><p class="mt-2 text-xs">Cargando...</p></div>';

        fetch('historial_ausencias.php?empleado_id=' + empleado_id)
            .then(r => r.json())
            .then(data => {
                if (!data.ok) {
                    cuerpo.innerHTML = '<div class="text-red-600 text-center py-8">Error: ' + (data.error || 'desconocido') + '</div>';
                    return;
                }
                if (data.ausencias.length === 0) {
                    cuerpo.innerHTML = '<div class="text-slate-400 text-center py-12"><i class="fa-solid fa-umbrella-beach text-3xl mb-2 block"></i><p class="text-xs">No hay ausencias registradas</p></div>';
                    return;
                }
                var tipoLabels = { 'permiso': 'Permiso', 'descanso': 'Descanso', 'vacaciones': 'Vacaciones', 'otra': 'Otra' };
                var tipoColors = { 'permiso': 'bg-slate-100 text-slate-700', 'descanso': 'bg-amber-100 text-amber-700', 'vacaciones': 'bg-blue-100 text-blue-700', 'otra': 'bg-purple-100 text-purple-700' };
                var html = '';
                data.ausencias.forEach(a => {
                    html += '<div class="bg-white rounded-xl border border-slate-200 p-3 mb-2">';
                    html += '<div class="flex justify-between items-start mb-1">';
                    html += '<div>';
                    html += '<span class="inline-block px-2 py-0.5 rounded-md text-[10px] font-bold ' + (tipoColors[a.tipo] || 'bg-slate-100 text-slate-700') + '">' + (tipoLabels[a.tipo] || a.tipo) + '</span>';
                    html += '<div class="font-bold text-slate-800 text-xs mt-1">' + a.fecha_inicio_fmt + ' — ' + a.fecha_fin_fmt + '</div>';
                    if (a.motivo) html += '<div class="text-[10px] text-slate-400 mt-0.5">' + a.motivo + '</div>';
                    html += '</div>';
                    html += '<div class="text-right">';
                    html += '<div class="font-black text-slate-700 text-sm">' + a.porcentaje_pago_fmt + '%</div>';
                    html += '<div class="text-[10px] text-slate-400">de sueldo</div>';
                    html += '</div></div>';
                    html += '<div class="flex justify-end gap-2 mt-2 pt-2 border-t border-slate-100">';
                    html += '<button onclick=\'abrirModalEditarAusencia(' + JSON.stringify(a) + ')\' class="text-[10px] text-slate-500 hover:text-purple-600 font-bold transition"><i class="fa-solid fa-pen"></i> Editar</button>';
                    html += '<button onclick="confirmarEliminarAusencia(' + a.id + ', \'' + a.fecha_inicio_fmt + ' — ' + a.fecha_fin_fmt + '\')" class="text-[10px] text-slate-500 hover:text-red-600 font-bold transition"><i class="fa-solid fa-trash"></i> Eliminar</button>';
                    html += '</div>';
                    html += '</div>';
                });
                cuerpo.innerHTML = html;
            })
            .catch(() => {
                cuerpo.innerHTML = '<div class="text-red-600 text-center py-8">Error de red</div>';
            });
    }

    function cerrarHistorialAusencias() {
        document.getElementById('modal-historial-ausencias').classList.add('hidden');
    }

    function abrirModalEditarAusencia(a) {
        document.getElementById('ausencia-titulo').textContent = 'Editar ausencia';
        document.getElementById('ausencia-nombre').textContent = '';
        document.getElementById('ausencia-id').value = a.id;
        document.getElementById('ausencia-empleado-id').value = a.empleado_id || '';
        document.getElementById('ausencia-tipo').value = a.tipo;
        document.getElementById('ausencia-inicio').value = a.fecha_inicio;
        document.getElementById('ausencia-fin').value = a.fecha_fin;
        document.getElementById('ausencia-pct').value = a.porcentaje_pago;
        document.getElementById('ausencia-pct-slider').value = a.porcentaje_pago;
        document.getElementById('ausencia-motivo').value = a.motivo || '';
        document.getElementById('ausencia-msg').classList.add('hidden');
        actualizarTipoAusencia();
        // Si no es permiso/vacaciones, restaurar el % real
        if (a.tipo !== 'permiso' && a.tipo !== 'vacaciones') {
            document.getElementById('ausencia-pct').value = a.porcentaje_pago;
            document.getElementById('ausencia-pct-slider').value = a.porcentaje_pago;
        }
        document.getElementById('modal-ausencia').classList.remove('hidden');
    }

    async function confirmarEliminarAusencia(id, rango) {
        if (!confirm('¿Eliminar la ausencia ' + rango + '?')) return;

        var fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
        fd.append('id', id);

        try {
            var r = await fetch('eliminar_ausencia.php', { method: 'POST', body: fd });
            var data = await r.json();
            if (data.ok) {
                alert('Ausencia eliminada.');
                location.reload();
            } else {
                alert('Error: ' + (data.error || 'desconocido'));
            }
        } catch (err) {
            alert('Error de conexion');
        }
    }

    document.getElementById('form-editar-pago').addEventListener('submit', async function(e) {
        e.preventDefault();
        var msg = document.getElementById('editpago-msg');
        msg.classList.add('hidden');

        var fd = new FormData();
        fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
        fd.append('id', document.getElementById('editpago-id').value);
        fd.append('dias_trabajados', document.getElementById('editpago-dias').value);
        fd.append('factor_semana', document.getElementById('editpago-factor').value);
        fd.append('bono', document.getElementById('editpago-bono').value);
        fd.append('descuento', document.getElementById('editpago-descuento').value);
        fd.append('motivo_descuento', document.getElementById('editpago-motivo').value);
        fd.append('monto_neto', document.getElementById('editpago-monto').value);
        fd.append('fecha_pago', document.getElementById('editpago-fecha').value);
        fd.append('metodo_pago', document.getElementById('editpago-metodo').value);
        fd.append('nota', document.getElementById('editpago-nota').value);

        try {
            var r = await fetch('editar_pago_empleado.php', { method: 'POST', body: fd });
            var data = await r.json();
            if (data.ok) {
                msg.className = 'p-3 rounded-xl text-sm bg-emerald-50 text-emerald-700';
                msg.textContent = 'Pago actualizado. Recargando...';
                msg.classList.remove('hidden');
                setTimeout(function(){ location.reload(); }, 800);
            } else {
                msg.className = 'p-3 rounded-xl text-sm bg-rose-50 text-rose-700';
                msg.textContent = data.error || 'Error al guardar';
                msg.classList.remove('hidden');
            }
        } catch (err) {
            msg.className = 'p-3 rounded-xl text-sm bg-rose-50 text-rose-700';
            msg.textContent = 'Error de conexion';
            msg.classList.remove('hidden');
        }
    });

    // Marcar monto-hoy como tocado si el usuario lo edita
    document.addEventListener('DOMContentLoaded', () => {
        // Listener para tipo_jornada
        document.querySelectorAll('input[name="tipo_jornada"]').forEach(r => {
            r.addEventListener('change', actualizarCalculoSemanal);
        });

        const inputHoy = document.getElementById('pago-monto-hoy');
        if (inputHoy) {
            inputHoy.addEventListener('input', () => {
                inputHoy.dataset.tocado = '1';
                actualizarPago();
            });
        }
    });

    // Escape cierra todos
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            cerrarModalEmpleado();
            cerrarModalPago();
            cerrarHistorial();
            cerrarModalDarBaja();
            cerrarModalEditarPago();
            cerrarModalAusencia();
            cerrarHistorialAusencias();
        }
    });

    function exportarAguinaldoCSV() {
        const tabla = document.getElementById('tabla-aguinaldo');
        if (!tabla) return;
        const filas = Array.from(tabla.querySelectorAll('tr'));
        const csv = filas.map(tr => {
            const celdas = Array.from(tr.querySelectorAll('th:not(.no-print), td:not(.no-print)'));
            return celdas.map(td => {
                const texto = (td.innerText || '').replace(/\s+/g, ' ').trim().replace(/"/g, '""');
                return `"${texto}"`;
            }).join(',');
        }).join('\n');

        const blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'aguinaldo_<?= $aguinaldo_anio ?>_base<?= $aguinaldo_base ?>.csv';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }
</script>


<!-- Modal: Aguinaldo por empleado -->
<div id="modal-aguinaldo" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalAguinaldo()"></div>
    <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100">
            <div>
                <h3 class="font-black text-slate-900 text-base flex items-center gap-2">
                    <i class="fa-solid fa-gift pb-text-dorado"></i> Aguinaldo
                </h3>
                <p id="ag-nombre" class="text-xs text-slate-500 font-semibold"></p>
            </div>
            <div class="flex items-center gap-2">
                <select id="ag-anio" onchange="cargarResumenAguinaldo()" class="text-xs font-bold border border-slate-200 rounded-lg px-2.5 py-1.5 bg-slate-50 text-slate-700">
                    <?php $anioAct = (int)date('Y'); for ($a = $anioAct + 1; $a >= $anioAct - 3; $a--): ?>
                        <option value="<?= $a ?>" <?= $a === $anioAct ? 'selected' : '' ?>><?= $a ?></option>
                    <?php endfor; ?>
                </select>
                <button type="button" onclick="cerrarModalAguinaldo()" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-red-100 text-slate-600 hover:text-red-600 transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        </div>

        <div class="p-5 overflow-y-auto space-y-4 text-sm">
            <!-- Resumen KPIs -->
            <div class="grid grid-cols-3 gap-2.5 text-center">
                <div class="bg-white rounded-xl p-2.5 border-2 pb-border-morado">
                    <div class="text-[10px] font-bold pb-text-morado uppercase">Asignado</div>
                    <div id="ag-kpi-asignado" class="font-black pb-text-morado text-sm">$0.00</div>
                </div>
                <div class="bg-white rounded-xl p-2.5 border-2 pb-border-turquesa">
                    <div class="text-[10px] font-bold pb-text-turquesa uppercase">Pagado</div>
                    <div id="ag-kpi-pagado" class="font-black pb-text-turquesa text-sm">$0.00</div>
                </div>
                <div class="bg-white rounded-xl p-2.5 border-2 pb-border-dorado">
                    <div class="text-[10px] font-bold pb-text-dorado uppercase">Saldo</div>
                    <div id="ag-kpi-saldo" class="font-black pb-text-dorado text-sm">$0.00</div>
                </div>
            </div>

            <!-- Meta anual -->
            <div class="bg-slate-50 rounded-xl p-3 border border-slate-200">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-bold text-slate-700">Monto total de aguinaldo del año</span>
                    <span id="ag-estado-badge" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-200 text-slate-600">Sin meta</span>
                </div>
                <div class="flex gap-2">
                    <input type="number" step="0.01" min="0" id="ag-meta-monto" placeholder="Ej. 3500.00"
                           class="flex-1 px-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white font-bold">
                    <button type="button" onclick="guardarMetaAguinaldo()"
                            class="px-3 py-1.5 rounded-lg pb-btn-morado text-xs font-bold transition">
                        Ajustar monto
                    </button>
                </div>
            </div>

            <!-- Registrar abono / liquidación -->
            <form id="form-pago-aguinaldo" onsubmit="registrarPagoAguinaldo(event)" class="bg-white rounded-xl p-3.5 border pb-border-magenta-soft space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-black text-slate-800">Registrar pago (parcial o total)</span>
                    <button type="button" id="ag-btn-liquidar" onclick="llenarSaldoAguinaldo()" class="hidden text-[11px] font-bold pb-text-dorado hover:underline">
                        Liquidar saldo restante
                    </button>
                </div>
                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Monto a pagar *</label>
                        <input type="number" step="0.01" min="0.01" id="ag-pago-monto" required
                               class="w-full px-3 py-1.5 text-xs border border-slate-300 rounded-lg font-bold">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Fecha de pago *</label>
                        <input type="date" id="ag-pago-fecha" value="<?= date('Y-m-d') ?>" required
                               class="w-full px-3 py-1.5 text-xs border border-slate-300 rounded-lg">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Método de pago</label>
                        <select id="ag-pago-metodo" class="w-full px-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                            <option value="efectivo">Efectivo</option>
                            <option value="transferencia">Transferencia</option>
                            <option value="cheque">Cheque</option>
                            <option value="otro">Otro</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Nota (opcional)</label>
                        <input type="text" id="ag-pago-nota" placeholder="Ej. Primer abono / Liquidación"
                               class="w-full px-3 py-1.5 text-xs border border-slate-300 rounded-lg">
                    </div>
                </div>
                <button type="submit" id="ag-btn-guardar-pago"
                        class="w-full py-2 rounded-lg pb-btn-magenta text-xs font-black transition">
                    <i class="fa-solid fa-check mr-1"></i> Registrar pago de aguinaldo
                </button>
            </form>

            <!-- Historial de abonos del año -->
            <div>
                <div class="text-xs font-bold text-slate-600 mb-2">Pagos registrados en este año</div>
                <div id="ag-lista-abonos" class="space-y-1.5 text-xs text-slate-500">Cargando...</div>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    var agEmpId = 0;
    var agSaldoActual = 0;
    var agMontoSugerido = 0;
    var agHuboCambio = false;
    var AG_CSRF = '<?= $csrf_token ?>';

    window.abrirModalAguinaldo = function(id, nombre, anio, montoSugerido) {
        agEmpId = id;
        agMontoSugerido = parseFloat(montoSugerido || 0) || 0;
        agHuboCambio = false;
        if (anio) {
            var sel = document.getElementById('ag-anio');
            if (sel) sel.value = String(anio);
        }
        document.getElementById('ag-nombre').textContent = nombre;
        document.getElementById('ag-pago-monto').value = '';
        document.getElementById('ag-pago-nota').value = '';
        document.getElementById('modal-aguinaldo').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        cargarResumenAguinaldo();
    };

    window.cerrarModalAguinaldo = function() {
        document.getElementById('modal-aguinaldo').classList.add('hidden');
        document.body.style.overflow = '';
        if (agHuboCambio) {
            sessionStorage.setItem('ag_reopen', '1');
            window.location.reload();
        }
    };

    window.llenarSaldoAguinaldo = function() {
        if (agSaldoActual > 0) {
            document.getElementById('ag-pago-monto').value = agSaldoActual.toFixed(2);
            document.getElementById('ag-pago-nota').value = 'Liquidación aguinaldo ' + document.getElementById('ag-anio').value;
        }
    };

    window.cargarResumenAguinaldo = function() {
        var anio = document.getElementById('ag-anio').value;
        var lista = document.getElementById('ag-lista-abonos');
        lista.innerHTML = '<div class="text-center py-3 text-slate-400">Cargando...</div>';

        fetch('aguinaldo_api.php?empleado_id=' + agEmpId + '&anio=' + anio)
            .then(function(r){ return r.json(); })
            .then(function(d){
                if (!d.ok) { lista.innerHTML = '<div class="text-red-600">Error: ' + (d.error || '') + '</div>'; return; }
                var asignadoEff = (d.monto_asignado > 0) ? d.monto_asignado : agMontoSugerido;
                var pagadoEff = d.pagado || 0;
                var saldoEff = asignadoEff > 0 ? Math.max(0, +(asignadoEff - pagadoEff).toFixed(2)) : 0;
                agSaldoActual = saldoEff;
                var fmtM = function(v){ return v.toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2}); };
                document.getElementById('ag-kpi-asignado').textContent = '$' + fmtM(asignadoEff);
                document.getElementById('ag-kpi-pagado').textContent = '$' + d.pagado_fmt;
                document.getElementById('ag-kpi-saldo').textContent = '$' + fmtM(saldoEff);
                document.getElementById('ag-meta-monto').value = asignadoEff > 0 ? asignadoEff.toFixed(2) : '';
                if (asignadoEff > 0 && pagadoEff >= asignadoEff) d.estado = 'liquidado';
                else if (pagadoEff > 0) d.estado = 'parcial';
                else if (asignadoEff > 0) d.estado = 'pendiente';

                var badge = document.getElementById('ag-estado-badge');
                var mapa = {
                    sin_meta:  ['Sin meta',  'bg-slate-200 text-slate-600'],
                    pendiente: ['Pendiente', 'pb-bg-dorado'],
                    parcial:   ['Parcial',   'pb-bg-turquesa'],
                    liquidado: ['Liquidado', 'pb-bg-morado']
                };
                var info = mapa[d.estado] || mapa.sin_meta;
                badge.textContent = info[0];
                badge.className = 'text-[10px] font-bold px-2 py-0.5 rounded-full ' + info[1];

                var btnLiq = document.getElementById('ag-btn-liquidar');
                btnLiq.classList.toggle('hidden', !(agSaldoActual > 0));

                if (!d.abonos || d.abonos.length === 0) {
                    lista.innerHTML = '<div class="text-center py-3 text-slate-400 bg-slate-50 rounded-lg">Sin pagos de aguinaldo en ' + anio + '</div>';
                } else {
                    lista.innerHTML = d.abonos.map(function(a) {
                        return '<div class="flex items-center justify-between bg-slate-50 border border-slate-200 rounded-lg px-3 py-2">' +
                            '<div><div class="font-bold text-slate-800">$' + a.monto_neto_fmt + ' <span class="font-normal text-slate-400">· ' + a.metodo_pago + '</span></div>' +
                            '<div class="text-[11px] text-slate-500">' + a.fecha_pago_fmt + (a.nota ? ' — ' + a.nota : '') + '</div></div>' +
                            '<button type="button" onclick="reversarPagoAguinaldo(' + a.id + ', \'' + a.monto_neto_fmt + '\', ' + anio + ', \'modal\')" class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-red-50 hover:bg-red-100 text-red-600 text-[11px] font-bold transition" title="Reversar pago de aguinaldo"><i class="fa-solid fa-rotate-left"></i> Reversar</button>' +
                            '</div>';
                    }).join('');
                }
            })
            .catch(function(){ lista.innerHTML = '<div class="text-red-600">Error de conexión</div>'; });
    };

    window.guardarMetaAguinaldo = function() {
        var fd = new FormData();
        fd.append('csrf_token', AG_CSRF);
        fd.append('action', 'guardar_meta');
        fd.append('empleado_id', agEmpId);
        fd.append('anio', document.getElementById('ag-anio').value);
        fd.append('monto_asignado', document.getElementById('ag-meta-monto').value || '0');
        fetch('aguinaldo_api.php', { method: 'POST', body: fd })
            .then(function(r){ return r.json(); })
            .then(function(d){
                if (d.ok) { agHuboCambio = true; cargarResumenAguinaldo(); }
                else alert('Error: ' + (d.error || 'No se pudo guardar la meta'));
            });
    };

        window.reversarPagoAguinaldo = function(pagoId, montoFmt, anio, origen) {
        var motivo = prompt('¿Deseas REVERSAR el pago de aguinaldo de $' + montoFmt + ' (' + anio + ')?\n\nEscribe el motivo de la reversa (quedará en auditoría):');
        if (motivo === null) return;
        motivo = motivo.trim();
        if (!motivo) {
            alert('Debes escribir un motivo para reversar el pago.');
            return;
        }
        var fd = new FormData();
        fd.append('csrf_token', AG_CSRF);
        fd.append('action', 'reversar_pago');
        fd.append('empleado_id', agEmpId || 1);
        fd.append('anio', anio || document.getElementById('ag-anio').value);
        fd.append('pago_id', pagoId);
        fd.append('motivo', motivo);

        fetch('aguinaldo_api.php', { method: 'POST', body: fd })
            .then(function(r){ return r.json(); })
            .then(function(d){
                if (d.ok) {
                    agHuboCambio = true;
                    if (origen === 'modal') {
                        cargarResumenAguinaldo();
                    } else {
                        window.location.reload();
                    }
                } else {
                    alert('Error: ' + (d.error || 'No se pudo reversar'));
                }
            })
            .catch(function(){ alert('Error de conexión'); });
    };

    window.registrarPagoAguinaldo = function(e) {
        e.preventDefault();
        var btn = document.getElementById('ag-btn-guardar-pago');
        btn.disabled = true;
        var fd = new FormData();
        fd.append('csrf_token', AG_CSRF);
        fd.append('action', 'registrar_pago');
        fd.append('empleado_id', agEmpId);
        fd.append('anio', document.getElementById('ag-anio').value);
        fd.append('monto_neto', document.getElementById('ag-pago-monto').value);
        fd.append('fecha_pago', document.getElementById('ag-pago-fecha').value);
        fd.append('metodo_pago', document.getElementById('ag-pago-metodo').value);
        fd.append('nota', document.getElementById('ag-pago-nota').value);

        fetch('aguinaldo_api.php', { method: 'POST', body: fd })
            .then(function(r){ return r.json(); })
            .then(function(d){
                btn.disabled = false;
                if (d.ok) {
                    document.getElementById('ag-pago-monto').value = '';
                    document.getElementById('ag-pago-nota').value = '';
                    agHuboCambio = true;
                    cargarResumenAguinaldo();
                } else {
                    alert('Error: ' + (d.error || 'No se pudo registrar'));
                }
            })
            .catch(function(){ btn.disabled = false; alert('Error de conexión'); });
    };
    window.toggleSeccionAguinaldo = function(forzarAbrir) {
        var panel = document.getElementById('ag-panel-colapsable');
        var ico   = document.getElementById('ico-toggle-aguinaldo');
        var txt   = document.getElementById('txt-toggle-aguinaldo');
        if (!panel) return;
        var abrir = (forzarAbrir === true) ? true : panel.classList.contains('hidden');
        panel.classList.toggle('hidden', !abrir);
        if (ico) ico.className = 'fa-solid ' + (abrir ? 'fa-chevron-up' : 'fa-chevron-down') + ' text-[10px]';
        if (txt) txt.textContent = abrir ? 'Ocultar' : 'Mostrar';
    };

    if (sessionStorage.getItem('ag_reopen') === '1') {
        sessionStorage.removeItem('ag_reopen');
        toggleSeccionAguinaldo(true);
    }
})();
</script>
<script>
(function() {
    var KEY = 'pb_sal_abierto';
    window.toggleSeccionSalarios = function(forzarAbrir) {
        var panel = document.getElementById('sal-panel-colapsable');
        var ico   = document.getElementById('ico-toggle-salarios');
        var txt   = document.getElementById('txt-toggle-salarios');
        if (!panel) return;
        var abrir = (typeof forzarAbrir === 'boolean') ? forzarAbrir : panel.classList.contains('hidden');
        panel.classList.toggle('hidden', !abrir);
        if (ico) ico.className = abrir ? 'fa-solid fa-chevron-up text-[10px]' : 'fa-solid fa-chevron-down text-[10px]';
        if (txt) txt.textContent = abrir ? 'Ocultar' : 'Mostrar';
        try { sessionStorage.setItem(KEY, abrir ? '1' : '0'); } catch (e) {}
    };
    document.addEventListener('DOMContentLoaded', function() {
        try {
            if (sessionStorage.getItem(KEY) === '1') window.toggleSeccionSalarios(true);
        } catch (e) {}
    });
})();
</script>
<script>
(function() {
    var KEY = 'pb_sal_ocultar_montos';
    function aplicarOjito(ocultar) {
        var panel = document.getElementById('sal-panel-colapsable');
        if (!panel) return;
        panel.querySelectorAll('table tbody tr').forEach(function(tr) {
            var tds = tr.children;
            if (!tds || tds.length < 3) return;
            var td = tds[2]; // Columna SALARIO SEMANAL
            if (!td.dataset.origHtml) td.dataset.origHtml = td.innerHTML;
            if (ocultar) {
                if (!td.dataset.masked) {
                    td.innerHTML = '<div class="font-bold text-slate-500 tracking-wider">••••</div>'
                        + '<div class="text-[11px] text-slate-400">Oculto</div>';
                    td.dataset.masked = '1';
                }
            } else if (td.dataset.masked) {
                td.innerHTML = td.dataset.origHtml;
                delete td.dataset.masked;
            }
        });
        var ico = document.getElementById('ico-ojito-salarios');
        var txt = document.getElementById('txt-ojito-salarios');
        if (ico) ico.className = ocultar ? 'fa-solid fa-eye text-[11px]' : 'fa-solid fa-eye-slash text-[11px]';
        if (txt) txt.textContent = ocultar ? 'Mostrar montos' : 'Ocultar montos';
    }
    window.toggleOjitoSalarios = function(forzarOcultar) {
        var actual = true;
        try {
            var saved = localStorage.getItem(KEY);
            actual = (saved === null) ? true : (saved === '1');
        } catch (e) {}
        var sig = (typeof forzarOcultar === 'boolean') ? forzarOcultar : !actual;
        try { localStorage.setItem(KEY, sig ? '1' : '0'); } catch (e) {}
        aplicarOjito(sig);
    };
    function init() {
        var ocultar = true;
        try {
            var saved = localStorage.getItem(KEY);
            ocultar = (saved === null) ? true : (saved === '1');
        } catch (e) {}
        aplicarOjito(ocultar);
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
</script>
<script>
let _histSalEmpActual = 0;

function syncSalarioSemanal() {
    const d = parseFloat(document.getElementById('hist-sal-diario').value) || 0;
    document.getElementById('hist-sal-semanal-preview').value = '$' + (d * 7).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

function abrirHistorialSalarios(empleadoId) {
    _histSalEmpActual = empleadoId;
    document.getElementById('hist-sal-emp-id').value = empleadoId;
    document.getElementById('hist-sal-diario').value = '';
    document.getElementById('hist-sal-semanal-preview').value = '$0.00';
    document.getElementById('hist-sal-fecha').value = new Date().toLocaleDateString('en-CA');
    document.getElementById('hist-sal-motivo').value = '';
    document.getElementById('modal-historial-salarios').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    cargarHistorialSalarios(empleadoId);
}

function cerrarHistorialSalarios() {
    document.getElementById('modal-historial-salarios').classList.add('hidden');
    document.body.style.overflow = '';
}

function cargarHistorialSalarios(empleadoId) {
    const cuerpo = document.getElementById('hist-sal-cuerpo');
    cuerpo.innerHTML = '<div class="text-center text-slate-400 py-10"><i class="fa-solid fa-spinner fa-spin text-2xl"></i><p class="mt-2 text-xs">Cargando...</p></div>';

    fetch('historial_salarios.php?empleado_id=' + empleadoId)
        .then(r => r.json())
        .then(data => {
            if (!data.ok) {
                cuerpo.innerHTML = '<div class="text-red-600 text-center py-8 text-xs font-bold">Error: ' + (data.error || 'desconocido') + '</div>';
                return;
            }
            document.getElementById('hist-sal-nombre').textContent = data.empleado.nombre + (data.empleado.es_parcial ? ' · MEDIA JORNADA (50%)' : ' · JORNADA COMPLETA');
            const notaParcial = document.getElementById('hist-sal-nota-parcial');
            if (data.empleado.es_parcial) {
                notaParcial.textContent = 'Este empleado trabaja media jornada: captura el salario diario base y el sistema lo divide automáticamente a la mitad al pagar.';
                notaParcial.classList.remove('hidden');
            } else {
                notaParcial.classList.add('hidden');
            }

            if (!data.registros.length) {
                cuerpo.innerHTML = '<div class="text-center text-slate-400 py-8 text-xs">Sin registros en el historial salarial.</div>';
                return;
            }

            cuerpo.innerHTML = data.registros.map(r => {
                const badge = r.estado === 'vigente'
                    ? '<span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-700">VIGENTE</span>'
                    : (r.estado === 'programado'
                        ? '<span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-100 text-amber-700">PROGRAMADO</span>'
                        : '<span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-slate-100 text-slate-500">HISTÓRICO</span>');
                const fin = r.fecha_fin ? r.fecha_fin : 'Actual';
                const diarioEf = data.empleado.es_parcial
                    ? `<span class="text-[11px] text-amber-700 font-bold"> (efectivo 50%: $${r.salario_diario_efectivo.toFixed(2)}/día)</span>`
                    : '';
                const btnDel = data.registros.length > 1
                    ? `<button type="button" onclick="eliminarSalarioHistorial(${r.id})" title="Eliminar registro" class="text-slate-400 hover:text-red-600 transition text-xs"><i class="fa-solid fa-trash"></i></button>
                <a href="reporte_pasivo_laboral.php" target="_blank" class="px-3.5 py-1.5 rounded-lg font-bold text-xs text-white transition inline-flex items-center gap-1.5 shadow-sm" style="background-color:#6a0973;" onmouseover="this.style.backgroundColor='#d90d98'" onmouseout="this.style.backgroundColor='#6a0973'"><i class="fa-solid fa-scale-balanced"></i> Pasivo Laboral</a>`
                    : '';
                return `
                    <div class="border border-slate-200 rounded-xl p-3.5 bg-white">
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-black text-[#6a0973]">${r.anio}</span>
                                ${badge}
                            </div>
                            ${btnDel}
                        </div>
                        <div class="text-sm font-black text-slate-900">
                            $${r.salario_diario.toFixed(2)} / día <span class="text-xs font-semibold text-slate-500">($${r.salario_semanal.toFixed(2)} / sem)</span>${diarioEf}
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">
                            <i class="fa-regular fa-calendar mr-1"></i> ${r.fecha_inicio} &rarr; ${fin}
                        </div>
                        ${r.motivo ? `<div class="text-[11px] text-slate-600 mt-1 font-medium">${r.motivo}</div>` : ''}
                    </div>
                `;
            }).join('');
        })
        .catch(() => {
            cuerpo.innerHTML = '<div class="text-red-600 text-center py-8 text-xs">Error de conexión</div>';
        });
}

function guardarSalarioHistorial(e) {
    e.preventDefault();
    const btn = document.getElementById('btn-guardar-sal-hist');
    btn.disabled = true;

    const fd = new FormData();
    fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
    fd.append('accion', 'agregar');
    fd.append('empleado_id', _histSalEmpActual);
    fd.append('salario_diario', document.getElementById('hist-sal-diario').value);
    fd.append('fecha_inicio', document.getElementById('hist-sal-fecha').value);
    fd.append('motivo', document.getElementById('hist-sal-motivo').value);

    fetch('historial_salarios.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            btn.disabled = false;
            if (!data.ok) {
                alert(data.error || 'No se pudo guardar');
                return;
            }
            document.getElementById('hist-sal-diario').value = '';
            document.getElementById('hist-sal-semanal-preview').value = '$0.00';
            document.getElementById('hist-sal-motivo').value = '';
            cargarHistorialSalarios(_histSalEmpActual);
        })
        .catch(() => {
            btn.disabled = false;
            alert('Error de conexión');
        });
}

function eliminarSalarioHistorial(regId) {
    if (!confirm('¿Eliminar este registro del historial salarial?')) return;
    const fd = new FormData();
    fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
    fd.append('accion', 'eliminar');
    fd.append('empleado_id', _histSalEmpActual);
    fd.append('id', regId);

    fetch('historial_salarios.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (!data.ok) {
                alert(data.error || 'No se pudo eliminar');
                return;
            }
            cargarHistorialSalarios(_histSalEmpActual);
        });
}
</script>
<script>
let _calcEmpId = 0;
let _calcTipo = 'renuncia';
let _calcConceptos = [];
let _calcAjustes = {};

function actualizarBotonesTipoSalida() {
    const bRen = document.getElementById('btn-tipo-renuncia');
    const bLiq = document.getElementById('btn-tipo-liquidacion');
    const w20  = document.getElementById('wrap-20-dias');
    if (_calcTipo === 'renuncia') {
        bRen.style.backgroundColor = '#6a0973'; bRen.style.color = '#ffffff'; bRen.style.borderColor = '#6a0973';
        bLiq.style.backgroundColor = '#ffffff'; bLiq.style.color = '#475569'; bLiq.style.borderColor = '#cbd5e1';
        w20.classList.add('hidden');
    } else {
        bLiq.style.backgroundColor = '#d90d98'; bLiq.style.color = '#ffffff'; bLiq.style.borderColor = '#d90d98';
        bRen.style.backgroundColor = '#ffffff'; bRen.style.color = '#475569'; bRen.style.borderColor = '#cbd5e1';
        w20.classList.remove('hidden');
    }
}

function setTipoSalida(tipo) {
    _calcTipo = tipo;
    _calcAjustes = {};
    const selMot = document.getElementById('calc-motivo-salida');
    if (selMot) selMot.value = (tipo === 'liquidacion') ? 'cese' : 'voluntaria';
    actualizarBotonesTipoSalida();
    recalcularSalida();
}

function abrirCalculadoraSalida(empleadoId) {
    _calcEmpId = empleadoId;
    _calcTipo = 'renuncia';
    _calcAjustes = {};
    document.getElementById('calc-fecha-salida').value = new Date().toLocaleDateString('en-CA');
    document.getElementById('calc-dias-pend').value = '';
    document.getElementById('calc-vac-tomadas').value = '';
    document.getElementById('calc-20-dias').checked = false;
    const selMot = document.getElementById('calc-motivo-salida');
    if (selMot) selMot.value = 'voluntaria';
    const obs = document.getElementById('calc-observaciones');
    if (obs) obs.value = '';
    actualizarBotonesTipoSalida();
    document.getElementById('modal-calculadora-salida').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    recalcularSalida();
}

function cerrarCalculadoraSalida() {
    document.getElementById('modal-calculadora-salida').classList.add('hidden');
    document.body.style.overflow = '';
}

function queryCalculadoraSalida(incluirAjustes) {
    const selMot = document.getElementById('calc-motivo-salida');
    const obs = document.getElementById('calc-observaciones');
    const obj = {
        empleado_id: _calcEmpId,
        tipo_salida: _calcTipo,
        fecha_salida: document.getElementById('calc-fecha-salida').value,
        dias_pendientes: document.getElementById('calc-dias-pend').value === '' ? 'auto' : document.getElementById('calc-dias-pend').value,
        vacaciones_tomadas: document.getElementById('calc-vac-tomadas').value === '' ? 'auto' : document.getElementById('calc-vac-tomadas').value,
        incluir_20_dias: document.getElementById('calc-20-dias').checked ? 1 : 0,
        motivo_salida: selMot ? selMot.value : (_calcTipo === 'liquidacion' ? 'cese' : 'voluntaria'),
        observaciones: obs ? obs.value.trim() : ''
    };
    if (incluirAjustes && Object.keys(_calcAjustes).length > 0) {
        obj.ajustes = JSON.stringify(_calcAjustes);
    }
    return new URLSearchParams(obj).toString();
}

function fmtMonedaInput(n) {
    return parseFloat(n || 0).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

function parseMonedaInput(val) {
    const limpio = String(val || '0').replace(/[^0-9.]/g, '');
    const num = parseFloat(limpio);
    return isNaN(num) ? 0 : Math.max(0, num);
}

function formatearInputConcepto(clave) {
    const inp = document.getElementById('inp-calc-' + clave);
    if (!inp) return;
    const monto = parseMonedaInput(inp.value);
    inp.value = fmtMonedaInput(monto);
}

function actualizarTotalLocal() {
    let total = 0;
    _calcConceptos.forEach(c => {
        const aj = _calcAjustes[c.clave];
        const activo = aj ? aj.activo : c.activo;
        const monto  = aj ? aj.monto  : c.monto;
        if (activo) total += parseFloat(monto || 0);
    });
    document.getElementById('calc-sal-total').textContent =
        '$' + total.toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' MXN';
}

function toggleConceptoSalida(clave, checked) {
    const base = _calcConceptos.find(x => x.clave === clave);
    if (!base) return;
    const inp = document.getElementById('inp-calc-' + clave);
    const card = document.getElementById('card-calc-' + clave);
    let montoActual = inp ? parseMonedaInput(inp.value) : base.monto_calc;
    if (checked && montoActual <= 0 && base.monto_calc > 0) {
        montoActual = base.monto_calc;
        if (inp) inp.value = fmtMonedaInput(montoActual);
    }
    _calcAjustes[clave] = { activo: checked, monto: montoActual };
    if (inp) {
        inp.disabled = !checked;
        inp.style.opacity = checked ? '1' : '0.45';
    }
    if (card) {
        card.style.opacity = checked ? '1' : '0.55';
        card.style.backgroundColor = checked ? '#ffffff' : '#f8fafc';
    }
    actualizarTotalLocal();
}

function editarMontoConcepto(clave, val) {
    const monto = parseMonedaInput(val);
    const chk = document.getElementById('chk-calc-' + clave);
    const activo = chk ? chk.checked : true;
    _calcAjustes[clave] = { activo: activo, monto: monto };
    actualizarTotalLocal();
}

function restaurarCalculoLFT() {
    _calcAjustes = {};
    recalcularSalida();
}

function renderizarConceptosSalida() {
    const cuerpo = document.getElementById('calc-sal-cuerpo');
    const hayAjustes = Object.keys(_calcAjustes).length > 0;
    cuerpo.innerHTML = `
        <div class="flex items-center justify-between mb-2">
            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Activa/desactiva o edita cada renglón</span>
            <button type="button" onclick="restaurarCalculoLFT()" class="text-[11px] font-bold text-purple-700 hover:underline cursor-pointer">
                <i class="fa-solid fa-rotate-left mr-1"></i>Restaurar LFT
            </button>
        </div>
        <div class="space-y-2">
            ${_calcConceptos.map(c => {
                const aj = _calcAjustes[c.clave];
                const activo = aj ? aj.activo : c.activo;
                const monto  = aj ? aj.monto  : c.monto;
                return `
                <div id="card-calc-${c.clave}" class="flex items-center justify-between gap-2.5 p-3 rounded-xl border border-slate-200 transition" style="background-color:${activo ? '#ffffff' : '#f8fafc'}; opacity:${activo ? '1' : '0.55'};">
                    <div class="flex items-start gap-2.5 min-w-0">
                        <input type="checkbox" id="chk-calc-${c.clave}" ${activo ? 'checked' : ''} onchange="toggleConceptoSalida('${c.clave}', this.checked)" class="mt-0.5 rounded cursor-pointer">
                        <div class="min-w-0">
                            <div class="text-xs font-black text-slate-800">${c.nombre}</div>
                            <div class="text-[11px] text-slate-500">${c.detalle}</div>
                        </div>
                    </div>
                    <div class="flex items-center gap-1 shrink-0">
                        <span class="text-xs font-bold text-slate-400">$</span>
                        <input type="text" inputmode="decimal" id="inp-calc-${c.clave}" value="${fmtMonedaInput(monto)}" ${activo ? '' : 'disabled'} onfocus="this.select()" oninput="editarMontoConcepto('${c.clave}', this.value)" onblur="formatearInputConcepto('${c.clave}')" class="w-28 px-2 py-1 text-right text-xs font-black text-slate-900 border border-slate-300 rounded-lg bg-white" style="opacity:${activo ? '1' : '0.45'};">
                    </div>
                </div>`;
            }).join('')}
        </div>
    `;
    actualizarTotalLocal();
}

function recalcularSalida() {
    if (!_calcEmpId) return;
    const cuerpo = document.getElementById('calc-sal-cuerpo');
    fetch('calcular_salida.php?' + queryCalculadoraSalida(false))
        .then(r => r.json())
        .then(data => {
            if (!data.ok) {
                cuerpo.innerHTML = '<div class="text-red-600 text-xs font-bold text-center py-8">' + (data.error || 'Error') + '</div>';
                return;
            }
            if (document.getElementById('calc-dias-pend').value === '' && data.parametros.dias_pendientes_auto !== undefined) {
                document.getElementById('calc-dias-pend').value = data.parametros.dias_pendientes_auto;
            }
            if (document.getElementById('calc-vac-tomadas').value === '' && data.parametros.vac_tomadas_auto !== undefined) {
                document.getElementById('calc-vac-tomadas').value = data.parametros.vac_tomadas_auto;
            }
            document.getElementById('calc-sal-nombre').textContent =
                data.empleado.nombre + ' · Ingreso: ' + data.empleado.fecha_ingreso +
                ' · ' + data.parametros.anios_exactos + ' años · $' + data.parametros.salario_diario.toFixed(2) + '/día';

            _calcConceptos = data.conceptos;
            renderizarConceptosSalida();
        })
        .catch(() => {
            cuerpo.innerHTML = '<div class="text-red-600 text-xs text-center py-8">Error de conexión</div>';
        });
}

function imprimirReciboSalida() {
    window.open('imprimir_finiquito.php?' + queryCalculadoraSalida(true), '_blank');
}
</script>