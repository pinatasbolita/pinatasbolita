<?php
// Plan Semanal de Productividad — Piñatas Bolita
$puede_editar = in_array($rol_usuario, ['superadmin', 'admin'], true);

// ── 1. Cálculo de semana (Lunes a Domingo, vista principal Lunes a Viernes) ──
$semana_param = trim($_GET['semana'] ?? '');
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $semana_param)) {
    $ts_base = strtotime($semana_param);
} else {
    $ts_base = strtotime('today');
}
$dia_semana_num = intval(date('N', $ts_base)); // 1=Lun .. 7=Dom
$ts_lunes       = strtotime('-' . ($dia_semana_num - 1) . ' days', $ts_base);
$semana_inicio  = date('Y-m-d', $ts_lunes);
$semana_vie     = date('Y-m-d', strtotime('+4 days', $ts_lunes));
$semana_dom     = date('Y-m-d', strtotime('+6 days', $ts_lunes));
$semana_ant     = date('Y-m-d', strtotime('-7 days', $ts_lunes));
$semana_sig     = date('Y-m-d', strtotime('+7 days', $ts_lunes));

$meses_es = [1=>'Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
$titulo_rango = 'Semana del ' . date('d', $ts_lunes) . ' ' . $meses_es[intval(date('n', $ts_lunes))]
              . ' al ' . date('d', strtotime($semana_dom)) . ' ' . $meses_es[intval(date('n', strtotime($semana_dom)))]
              . ' ' . date('Y', strtotime($semana_dom));

$dias_laborales = [
    ['ymd' => date('Y-m-d', $ts_lunes),                     'nombre' => 'Lunes'],
    ['ymd' => date('Y-m-d', strtotime('+1 day', $ts_lunes)), 'nombre' => 'Martes'],
    ['ymd' => date('Y-m-d', strtotime('+2 days', $ts_lunes)),'nombre' => 'Miércoles'],
    ['ymd' => date('Y-m-d', strtotime('+3 days', $ts_lunes)),'nombre' => 'Jueves'],
    ['ymd' => date('Y-m-d', strtotime('+4 days', $ts_lunes)),'nombre' => 'Viernes'],
    ['ymd' => date('Y-m-d', strtotime('+5 days', $ts_lunes)),'nombre' => 'Sábado'],
    ['ymd' => date('Y-m-d', strtotime('+6 days', $ts_lunes)),'nombre' => 'Domingo'],
];

// ── 2. Armadores activos (100% dinámico) ──
$armadores = [];
if ($es_armador && $usuario_actual_id > 0) {
    $stmt = $conexion->prepare("SELECT id, nombre FROM usuarios WHERE id = ? AND deleted_at IS NULL LIMIT 1");
    $stmt->bind_param('i', $usuario_actual_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) $armadores[] = $row;
} else {
    $res = $conexion->query("SELECT id, nombre FROM usuarios WHERE rol = 'armador' AND activo = 1 AND deleted_at IS NULL ORDER BY nombre ASC");
    if ($res) while ($row = $res->fetch_assoc()) $armadores[] = $row;
}

// ── 3. Metas semanales dinámicas ──
$metas = [];
$stmt = $conexion->prepare("SELECT usuario_id, meta_piezas, nota FROM produccion_metas_semanales WHERE semana_inicio = ?");
$stmt->bind_param('s', $semana_inicio);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $metas[intval($row['usuario_id'])] = [
        'meta' => intval($row['meta_piezas']),
        'nota' => $row['nota'] ?? '',
    ];
}

// ── 3b. Días no laborados de la semana ──
$dias_no_lab = []; // [usuario_id][ymd] => motivo (0 = todo el taller)
$stmt_nl = $conexion->prepare("SELECT usuario_id, fecha, motivo FROM produccion_dias_no_laborados WHERE fecha BETWEEN ? AND ?");
if ($stmt_nl) {
    $stmt_nl->bind_param('ss', $semana_inicio, $semana_dom);
    $stmt_nl->execute();
    $res_nl = $stmt_nl->get_result();
    while ($rnl = $res_nl->fetch_assoc()) {
        $dias_no_lab[intval($rnl['usuario_id'])][$rnl['fecha']] = $rnl['motivo'];
    }
}

// ── 4. Asignaciones de la semana ──
$asig_grid = [];   // [usuario_id][ymd][]
$resumen   = [];   // [usuario_id] => stats
foreach ($armadores as $a) {
    $uid = intval($a['id']);
    $resumen[$uid] = [
        'meta'      => $metas[$uid]['meta'] ?? 200,
        'asignado'  => 0,
        'logrado'   => 0,
        'en_proc'   => 0,
        'hoy_comp'  => 0,
        'motivos'   => ['demanda' => 0, 'stock_cero_rotacion' => 0, 'resurtido' => 0],
    ];
}

$stmt = $conexion->prepare("
    SELECT pa.id, pa.usuario_id, pa.producto_id, pa.cantidad, pa.prioridad,
           pa.motivo_asignacion, pa.estatus,
           DATE(pa.fecha_asignacion) AS dia_asig,
           DATE(COALESCE(pa.fecha_fin, pa.fecha_asignacion)) AS dia_fin,
           p.nombre AS producto_nombre
    FROM produccion_asignaciones pa
    INNER JOIN productos p ON p.id = pa.producto_id
    WHERE pa.deleted_at IS NULL
      AND DATE(pa.fecha_asignacion) BETWEEN ? AND ?
    ORDER BY pa.fecha_asignacion ASC, p.nombre ASC
");
$stmt->bind_param('ss', $semana_inicio, $semana_dom);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $uid = intval($row['usuario_id']);
    if (!isset($resumen[$uid])) continue;

    $dia = $row['dia_asig'];

    $cant   = intval($row['cantidad']);
    $motivo = $row['motivo_asignacion'] ?: 'resurtido';
    if (!isset($resumen[$uid]['motivos'][$motivo])) $motivo = 'resurtido';

    $asig_grid[$uid][$dia][] = $row;
    $resumen[$uid]['asignado'] += $cant;
    $resumen[$uid]['motivos'][$motivo] += $cant;

    if ($row['estatus'] === 'Completado') {
        $resumen[$uid]['logrado'] += $cant;
        if ($row['dia_fin'] === $hoy_ymd) {
            $resumen[$uid]['hoy_comp'] += $cant;
        }
    } elseif ($row['estatus'] === 'En Proceso') {
        $resumen[$uid]['en_proc'] += $cant;
    }
}

// ── 5. Totales globales del taller ──
$taller_meta     = 0;
$taller_asignado = 0;
$taller_logrado  = 0;
foreach ($resumen as $st) {
    $taller_meta     += $st['meta'];
    $taller_asignado += $st['asignado'];
    $taller_logrado  += $st['logrado'];
}
$taller_pct = $taller_meta > 0 ? min(999, (int)round(($taller_logrado / $taller_meta) * 100)) : 0;

// ── 6. Récord personal (solo vista armador) ──
$record_semanal = 0;
if ($es_armador && $usuario_actual_id > 0) {
    $stmt = $conexion->prepare("
        SELECT COALESCE(MAX(tot), 0) AS rec
        FROM (
            SELECT YEARWEEK(COALESCE(fecha_fin, fecha_asignacion), 1) AS yw, SUM(cantidad) AS tot
            FROM produccion_asignaciones
            WHERE usuario_id = ? AND estatus = 'Completado' AND deleted_at IS NULL
            GROUP BY yw
        ) t
    ");
    $stmt->bind_param('i', $usuario_actual_id);
    $stmt->execute();
    $record_semanal = intval($stmt->get_result()->fetch_assoc()['rec'] ?? 0);
}

// ── 7. Motor de Sugerencia Inteligente (solo superadmin/admin) ──
$sug_demanda   = [];
$sug_stock0    = [];
$sug_resurtido = [];
$productos_cat = [];

$sug_mercado = trim($_GET['sug_mercado'] ?? 'local');
if (!in_array($sug_mercado, ['local', 'todos', 'foraneo'], true)) {
    $sug_mercado = 'local';
}
$filtro_mercado_sql = '';
if ($sug_mercado === 'local') {
    $filtro_mercado_sql = " AND COALESCE(c.tipo_demanda, 'local') = 'local'";
} elseif ($sug_mercado === 'foraneo') {
    $filtro_mercado_sql = " AND COALESCE(c.tipo_demanda, 'local') = 'foraneo'";
}

if ($puede_editar) {
    $rp = $conexion->query("SELECT id, nombre, cantidad_disponible FROM productos WHERE deleted_at IS NULL ORDER BY nombre ASC");
    if ($rp) while ($row = $rp->fetch_assoc()) $productos_cat[] = $row;

    // 7a. Por demanda (Pedidos activos con déficit, filtrados por mercado)
    $r1 = $conexion->query("
        SELECT pr.id, pr.nombre, pr.cantidad_disponible AS stock,
               SUM(pd.cantidad_pendiente) AS demanda,
               SUM(CASE WHEN COALESCE(c.tipo_demanda, 'local') = 'local' THEN pd.cantidad_pendiente ELSE 0 END) AS dem_local,
               SUM(CASE WHEN COALESCE(c.tipo_demanda, 'local') = 'foraneo' THEN pd.cantidad_pendiente ELSE 0 END) AS dem_foraneo,
               COALESCE(pa.en_prod, 0) AS en_prod,
               GREATEST(SUM(pd.cantidad_pendiente) - pr.cantidad_disponible - COALESCE(pa.en_prod, 0), 0) AS sugerido
        FROM pedido_detalle pd
        INNER JOIN pedidos p ON p.id = pd.pedido_id AND p.deleted_at IS NULL AND p.estado IN ('pendiente','parcial')
        LEFT JOIN clientes c ON c.id = p.cliente_id
        INNER JOIN productos pr ON pr.id = pd.producto_id AND pr.deleted_at IS NULL
        LEFT JOIN (
            SELECT producto_id, SUM(cantidad) AS en_prod
            FROM produccion_asignaciones
            WHERE deleted_at IS NULL AND estatus IN ('Pendiente','En Proceso')
            GROUP BY producto_id
        ) pa ON pa.producto_id = pr.id
        WHERE pd.cantidad_pendiente > 0 {$filtro_mercado_sql}
        GROUP BY pr.id, pr.nombre, pr.cantidad_disponible, pa.en_prod
        HAVING sugerido > 0
        ORDER BY sugerido DESC, demanda DESC
        LIMIT 12
    ");
    if ($r1) while ($row = $r1->fetch_assoc()) $sug_demanda[] = $row;

    $filtro_temporada_sql = " AND NOT EXISTS (SELECT 1 FROM producto_categoria pc_tmp INNER JOIN categorias cat_tmp ON cat_tmp.id = pc_tmp.categoria_id WHERE pc_tmp.producto_id = pr.id AND cat_tmp.slug IN ('patrias', 'halloween', 'navidad'))";

    // 7b. Stock 0 con buena rotación (últimos 90 días >= 5 pzas vendidas, filtrado por mercado)
    $r2 = $conexion->query("
        SELECT pr.id, pr.nombre, pr.cantidad_disponible AS stock,
               COALESCE(v90.vendido, 0) AS vendido_90d,
               COALESCE(pa.en_prod, 0) AS en_prod
        FROM productos pr
        INNER JOIN (
            SELECT vd.producto_id, SUM(vd.cantidad) AS vendido
            FROM ventas_detalle vd
            INNER JOIN ventas v ON v.id = vd.venta_id
            LEFT JOIN clientes c ON c.id = v.cliente_id
            WHERE v.fecha_venta >= DATE_SUB(CURDATE(), INTERVAL 90 DAY) {$filtro_mercado_sql}
            GROUP BY vd.producto_id
            HAVING SUM(vd.cantidad) >= 5
        ) v90 ON v90.producto_id = pr.id
        LEFT JOIN (
            SELECT producto_id, SUM(cantidad) AS en_prod
            FROM produccion_asignaciones
            WHERE deleted_at IS NULL AND estatus IN ('Pendiente','En Proceso')
            GROUP BY producto_id
        ) pa ON pa.producto_id = pr.id
        WHERE pr.deleted_at IS NULL AND pr.bajo_pedido = 0 AND pr.cantidad_disponible = 0 {$filtro_temporada_sql}
        ORDER BY vendido_90d DESC
        LIMIT 12
    ");
    if ($r2) while ($row = $r2->fetch_assoc()) $sug_stock0[] = $row;

    // 7c. Resurtido general (stock 1-2 piezas, rotación 90d filtrada por mercado)
    $r3 = $conexion->query("
        SELECT pr.id, pr.nombre, pr.cantidad_disponible AS stock,
               COALESCE(v90.vendido, 0) AS vendido_90d,
               COALESCE(pa.en_prod, 0) AS en_prod
        FROM productos pr
        LEFT JOIN (
            SELECT vd.producto_id, SUM(vd.cantidad) AS vendido
            FROM ventas_detalle vd
            INNER JOIN ventas v ON v.id = vd.venta_id
            LEFT JOIN clientes c ON c.id = v.cliente_id
            WHERE v.fecha_venta >= DATE_SUB(CURDATE(), INTERVAL 90 DAY) {$filtro_mercado_sql}
            GROUP BY vd.producto_id
        ) v90 ON v90.producto_id = pr.id
        LEFT JOIN (
            SELECT producto_id, SUM(cantidad) AS en_prod
            FROM produccion_asignaciones
            WHERE deleted_at IS NULL AND estatus IN ('Pendiente','En Proceso')
            GROUP BY producto_id
        ) pa ON pa.producto_id = pr.id
        WHERE pr.deleted_at IS NULL AND pr.bajo_pedido = 0 AND pr.cantidad_disponible IN (1, 2) {$filtro_temporada_sql}
        ORDER BY vendido_90d DESC, pr.nombre ASC
        LIMIT 12
    ");
    if ($r3) while ($row = $r3->fetch_assoc()) $sug_resurtido[] = $row;
}

$motivo_cfg = [
    'demanda'             => ['label' => 'Pedidos',   'color' => '#D90D98', 'bg' => '#fce7f3', 'txt' => '#9d174d'],
    'stock_cero_rotacion' => ['label' => 'Stock 0·AR','color' => '#09cddb', 'bg' => '#cffafe', 'txt' => '#155e75'],
    'resurtido'           => ['label' => 'Resurtido', 'color' => '#6a0973', 'bg' => '#f3e8ff', 'txt' => '#581c87'],
];
?>

<!-- ═══ CABECERA DE SEMANA Y RESUMEN GLOBAL ═══ -->
<?php include __DIR__ . '/recordatorio_produccion.php'; ?>
<div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-5">
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <h2 class="text-xl md:text-2xl font-black text-slate-900"><?= htmlspecialchars($titulo_rango) ?></h2>
            <p class="text-xs text-slate-500 mt-0.5">
                Plan semanal por armador (Lunes a Domingo) · Capacidad recomendada: 200–250 pzas/armador
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="index.php?modulo=produccion&vista=semanal&semana=<?= $semana_ant ?>"
               class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition">
                <i class="fa-solid fa-chevron-left mr-1"></i> Anterior
            </a>
            <a href="index.php?modulo=produccion&vista=semanal"
               class="px-3 py-2 rounded-xl text-xs font-bold text-white transition"
               style="background-color:#6a0973;">
                Semana actual
            </a>
            <button type="button" onclick="toggleTodosDiasPlan()" id="btn-toggle-todos-dias" class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition"><i class="fa-solid fa-up-down mr-1"></i> Expandir días</button>
            <a href="index.php?modulo=produccion&vista=semanal&semana=<?= $semana_sig ?>"
               class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition">
                Siguiente <i class="fa-solid fa-chevron-right ml-1"></i>
            </a>
            <?php if ($puede_editar): ?>
            <button type="button" onclick="abrirModalPlan('', '<?= $hoy_ymd >= $semana_inicio && $hoy_ymd <= $semana_dom ? $hoy_ymd : $semana_inicio ?>', '', '', 'demanda')"
                    class="px-4 py-2 rounded-xl text-xs font-bold text-white shadow-sm hover:opacity-90 transition"
                    style="background-color:#D90D98;">
                <i class="fa-solid fa-plus mr-1"></i> Asignar
            </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($puede_editar): ?>
    <div class="grid gap-2.5 mt-3 pt-3 border-t border-slate-100" style="grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));">
        <div class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between gap-2">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Objetivo de la Semana</div>
            <div class="text-lg font-black text-slate-900 num"><?= number_format($taller_meta) ?> pzas</div>
        </div>
        <div class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between gap-2">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Asignado</div>
            <div class="text-lg font-black text-slate-900 num"><?= number_format($taller_asignado) ?> pzas</div>
        </div>
        <div class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between gap-2">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Logrado (Completado)</div>
            <div class="text-lg font-black text-emerald-600 num"><?= number_format($taller_logrado) ?> pzas</div>
        </div>
        <div class="px-3 py-2 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between gap-2">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Cumplimiento Global</div>
            <div class="text-lg font-black num" style="color:#D90D98;"><?= $taller_pct ?>%</div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if ($es_armador && !empty($armadores)):
    $mi_id   = intval($armadores[0]['id']);
    $mi_st   = $resumen[$mi_id];
    $mi_meta = max(1, $mi_st['meta']);
    $mi_no_lab_cnt = 0;
    foreach ($dias_laborales as $dl_tmp) {
        if (isset($dias_no_lab[$mi_id][$dl_tmp['ymd']]) || isset($dias_no_lab[0][$dl_tmp['ymd']])) $mi_no_lab_cnt++;
    }
    $mi_dias_hab = max(1, 7 - $mi_no_lab_cnt);
    $mi_diaria = (int)ceil($mi_meta / $mi_dias_hab);
    $mi_hoy  = $mi_st['hoy_comp'];
    $mi_falta_hoy = max(0, $mi_diaria - $mi_hoy);
    $mi_pct_hoy   = min(100, (int)round(($mi_hoy / max(1, $mi_diaria)) * 100));
    $dia_lab_hoy  = min(7, max(1, intval(date('N'))));
    $esperado_hoy = min($mi_meta, $mi_diaria * $dia_lab_hoy);
    $dif_ritmo    = $mi_st['logrado'] - $esperado_hoy;
    $mi_logrado   = intval($mi_st['logrado']);
    $mi_pct_sem   = min(100, (int)round(($mi_logrado / max(1, $mi_meta)) * 100));
    $mi_asig_hoy = 0;
    $mi_pend_ant = 0;
    $stmt_mi = $conexion->prepare("
        SELECT
            COALESCE(SUM(CASE WHEN DATE(fecha_asignacion) = ? THEN cantidad ELSE 0 END), 0) AS asig_hoy,
            COALESCE(SUM(CASE WHEN DATE(fecha_asignacion) < ? AND estatus <> 'Completado' THEN cantidad ELSE 0 END), 0) AS pend_ant
        FROM produccion_asignaciones
        WHERE usuario_id = ? AND deleted_at IS NULL
    ");
    if ($stmt_mi) {
        $stmt_mi->bind_param('ssi', $hoy_ymd, $hoy_ymd, $mi_id);
        $stmt_mi->execute();
        $r_mi = $stmt_mi->get_result()->fetch_assoc();
        $mi_asig_hoy = intval($r_mi['asig_hoy'] ?? 0);
        $mi_pend_ant = intval($r_mi['pend_ant'] ?? 0);
        $stmt_mi->close();
    }
?>
<!-- ═══ PANEL MOTIVACIONAL PRIVADO DEL ARMADOR ═══ -->
<div class="bg-white p-5 rounded-2xl shadow-sm border-2 mb-5" style="border-color:#09cddb;">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div class="flex-1">
            <div class="text-[11px] font-bold uppercase tracking-wider" style="color:#6a0973;">Tu Avance Semanal</div>
            <h3 class="text-base md:text-lg font-black text-slate-900 mt-1 leading-snug">
                Tu objetivo de la semana es <span style="color:#6a0973;"><?= number_format($mi_meta) ?></span> piñatas; llevas de avance <span class="text-emerald-600"><?= number_format($mi_logrado) ?></span> piezas terminadas (<span style="color:#D90D98;"><?= $mi_pct_sem ?>%</span> de avance en relación al objetivo).
            </h3>
            <p class="text-xs md:text-sm text-slate-600 font-semibold mt-1">
                Te presento el detalle de piñatas que tienes asignadas por día. El día de hoy tu objetivo es de <span class="font-black" style="color:#6a0973;"><?= number_format($mi_asig_hoy) ?> piñatas</span>.
                <?php if ($mi_pend_ant > 0): ?>
                    <div class="mt-2 px-3 py-1.5 rounded-lg text-xs font-bold bg-amber-50 border border-amber-200 text-amber-800">
                        <i class="fa-solid fa-circle-info mr-1"></i> Debes revisar con tu coordinador para completar las tareas que ya se han terminado, ya que al parecer tienes <strong><?= number_format($mi_pend_ant) ?> piñatas</strong> asignadas sin marcar como tarea completada.
                    </div>
                <?php else: ?>
                    <span class="inline-flex items-center gap-1 ml-1 px-2 py-0.5 rounded-md text-xs font-bold bg-emerald-100 text-emerald-700">
                        <i class="fa-solid fa-circle-check"></i> Sin tareas pendientes de días anteriores
                    </span>
                <?php endif; ?>
            </p>
            <div class="mt-2.5 flex items-center gap-3">
                <div class="flex-1 h-3 bg-slate-100 rounded-full overflow-hidden">
                    <div class="h-full rounded-full transition-all" style="width:<?= $mi_pct_sem ?>%; background-color:<?= $mi_pct_sem >= 100 ? '#10b981' : '#D90D98' ?>;"></div>
                </div>
                <span class="text-sm font-black text-slate-800 num"><?= $mi_pct_sem ?>%</span>
            </div>
        </div>
        <div class="flex flex-wrap gap-3 shrink-0">
            <div class="px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-center">
                <div class="text-[10px] font-bold uppercase text-slate-400">Ritmo Semanal</div>
                <div class="text-sm font-black <?= $dif_ritmo >= 0 ? 'text-emerald-600' : 'text-amber-600' ?>">
                    <?= $dif_ritmo >= 0 ? '+' . $dif_ritmo . ' pzas arriba' : abs($dif_ritmo) . ' pzas por recuperar' ?>
                </div>
            </div>
            <div class="px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-center">
                <div class="text-[10px] font-bold uppercase text-slate-400">Tu Récord Semanal</div>
                <div class="text-sm font-black text-slate-900 num"><?= number_format($record_semanal) ?> pzas</div>
            </div>
            <a href="index.php?modulo=produccion&vista=detallada"
               class="px-4 py-2.5 rounded-xl text-xs font-bold text-white flex items-center gap-1.5"
               style="background-color:#D90D98;">
                <i class="fa-solid fa-eye"></i> Mostrar avances
            </a>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ═══ LEYENDA DE CRITERIOS ═══ -->
<div class="flex flex-wrap items-center gap-3 mb-4 text-xs font-bold text-slate-600">
    <span class="text-slate-400 uppercase text-[10px] tracking-wider">Criterio:</span>
    <?php foreach ($motivo_cfg as $mc): ?>
        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg" style="background-color:<?= $mc['bg'] ?>; color:<?= $mc['txt'] ?>;">
            <span class="w-2 h-2 rounded-full" style="background-color:<?= $mc['color'] ?>;"></span>
            <?= $mc['label'] ?>
        </span>
    <?php endforeach; ?>
</div>

<!-- ═══ TABLERO SEMANAL POR ARMADOR (FORMATO EXCEL DINÁMICO) ═══ -->
<?php if (empty($armadores)): ?>
    <div class="bg-white p-10 rounded-2xl border border-slate-200 text-center text-slate-500 text-sm">
        No hay armadores activos registrados.
    </div>
<?php else: ?>
<div class="overflow-x-auto pb-2 mb-6">
    <div class="grid gap-4" style="grid-template-columns: repeat(<?= count($armadores) ?>, minmax(310px, 1fr));">
        <?php foreach ($armadores as $arm):
            $uid  = intval($arm['id']);
            $st   = $resumen[$uid];
            $meta = max(1, $st['meta']);
            $pct  = min(999, (int)round(($st['logrado'] / $meta) * 100));
            $pct_bar = min(100, $pct);
            $color_pct = $pct >= 95 ? '#10b981' : ($pct >= 75 ? '#c7990f' : '#D90D98');
        ?>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden flex flex-col">
            <!-- Encabezado del Armador -->
            <div class="p-4 border-b border-slate-200 bg-slate-50">
                <div class="flex items-center justify-between gap-2">
                    <div class="text-lg font-black text-slate-900"><?= htmlspecialchars($arm['nombre']) ?></div>
                    <div class="flex items-center gap-1.5">
                        <span class="px-2.5 py-1 rounded-lg text-xs font-black text-slate-900" style="background-color:#fde047;">
                            Objetivo de la semana: <span id="meta-lbl-<?= $uid ?>"><?= $st['meta'] ?></span> pzas
                        </span>
                        <?php if ($puede_editar): ?>
                        <button type="button"
                                onclick="editarMetaArmador(<?= $uid ?>, '<?= htmlspecialchars(addslashes($arm['nombre'])) ?>', <?= $st['meta'] ?>)"
                                title="Editar objetivo de la semana"
                                class="w-7 h-7 rounded-lg bg-white border border-slate-200 hover:border-pink-400 text-slate-600 hover:text-pink-600 flex items-center justify-center transition">
                            <i class="fa-solid fa-pen text-[11px]"></i>
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
                <!-- Mezcla por criterio -->
                <div class="mt-2.5 flex flex-wrap gap-1.5 text-[11px] font-bold">
                    <span class="px-2 py-0.5 rounded-md" style="background-color:#fce7f3; color:#9d174d;">
                        Ped: <?= $st['motivos']['demanda'] ?>
                    </span>
                    <span class="px-2 py-0.5 rounded-md" style="background-color:#cffafe; color:#155e75;">
                        Stock0·AR: <?= $st['motivos']['stock_cero_rotacion'] ?>
                    </span>
                    <span class="px-2 py-0.5 rounded-md" style="background-color:#f3e8ff; color:#581c87;">
                        Resurt: <?= $st['motivos']['resurtido'] ?>
                    </span>
                </div>
            </div>

            <!-- Bloques diarios Lunes a Viernes -->
            <div class="flex-1 divide-y divide-slate-200">
                <?php foreach ($dias_laborales as $dia):
                    $items_dia = $asig_grid[$uid][$dia['ymd']] ?? [];
                    $total_dia = 0;
                    $comp_dia  = 0;
                    foreach ($items_dia as $it) {
                        $total_dia += intval($it['cantidad']);
                        if ($it['estatus'] === 'Completado') $comp_dia += intval($it['cantidad']);
                    }
                    $es_hoy = ($dia['ymd'] === $hoy_ymd);
                    $motivo_nl = $dias_no_lab[$uid][$dia['ymd']] ?? ($dias_no_lab[0][$dia['ymd']] ?? null);
                    $es_no_lab = ($motivo_nl !== null);
                    $es_finde  = in_array($dia['nombre'], ['Sábado', 'Domingo'], true);
                    $tiene_asig = !empty($items_dia);
                    $dia_dom_id = 'dia-body-' . $uid . '-' . $dia['ymd'];
                    $inicia_abierto = ($es_hoy || !$tiene_asig);
                    $colores_dia = [
                        'Lunes'     => ['bg' => '#e0f2fe', 'txt' => '#0c4a6e'],
                        'Martes'    => ['bg' => '#fce7f3', 'txt' => '#831843'],
                        'Miércoles' => ['bg' => '#ede9fe', 'txt' => '#4c1d95'],
                        'Jueves'    => ['bg' => '#dcfce7', 'txt' => '#14532d'],
                        'Viernes'   => ['bg' => '#ffedd5', 'txt' => '#7c2d12'],
                        'Sábado'    => ['bg' => '#fef3c7', 'txt' => '#92400e'],
                        'Domingo'   => ['bg' => '#ffe4e6', 'txt' => '#881337'],
                    ];
                    $cd = $colores_dia[$dia['nombre']] ?? ['bg' => '#e0f2fe', 'txt' => '#0c4a6e'];
                ?>
                <div>
                    <!-- Banda de día estilo Excel -->
                    <div <?php if ($tiene_asig): ?>onclick="toggleDiaAcordeon('<?= $dia_dom_id ?>')"<?php endif; ?> class="px-4 py-1.5 flex items-center justify-between text-xs font-black <?= $tiene_asig ? 'cursor-pointer select-none' : '' ?>"
                         style="background-color:<?= $es_no_lab ? '#f1f5f9' : $cd['bg'] ?>; color:<?= $es_no_lab ? '#64748b' : $cd['txt'] ?>; <?= $es_hoy && !$es_no_lab ? 'box-shadow: inset 4px 0 0 #09cddb;' : '' ?>">
                        <span class="flex items-center gap-1.5"><?php if ($tiene_asig): ?><i id="ico-<?= $dia_dom_id ?>" class="fa-solid fa-chevron-down text-[10px] transition-transform <?= $inicia_abierto ? '' : '-rotate-90' ?>"></i><?php endif; ?><?= $dia['nombre'] ?> <span class="font-semibold opacity-80">(<?= date('d/m', strtotime($dia['ymd'])) ?>)</span><?php if ($es_hoy && !$es_no_lab): ?> <span class="ml-1 px-1.5 py-0.5 rounded text-[9px] font-black uppercase text-white" style="background-color:#09cddb;">Hoy</span><?php endif; ?><?php if ($es_finde && !$es_no_lab): ?> <span class="ml-1 px-1.5 py-0.5 rounded text-[9px] font-black uppercase" style="background-color:#fde68a; color:#92400e;">Extra</span><?php endif; ?></span>
                        <div class="flex items-center gap-2">
                            <span class="num"><?= $total_dia ?> pzas</span>
                            <?php if ($puede_editar): ?>
                            <button type="button"
                                    onclick="event.stopPropagation(); toggleDiaNoLaborado(<?= $uid ?>, '<?= $dia['ymd'] ?>', '<?= htmlspecialchars(addslashes($arm['nombre'])) ?>', <?= $es_no_lab ? 'true' : 'false' ?>)"
                                    title="<?= $es_no_lab ? 'Reactivar día laborable' : 'Marcar como día no laborado' ?>"
                                    class="w-5 h-5 rounded flex items-center justify-center text-[10px] transition <?= $es_no_lab ? 'bg-slate-300 text-slate-700 hover:bg-emerald-500 hover:text-white' : 'bg-white/60 text-slate-600 hover:bg-slate-700 hover:text-white' ?>">
                                <i class="fa-solid <?= $es_no_lab ? 'fa-rotate-left' : 'fa-ban' ?>"></i>
                            </button>
                            <?php endif; ?>
                            <?php if ($puede_editar && !$es_no_lab && $dia['ymd'] >= $hoy_ymd): ?>
                            <button type="button"
                                    onclick="event.stopPropagation(); abrirModalPlan(<?= $uid ?>, '<?= $dia['ymd'] ?>', '', '', 'demanda')"
                                    title="Asignar en <?= $dia['nombre'] ?>"
                                    class="w-5 h-5 rounded flex items-center justify-center text-[11px] font-black text-white shadow-sm hover:opacity-90 transition" style="background-color:#D90D98;">
                                +
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($es_no_lab && empty($items_dia)): ?>
                        <div class="px-4 py-2 text-[11px] font-bold text-slate-500 bg-slate-50/70 flex items-center gap-1.5"><i class="fa-solid fa-calendar-xmark text-slate-400"></i> No laborado · <?= htmlspecialchars($motivo_nl) ?></div>
                    <?php elseif (empty($items_dia)): ?>
                        <div class="px-4 py-2 text-[11px] italic <?= $es_finde ? 'text-amber-700/70 bg-amber-50/40' : 'text-slate-400' ?>"><?= $es_finde ? 'Fin de semana (solo tiempo extra)' : 'Sin asignación' ?></div>
                    <?php else: ?>
                        <div id="<?= $dia_dom_id ?>" data-dia-plegable="1" class="<?= $inicia_abierto ? '' : 'hidden' ?>"><table class="w-full text-xs">
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($items_dia as $it):
                                    $m_key = $it['motivo_asignacion'] ?: 'resurtido';
                                    $mc    = $motivo_cfg[$m_key] ?? $motivo_cfg['resurtido'];
                                    $done  = ($it['estatus'] === 'Completado');
                                ?>
                                <tr class="<?= $done ? 'bg-emerald-50/50' : '' ?>">
                                    <td class="pl-4 pr-2 py-1.5 font-semibold text-slate-800">
                                        <span class="inline-block w-2 h-2 rounded-full mr-1.5" style="background-color:<?= $mc['color'] ?>;" title="<?= $mc['label'] ?>"></span>
                                        <span class="<?= $done ? 'line-through text-slate-400' : '' ?>"><?= htmlspecialchars($it['producto_nombre']) ?></span>
                                        <?php if ($done): ?>
                                            <i class="fa-solid fa-circle-check text-emerald-500 ml-1 text-[10px]"></i>
                                        <?php endif; ?>
                                    </td>
                                    <td class="pr-3 py-1.5 text-right whitespace-nowrap">
                                        <span class="font-black num <?= $done ? 'text-emerald-600' : 'text-slate-900' ?> mr-1.5"><?= intval($it['cantidad']) ?></span>
                                        <?php if ($puede_editar && !$done): ?>
                                            <button type="button"
                                                    onclick="completarTareaPlan(<?= intval($it['id']) ?>, '<?= htmlspecialchars(addslashes($it['producto_nombre'])) ?>')"
                                                    title="Completar tarea"
                                                    class="inline-flex items-center justify-center w-6 h-6 rounded-md bg-emerald-500 hover:bg-emerald-600 text-white text-[10px] transition align-middle">
                                                <i class="fa-solid fa-check"></i>
                                            </button>
                                            <button type="button"
                                                    onclick="abrirModalEditarPlan(<?= intval($it['id']) ?>, <?= $uid ?>, '<?= $dia['ymd'] ?>', <?= intval($it['producto_id']) ?>, <?= intval($it['cantidad']) ?>, '<?= htmlspecialchars($m_key) ?>', '<?= htmlspecialchars($it['prioridad'] ?? 'Normal') ?>')"
                                                    title="Editar asignación"
                                                    class="inline-flex items-center justify-center w-6 h-6 rounded-md bg-blue-50 hover:bg-blue-500 text-blue-600 hover:text-white text-[10px] transition align-middle">
                                                <i class="fa-solid fa-pen"></i>
                                            </button>
                                            <button type="button"
                                                    onclick="abrirModalElimPlan(<?= intval($it['id']) ?>, '<?= htmlspecialchars(addslashes($it['producto_nombre'])) ?>', <?= intval($it['cantidad']) ?>, '<?= htmlspecialchars(addslashes($arm['nombre'])) ?>')"
                                                    title="Eliminar asignación"
                                                    class="inline-flex items-center justify-center w-6 h-6 rounded-md bg-red-50 hover:bg-red-500 text-red-600 hover:text-white text-[10px] transition align-middle">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($es_armador): ?>
                                            <?php if ($done): ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-100 text-emerald-700 align-middle">Completada</span>
                                            <?php else:
                                                $dias_ret = (int)floor((strtotime($hoy_ymd) - strtotime($dia['ymd'])) / 86400);
                                            ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-100 text-amber-800 align-middle">En proceso</span>
                                                <?php if ($dias_ret > 0): ?>
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-red-100 text-red-700 align-middle"><?= $dias_ret ?>d retraso</span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr class="bg-slate-50 font-black text-[11px] text-slate-700 border-t border-slate-200">
                                    <td class="pl-4 py-1">Total <?= $dia['nombre'] ?> <?php if ($comp_dia > 0): ?><span class="text-emerald-600 font-bold">(<?= $comp_dia ?> listo)</span><?php endif; ?></td>
                                    <td class="pr-4 py-1 text-right num"><?= $total_dia ?></td>
                                </tr>
                            </tfoot>
                        </table></div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Cierre semanal estilo Excel -->
            <div class="p-4 bg-slate-50 border-t-2 border-slate-200 space-y-1.5 text-xs">
                <div class="flex justify-between font-bold text-slate-700">
                    <span>Total de Producción de la Semana</span>
                    <span class="font-black text-slate-900 num"><?= number_format($st['asignado']) ?></span>
                </div>
                <div class="flex justify-between font-bold text-slate-700">
                    <span>Logrado</span>
                    <span class="font-black text-emerald-600 num"><?= number_format($st['logrado']) ?></span>
                </div>
                <div class="flex justify-between font-bold text-slate-700">
                    <span>% de Avance (vs Objetivo <?= $st['meta'] ?>)</span>
                    <span class="font-black num" style="color:<?= $color_pct ?>;"><?= $pct ?>%</span>
                </div>
                <div class="w-full h-2 bg-slate-200 rounded-full overflow-hidden mt-1.5">
                    <div class="h-full rounded-full" style="width:<?= $pct_bar ?>%; background-color:<?= $color_pct ?>;"></div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($puede_editar): ?>
<!-- ═══ MOTOR DE SUGERENCIA INTELIGENTE (DEMANDA + ROTACIÓN 90 DÍAS) ═══ -->
<div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
    <div class="mb-4 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div>
            <h3 class="text-base font-black text-slate-900">Sugerencias de Producción (Demanda y Rotación 90 días)</h3>
            <p class="text-xs text-slate-500">Asigna en 1 clic priorizando pedidos reales y modelos con buena rotación para evitar stock estancado</p>
        </div>
        <?php
            $qs_base = $_GET;
            $url_mercado = function($m) use ($qs_base) {
                $qs = $qs_base;
                $qs['sug_mercado'] = $m;
                return 'index.php?' . htmlspecialchars(http_build_query($qs));
            };
        ?>
        <div class="inline-flex items-center gap-1.5 bg-slate-100 p-1 rounded-xl shrink-0">
            <a href="<?= $url_mercado('local') ?>"
               class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $sug_mercado === 'local' ? 'text-white shadow-sm' : 'text-slate-600 hover:bg-white' ?>"
               <?= $sug_mercado === 'local' ? 'style="background-color:#6a0973;"' : '' ?>>
                Solo Local
            </a>
            <a href="<?= $url_mercado('todos') ?>"
               class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $sug_mercado === 'todos' ? 'text-white shadow-sm' : 'text-slate-600 hover:bg-white' ?>"
               <?= $sug_mercado === 'todos' ? 'style="background-color:#D90D98;"' : '' ?>>
                Todo (Local + Foráneo)
            </a>
            <a href="<?= $url_mercado('foraneo') ?>"
               class="px-3 py-1.5 rounded-lg text-xs font-bold transition <?= $sug_mercado === 'foraneo' ? 'text-white shadow-sm' : 'text-slate-600 hover:bg-white' ?>"
               <?= $sug_mercado === 'foraneo' ? 'style="background-color:#09cddb;"' : '' ?>>
                Solo Foráneo
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <!-- Columna 1: Por Demanda -->
        <div class="border border-slate-200 rounded-xl overflow-hidden">
            <div class="px-3.5 py-2.5 text-xs font-black text-white flex justify-between items-center" style="background-color:#D90D98; padding: 10px 16px; display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                    <span>1. Por Demanda (Pedidos)</span>
                    <span style="background: rgba(255,255,255,0.22); color: #ffffff; padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 800; white-space: nowrap;"><?= count($sug_demanda) ?></span>
            </div>
            <div class="divide-y divide-slate-100 max-h-72 overflow-y-auto">
                <?php if (empty($sug_demanda)): ?>
                    <div class="p-4 text-xs text-slate-400 text-center">Sin faltantes en pedidos activos.</div>
                <?php else: foreach ($sug_demanda as $s): ?>
                    <div class="px-3.5 py-2 flex items-center justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <div class="font-bold text-slate-800 truncate"><?= htmlspecialchars($s['nombre']) ?></div>
                            <div class="text-[11px] text-slate-400"><span class="font-semibold <?= intval($s['stock']) === 0 ? 'text-rose-600' : 'text-slate-600' ?>">Stock: <?= intval($s['stock']) ?></span> · <span class="font-bold" style="color:#6a0973;">Ped: <?= intval($s['demanda']) ?></span><?php if ($sug_mercado === 'todos'): ?> (Loc: <?= intval($s['dem_local']) ?> / For: <?= intval($s['dem_foraneo']) ?>)<?php endif; ?> · <?php if (intval($s['en_prod']) > 0): ?><span class="px-1.5 py-0.5 rounded font-black" style="background:#fce7f3;color:#D90D98;">Prod: <?= intval($s['en_prod']) ?></span><?php else: ?><span class="text-slate-400">Prod: 0</span><?php endif; ?></div>
                        </div>
                        <button type="button"
                                onclick="abrirModalPlan('', '<?= $hoy_ymd >= $semana_inicio && $hoy_ymd <= $semana_dom ? $hoy_ymd : $semana_inicio ?>', <?= intval($s['id']) ?>, <?= intval($s['sugerido']) ?>, 'demanda')"
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-white shrink-0"
                                style="background-color:#D90D98;">
                            +<?= intval($s['sugerido']) ?>
                        </button>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>

        <!-- Columna 2: Stock 0 + Alta Rotación -->
        <div class="border border-slate-200 rounded-xl overflow-hidden">
            <div class="px-3.5 py-2.5 text-xs font-black text-white flex justify-between items-center" style="background-color:#09cddb; padding: 10px 16px; display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                    <span>2. Stock 0 · Alta Rotación</span>
                    <span style="background: rgba(255,255,255,0.22); color: #ffffff; padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 800; white-space: nowrap;"><?= count($sug_stock0) ?></span>
            </div>
            <div class="divide-y divide-slate-100 max-h-72 overflow-y-auto">
                <?php if (empty($sug_stock0)): ?>
                    <div class="p-4 text-xs text-slate-400 text-center">Sin modelos agotados de alta rotación.</div>
                <?php else: foreach ($sug_stock0 as $s):
                    $sug_c = max(5, min(15, (int)ceil(intval($s['vendido_90d']) / 6)));
                ?>
                    <div class="px-3.5 py-2 flex items-center justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <div class="font-bold text-slate-800 truncate"><?= htmlspecialchars($s['nombre']) ?></div>
                            <div class="text-[11px] text-slate-400"><span class="font-bold" style="color:#0e7490;">Vendidos <span class="font-bold" style="color:#0e7490;">90d: <?= intval($s['vendido_90d']) ?></span> · <?php if (intval($s['en_prod']) > 0): ?><span class="px-1.5 py-0.5 rounded font-black" style="background:#fce7f3;color:#D90D98;">Prod: <?= intval($s['en_prod']) ?></span><?php else: ?><span class="text-slate-400">Prod: 0</span><?php endif; ?></div>
                        </div>
                        <button type="button"
                                onclick="abrirModalPlan('', '<?= $hoy_ymd >= $semana_inicio && $hoy_ymd <= $semana_dom ? $hoy_ymd : $semana_inicio ?>', <?= intval($s['id']) ?>, <?= $sug_c ?>, 'stock_cero_rotacion')"
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-white shrink-0"
                                style="background-color:#09cddb;">
                            +<?= $sug_c ?>
                        </button>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>

        <!-- Columna 3: Resurtido General -->
        <div class="border border-slate-200 rounded-xl overflow-hidden">
            <div class="px-3.5 py-2.5 text-xs font-black text-white flex justify-between items-center" style="background-color:#6a0973; padding: 10px 16px; display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                    <span>3. Resurtido (Stock 1–2)</span>
                    <span style="background: rgba(255,255,255,0.22); color: #ffffff; padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 800; white-space: nowrap;"><?= count($sug_resurtido) ?></span>
            </div>
            <div class="divide-y divide-slate-100 max-h-72 overflow-y-auto">
                <?php if (empty($sug_resurtido)): ?>
                    <div class="p-4 text-xs text-slate-400 text-center">Sin modelos en resurtido bajo.</div>
                <?php else: foreach ($sug_resurtido as $s): ?>
                    <div class="px-3.5 py-2 flex items-center justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <div class="font-bold text-slate-800 truncate"><?= htmlspecialchars($s['nombre']) ?></div>
                            <div class="text-[11px] text-slate-400"><span class="font-semibold <?= intval($s['stock']) === 0 ? 'text-rose-600' : 'text-slate-600' ?>">Stock: <?= intval($s['stock']) ?></span> · <span class="font-bold" style="color:#0e7490;">90d: <?= intval($s['vendido_90d']) ?></span>· <?php if (intval($s['en_prod']) > 0): ?><span class="px-1.5 py-0.5 rounded font-black" style="background:#fce7f3;color:#D90D98;">Prod: <?= intval($s['en_prod']) ?></span><?php else: ?><span class="text-slate-400">Prod: 0</span><?php endif; ?></div>
                        </div>
                        <button type="button"
                                onclick="abrirModalPlan('', '<?= $hoy_ymd >= $semana_inicio && $hoy_ymd <= $semana_dom ? $hoy_ymd : $semana_inicio ?>', <?= intval($s['id']) ?>, 5, 'resurtido')"
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-white shrink-0"
                                style="background-color:#6a0973;">
                            +5
                        </button>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ═══ MODAL RÁPIDO DE ASIGNACIÓN SEMANAL ═══ -->
<div id="modal-plan-asig" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalPlan()"></div>
    <div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md pointer-events-auto overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
                <h3 id="plan-modal-titulo" class="font-black text-slate-900 text-base">Asignar al Plan Semanal</h3>
                <button type="button" onclick="cerrarModalPlan()" class="w-8 h-8 rounded-lg bg-slate-100 text-slate-600 hover:bg-red-100 hover:text-red-600">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <form method="POST" action="guardar_produccion.php" class="p-5 space-y-3.5 text-sm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="accion" id="plan-accion" value="crear">
                <input type="hidden" name="id" id="plan-id" value="">

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Armador *</label>
                    <select name="usuario_id" id="plan-armador" required class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white">
                        <option value="">-- Selecciona armador --</option>
                        <?php foreach ($armadores as $arm): ?>
                            <option value="<?= intval($arm['id']) ?>"><?= htmlspecialchars($arm['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Modelo *</label>
                    <select name="producto_id" id="plan-producto" required class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white">
                        <option value="">-- Selecciona modelo --</option>
                        <?php foreach ($productos_cat as $pc): ?>
                            <option value="<?= intval($pc['id']) ?>"><?= htmlspecialchars($pc['nombre']) ?> (stock: <?= intval($pc['cantidad_disponible']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Cantidad *</label>
                        <input type="number" name="cantidad" id="plan-cantidad" min="1" required placeholder="Ej. 10" class="w-full border border-slate-200 rounded-xl px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Fecha *</label>
                        <input type="date" name="fecha_asignacion" id="plan-fecha" min="<?= $hoy_ymd ?>" required class="w-full border border-slate-200 rounded-xl px-3 py-2">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Criterio de asignación *</label>
                    <select name="motivo_asignacion" id="plan-motivo" required class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white">
                        <option value="demanda">Por Demanda (Pedidos)</option>
                        <option value="stock_cero_rotacion">Stock 0 · Buena Rotación</option>
                        <option value="resurtido">Resurtido General</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Prioridad *</label>
                    <select name="prioridad" id="plan-prioridad" class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white">
                        <option value="Normal">Normal</option>
                        <option value="Urgente">Urgente</option>
                    </select>
                </div>

                <div class="flex gap-2 pt-2">
                    <button type="button" onclick="cerrarModalPlan()" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600">Cancelar</button>
                    <button type="submit" class="flex-1 py-2 rounded-xl text-xs font-bold text-white" style="background-color:#D90D98;">Guardar asignación</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ═══ MODAL ELIMINAR ASIGNACIÓN (AUDITORÍA) ═══ -->
<div id="modal-plan-elim" class="hidden fixed inset-0 z-50">
    <div class="absolute inset-0 bg-slate-900/50" onclick="cerrarModalElimPlan()"></div>
    <div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md pointer-events-auto overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
                <h3 class="font-black text-slate-900 text-base"><i class="fa-solid fa-trash text-red-600 mr-1.5"></i>Eliminar asignación</h3>
                <button type="button" onclick="cerrarModalElimPlan()" class="w-8 h-8 rounded-lg bg-slate-100 text-slate-600 hover:bg-red-100 hover:text-red-600">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <form method="POST" action="guardar_produccion.php" class="p-5 space-y-3.5 text-xs">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="accion" value="eliminar">
                <input type="hidden" name="id" id="plan-elim-id" value="">
                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 space-y-1">
                    <div><strong class="text-slate-500">Modelo:</strong> <span id="plan-elim-prod" class="font-bold text-slate-800">—</span></div>
                    <div><strong class="text-slate-500">Cantidad:</strong> <span id="plan-elim-cant" class="font-bold text-slate-800">—</span> piezas</div>
                    <div><strong class="text-slate-500">Armador:</strong> <span id="plan-elim-arm" class="font-bold text-slate-800">—</span></div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1.5">Motivo de eliminación *</label>
                    <select name="motivo_eliminacion" required class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-white">
                        <option value="Cancelación de asignación">Cancelación de asignación</option>
                        <option value="Cambio en la producción">Cambio en la producción</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nota (opcional)</label>
                    <textarea name="nota_eliminacion" rows="2" maxlength="500" placeholder="Agrega contexto si es necesario..." class="w-full border border-slate-200 rounded-xl px-3 py-2"></textarea>
                </div>
                <div class="flex gap-2 pt-1">
                    <button type="button" onclick="cerrarModalElimPlan()" class="px-4 py-2 rounded-xl border border-slate-200 font-bold text-slate-600">Cancelar</button>
                    <button type="submit" class="flex-1 py-2 rounded-xl font-bold text-white bg-red-600 hover:bg-red-700">Eliminar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function abrirModalPlan(uid, fecha, prodId, cant, motivo) {
    document.getElementById('plan-modal-titulo').textContent = 'Asignar al Plan Semanal';
    document.getElementById('plan-accion').value    = 'crear';
    document.getElementById('plan-id').value        = '';
    document.getElementById('plan-armador').value   = uid || '';
    document.getElementById('plan-fecha').value     = fecha || '<?= $hoy_ymd ?>';
    document.getElementById('plan-producto').value  = prodId || '';
    document.getElementById('plan-cantidad').value  = cant || '';
    document.getElementById('plan-motivo').value    = motivo || 'demanda';
    document.getElementById('plan-prioridad').value = 'Normal';
    document.getElementById('modal-plan-asig').classList.remove('hidden');
}
function abrirModalEditarPlan(id, uid, fecha, prodId, cant, motivo, prio) {
    document.getElementById('plan-modal-titulo').textContent = 'Editar asignación';
    document.getElementById('plan-accion').value    = 'editar';
    document.getElementById('plan-id').value        = id;
    document.getElementById('plan-armador').value   = uid;
    document.getElementById('plan-fecha').value     = fecha;
    document.getElementById('plan-producto').value  = prodId;
    document.getElementById('plan-cantidad').value  = cant;
    document.getElementById('plan-motivo').value    = motivo || 'resurtido';
    document.getElementById('plan-prioridad').value = prio || 'Normal';
    document.getElementById('modal-plan-asig').classList.remove('hidden');
}
function abrirModalElimPlan(id, prod, cant, arm) {
    document.getElementById('plan-elim-id').value = id;
    document.getElementById('plan-elim-prod').textContent = prod;
    document.getElementById('plan-elim-cant').textContent = cant;
    document.getElementById('plan-elim-arm').textContent  = arm;
    document.getElementById('modal-plan-elim').classList.remove('hidden');
}
function cerrarModalElimPlan() {
    document.getElementById('modal-plan-elim').classList.add('hidden');
}
function completarTareaPlan(id, nombre) {
    if (!confirm('¿Marcar como completada la tarea de ' + nombre + '? (Se sumará al stock)')) return;
    const fd = new FormData();
    fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
    fd.append('accion', 'completar');
    fd.append('id', id);
    fetch('produccion_acciones.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.ok || d.success) {
                location.reload();
            } else {
                alert(d.error || d.msg || 'No se pudo completar la tarea');
            }
        })
        .catch(() => alert('Error de conexión'));
}
function cerrarModalPlan() {
    document.getElementById('modal-plan-asig').classList.add('hidden');
}
function editarMetaArmador(uid, nombre, actual) {
    const nueva = prompt('Objetivo de la semana (piezas) para ' + nombre + ' (recomendado 200–250):', actual);
    if (nueva === null) return;
    const num = parseInt(nueva, 10);
    if (isNaN(num) || num < 20 || num > 500) {
        alert('Ingresa un número válido entre 20 y 500.');
        return;
    }
    const fd = new FormData();
    fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
    fd.append('usuario_id', uid);
    fd.append('semana_inicio', '<?= $semana_inicio ?>');
    fd.append('meta_piezas', num);
    fetch('produccion_meta_ajax.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                location.reload();
            } else {
                alert(d.msg || 'No se pudo actualizar la meta');
            }
        })
        .catch(() => alert('Error de conexión'));
}
function toggleDiaNoLaborado(uid, fecha, nombre, yaMarcado) {
    const fd = new FormData();
    fd.append('csrf_token', '<?= htmlspecialchars($csrf_token) ?>');
    fd.append('usuario_id', uid);
    fd.append('fecha', fecha);
    if (yaMarcado) {
        if (!confirm('¿Reactivar el día ' + fecha + ' para ' + nombre + ' como día laborable?')) return;
        fd.append('accion', 'quitar');
    } else {
        const motivo = prompt('Motivo por el que no se laboró el ' + fecha + ' (' + nombre + ') — ej. Descanso, Falta, Festivo, Permiso:', 'Descanso');
        if (motivo === null) return;
        fd.append('accion', 'marcar');
        fd.append('motivo', motivo.trim() || 'No laborado');
    }
    fetch('produccion_dia_ajax.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => { if (d.ok) location.reload(); else alert(d.msg || 'No se pudo guardar'); })
        .catch(() => alert('Error de conexión'));
}
function toggleDiaAcordeon(id) {
    const el  = document.getElementById(id);
    const ico = document.getElementById('ico-' + id);
    if (!el) return;
    const oculto = el.classList.toggle('hidden');
    if (ico) ico.classList.toggle('-rotate-90', oculto);
}
let todosDiasAbiertos = false;
function toggleTodosDiasPlan() {
    todosDiasAbiertos = !todosDiasAbiertos;
    document.querySelectorAll('[data-dia-plegable="1"]').forEach(el => {
        el.classList.toggle('hidden', !todosDiasAbiertos);
        const ico = document.getElementById('ico-' + el.id);
        if (ico) ico.classList.toggle('-rotate-90', !todosDiasAbiertos);
    });
    const btn = document.getElementById('btn-toggle-todos-dias');
    if (btn) btn.innerHTML = todosDiasAbiertos
        ? '<i class="fa-solid fa-up-down mr-1"></i> Contraer días'
        : '<i class="fa-solid fa-up-down mr-1"></i> Expandir días';
}
</script>
<?php endif; ?>

<script>
if (typeof toggleDiaAcordeon === 'undefined') {
    function toggleDiaAcordeon(id){ const el=document.getElementById(id), ico=document.getElementById('ico-'+id); if(!el) return; const h=el.classList.toggle('hidden'); if(ico) ico.classList.toggle('-rotate-90', h); }
    let todosDiasAbiertos=false;
    function toggleTodosDiasPlan(){ todosDiasAbiertos=!todosDiasAbiertos; document.querySelectorAll('[data-dia-plegable="1"]').forEach(el=>{ el.classList.toggle('hidden', !todosDiasAbiertos); const ico=document.getElementById('ico-'+el.id); if(ico) ico.classList.toggle('-rotate-90', !todosDiasAbiertos); }); const btn=document.getElementById('btn-toggle-todos-dias'); if(btn) btn.innerHTML=todosDiasAbiertos?'<i class="fa-solid fa-up-down mr-1"></i> Contraer días':'<i class="fa-solid fa-up-down mr-1"></i> Expandir días'; }
}
</script>
