<?php
if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/includes/session_init.php';
}
if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true) {
    header('Location: login.php');
    exit;
}

$rol_usuario = $_SESSION['admin_rol'] ?? $_SESSION['rol'] ?? '';
if (!in_array($rol_usuario, ['superadmin', 'admin'], true)) {
    http_response_code(403);
    exit('Sin permiso para ver este reporte.');
}

require_once __DIR__ . '/../conexion.php';

// ── 1. Rango de semana (Lunes a Domingo) ──
$semana_param = trim($_GET['semana'] ?? '');
$ts_base = preg_match('/^\d{4}-\d{2}-\d{2}$/', $semana_param) ? strtotime($semana_param) : strtotime('today');
$dia_num = intval(date('N', $ts_base));
$ts_lunes = strtotime('-' . ($dia_num - 1) . ' days', $ts_base);
$semana_inicio = date('Y-m-d', $ts_lunes);
$semana_dom    = date('Y-m-d', strtotime('+6 days', $ts_lunes));

$meses_es = [1=>'Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
$titulo_semana = 'Semana del ' . date('d', $ts_lunes) . ' ' . $meses_es[intval(date('n', $ts_lunes))]
               . ' al ' . date('d', strtotime($semana_dom)) . ' ' . $meses_es[intval(date('n', strtotime($semana_dom)))]
               . ' ' . date('Y', strtotime($semana_dom));

$dias_semana = [
    ['ymd' => date('Y-m-d', $ts_lunes),                      'nombre' => 'Lunes'],
    ['ymd' => date('Y-m-d', strtotime('+1 day', $ts_lunes)), 'nombre' => 'Martes'],
    ['ymd' => date('Y-m-d', strtotime('+2 days', $ts_lunes)),'nombre' => 'Miércoles'],
    ['ymd' => date('Y-m-d', strtotime('+3 days', $ts_lunes)),'nombre' => 'Jueves'],
    ['ymd' => date('Y-m-d', strtotime('+4 days', $ts_lunes)),'nombre' => 'Viernes'],
    ['ymd' => date('Y-m-d', strtotime('+5 days', $ts_lunes)),'nombre' => 'Sábado'],
    ['ymd' => date('Y-m-d', strtotime('+6 days', $ts_lunes)),'nombre' => 'Domingo'],
];

// ── 2. Armadores activos ──
$armadores = [];
$r_arm = $conexion->query("SELECT id, nombre FROM usuarios WHERE rol = 'armador' AND activo = 1 AND deleted_at IS NULL ORDER BY nombre ASC");
if ($r_arm) while ($row = $r_arm->fetch_assoc()) $armadores[] = $row;

// ── 3. Metas semanales ──
$metas = [];
$stmt = $conexion->prepare("SELECT usuario_id, meta_piezas FROM produccion_metas_semanales WHERE semana_inicio = ?");
$stmt->bind_param('s', $semana_inicio);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $metas[intval($row['usuario_id'])] = intval($row['meta_piezas']);

// ── 4. Días no laborados ──
$no_lab = [];
$stmt = $conexion->prepare("SELECT usuario_id, fecha, motivo FROM produccion_dias_no_laborados WHERE fecha BETWEEN ? AND ?");
if ($stmt) {
    $stmt->bind_param('ss', $semana_inicio, $semana_dom);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) $no_lab[intval($row['usuario_id'])][$row['fecha']] = $row['motivo'];
}

// ── 5. Asignaciones de la semana ──
$grid = [];
$totales = [];
foreach ($armadores as $a) {
    $uid = intval($a['id']);
    $totales[$uid] = [
        'meta'     => $metas[$uid] ?? 200,
        'asignado' => 0,
        'logrado'  => 0,
    ];
}

$stmt = $conexion->prepare("
    SELECT pa.usuario_id, pa.cantidad, pa.estatus, DATE(pa.fecha_asignacion) AS dia, p.nombre AS modelo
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
    if (!isset($totales[$uid])) continue;
    $cant = intval($row['cantidad']);
    $grid[$uid][$row['dia']][] = $row;
    $totales[$uid]['asignado'] += $cant;
    if ($row['estatus'] === 'Completado') $totales[$uid]['logrado'] += $cant;
}

// ── Totales globales del taller ──
$taller_meta = 0; $taller_asig = 0; $taller_logr = 0;
foreach ($totales as $t) {
    $taller_meta += $t['meta'];
    $taller_asig += $t['asignado'];
    $taller_logr += $t['logrado'];
}
$taller_pct = $taller_meta > 0 ? round(($taller_logr / $taller_meta) * 100) : 0;

// ── Exportar como Excel (.xls) si se solicita ──
$es_excel = (($_GET['formato'] ?? '') === 'excel');
if ($es_excel) {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="Reporte_Produccion_' . $semana_inicio . '.xls"');
    echo "\xEF\xBB\xBF";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Reporte de Producción — <?= htmlspecialchars($titulo_semana) ?></title>
<style>
    * { box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Arial, sans-serif; }
    body { margin: 0; padding: 24px; background: #ffffff; color: #1e293b; font-size: 12px; }
    .hoja { max-width: 1120px; margin: 0 auto; }

    /* Barra de acciones (solo pantalla) */
    .toolbar { display: flex; justify-content: flex-end; gap: 8px; margin-bottom: 18px; }
    .btn { display: inline-block; padding: 8px 16px; border-radius: 8px; font-weight: 700; font-size: 12px; text-decoration: none; cursor: pointer; border: none; }
    .btn-fiusha { background: #D90D98; color: #ffffff; }
    .btn-morado { background: #6a0973; color: #ffffff; }
    .btn-gris   { background: #f1f5f9; color: #334155; }

    /* Encabezado corporativo ligero */
    .doc-header { display: flex; justify-content: space-between; align-items: center; padding-bottom: 14px; border-bottom: 3px solid #D90D98; margin-bottom: 16px; }
    .doc-brand { display: flex; align-items: center; gap: 12px; }
    .doc-brand img { height: 48px; width: auto; }
    .doc-brand-title { font-size: 18px; font-weight: 900; color: #6a0973; line-height: 1.1; }
    .doc-brand-sub { font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: .5px; }
    .doc-meta { text-align: right; }
    .doc-meta-sem { font-size: 15px; font-weight: 900; color: #0f172a; }
    .doc-meta-fecha { font-size: 11px; color: #64748b; margin-top: 2px; }

    /* Resumen global en 4 tarjetas */
    .kpi-grid { display: table; width: 100%; table-layout: fixed; border-spacing: 10px 0; margin: 0 -10px 18px -10px; }
    .kpi-card { display: table-cell; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 10px 14px; }
    .kpi-lbl { font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .5px; color: #64748b; }
    .kpi-val { font-size: 18px; font-weight: 900; color: #0f172a; margin-top: 2px; font-variant-numeric: tabular-nums; }

    /* Tabla limpia sin cuadrícula pesada */
    table.reporte { width: 100%; border-collapse: collapse; table-layout: fixed; }
    table.reporte th, table.reporte td { padding: 6px 10px; vertical-align: middle; border-bottom: 1px solid #e2e8f0; }
    .sep-arm { border-left: 2px solid #cbd5e1; }

    .arm-hdr { background: #ffffff; border-bottom: 2px solid #6a0973 !important; padding: 10px !important; }
    .arm-name { font-size: 15px; font-weight: 900; color: #6a0973; }
    .arm-obj-pill { display: inline-block; background: #fef3c7; color: #92400e; font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 6px; margin-left: 8px; }

    .banda-dia { background: #f8fafc; color: #0f172a; font-weight: 900; font-size: 12px; border-left: 4px solid #6a0973; border-top: 1px solid #cbd5e1; padding: 7px 10px !important; }
    .banda-finde { background: #fffbeb; color: #92400e; font-weight: 900; font-size: 12px; border-left: 4px solid #c7990f; border-top: 1px solid #fde68a; padding: 7px 10px !important; }

    .col-hdr { background: #ffffff; color: #64748b; font-weight: 800; font-size: 10px; text-transform: uppercase; letter-spacing: .4px; border-bottom: 1px solid #cbd5e1 !important; }
    .num { text-align: right; font-variant-numeric: tabular-nums; font-weight: 700; color: #0f172a; }

    /* Píldoras de estatus */
    .pill { display: inline-block; padding: 2px 8px; border-radius: 99px; font-size: 10px; font-weight: 800; }
    .pill-comp { background: #dcfce7; color: #166534; }
    .pill-proc { background: #e0f2fe; color: #075985; }

    .row-sub td { background: #f8fafc; font-weight: 800; color: #334155; border-bottom: 1px solid #cbd5e1; }
    .row-sub-val { color: #6a0973 !important; font-weight: 900 !important; text-align: right; }
    .sin-asig { color: #94a3b8; font-style: italic; text-align: center; font-size: 11px; }

    /* Cierre semanal */
    .cierre-row td { background: #f8fafc; font-weight: 800; color: #334155; }
    .cierre-val { text-align: right; font-weight: 900; font-size: 13px; font-variant-numeric: tabular-nums; }
    .bar-wrap { width: 100%; height: 6px; background: #e2e8f0; border-radius: 99px; overflow: hidden; margin-top: 4px; }
    .bar-fill { height: 100%; border-radius: 99px; }

    /* Pie de documento */
    .doc-footer { margin-top: 24px; padding-top: 12px; border-top: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: flex-end; color: #64748b; font-size: 11px; }
    .firma-linea { width: 220px; border-top: 1px solid #94a3b8; text-align: center; padding-top: 4px; font-weight: 700; color: #475569; }

    @page { size: letter portrait; margin: 6mm 7mm; }
    @media print {
        body { padding: 0; font-size: 9.5px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .no-print { display: none !important; }
        .hoja { max-width: 100%; }
        .doc-header { padding-bottom: 6px; margin-bottom: 8px; border-bottom-width: 2px; }
        .doc-brand img { height: 32px; }
        .doc-brand-title { font-size: 14px; }
        .doc-brand-sub { font-size: 9px; }
        .doc-meta-sem { font-size: 12px; }
        .doc-meta-fecha { font-size: 9px; }
        .kpi-grid { margin: 0 -6px 8px -6px; border-spacing: 6px 0; }
        .kpi-card { padding: 5px 8px; border-radius: 6px; }
        .kpi-lbl { font-size: 8px; }
        .kpi-val { font-size: 13px; margin-top: 1px; }
        table.reporte th, table.reporte td { padding: 2.5px 5px; line-height: 1.15; }
        .arm-hdr { padding: 4px 6px !important; }
        .arm-name { font-size: 11.5px; }
        .arm-obj-pill { font-size: 9px; padding: 1px 5px; }
        .banda-dia, .banda-finde { padding: 3px 6px !important; font-size: 9.5px; }
        .col-hdr { font-size: 8.5px; }
        .pill { padding: 1px 5px; font-size: 8.5px; }
        .cierre-val { font-size: 10.5px; }
        .bar-wrap { height: 4px; margin-top: 2px; }
        .doc-footer { margin-top: 10px; padding-top: 6px; font-size: 9px; }
        .firma-linea { width: 170px; }
        tr { page-break-inside: avoid; }
    }
</style>
</head>
<body>
<div class="hoja">

<?php if (!$es_excel): ?>
<div class="toolbar no-print">
    <button onclick="window.print()" class="btn btn-fiusha">Imprimir / Guardar PDF</button>
    <a href="reporte_produccion_semanal.php?semana=<?= urlencode($semana_inicio) ?>&formato=excel" class="btn btn-morado">Descargar Excel</a>
    <button onclick="window.close()" class="btn btn-gris">Cerrar</button>
</div>
<?php endif; ?>

<!-- Encabezado corporativo -->
<div class="doc-header">
    <div class="doc-brand">
        <?php if (!$es_excel): ?>
            <img src="../img/logo.png" alt="Piñatas Bolita" onerror="this.style.display='none'">
        <?php endif; ?>
        <div>
            <div class="doc-brand-title">PIÑATAS BOLITA</div>
            <div class="doc-brand-sub">Reporte de Producción Semanal</div>
        </div>
    </div>
    <div class="doc-meta">
        <div class="doc-meta-sem"><?= htmlspecialchars($titulo_semana) ?></div>
        <div class="doc-meta-fecha">Emitido el <?= date('d/m/Y \a \l\a\s H:i') ?></div>
    </div>
</div>

<!-- Resumen global -->
<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-lbl">Objetivo de la Semana</div>
        <div class="kpi-val"><?= number_format($taller_meta) ?> pzas</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-lbl">Asignado</div>
        <div class="kpi-val"><?= number_format($taller_asig) ?> pzas</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-lbl">Logrado (Completado)</div>
        <div class="kpi-val" style="color:#047857;"><?= number_format($taller_logr) ?> pzas</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-lbl">Cumplimiento Global</div>
        <div class="kpi-val" style="color:#D90D98;"><?= $taller_pct ?>%</div>
    </div>
</div>

<?php
$num_arm = count($armadores);
$total_cols = max(3, $num_arm * 3);
?>

<table class="reporte">
    <thead>
        <tr>
            <?php foreach ($armadores as $idx => $arm):
                $uid = intval($arm['id']);
                $obj = $totales[$uid]['meta'];
                $sep = $idx > 0 ? ' sep-arm' : '';
            ?>
                <th colspan="3" class="arm-hdr<?= $sep ?>" style="text-align:left;">
                    <span class="arm-name"><?= htmlspecialchars($arm['nombre']) ?></span>
                    <span class="arm-obj-pill">Objetivo: <?= number_format($obj) ?> pzas</span>
                </th>
            <?php endforeach; ?>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($dias_semana as $dia):
            $es_finde = in_array($dia['nombre'], ['Sábado', 'Domingo'], true);
            $max_filas = 0;
            foreach ($armadores as $arm) {
                $uid = intval($arm['id']);
                $cnt = count($grid[$uid][$dia['ymd']] ?? []);
                if ($cnt > $max_filas) $max_filas = $cnt;
            }
            if ($es_finde && $max_filas === 0) continue;
        ?>
            <tr>
                <td colspan="<?= $total_cols ?>" class="<?= $es_finde ? 'banda-finde' : 'banda-dia' ?>">
                    <?= $dia['nombre'] ?> · <?= date('d/m/Y', strtotime($dia['ymd'])) ?><?= $es_finde ? ' (Tiempo Extra)' : '' ?>
                </td>
            </tr>
            <tr>
                <?php foreach ($armadores as $idx => $arm):
                    $sep = $idx > 0 ? ' sep-arm' : '';
                ?>
                    <td class="col-hdr<?= $sep ?>">Modelo</td>
                    <td class="col-hdr" style="width:65px; text-align:right;">Piezas</td>
                    <td class="col-hdr" style="width:95px; text-align:center;">Estatus</td>
                <?php endforeach; ?>
            </tr>

            <?php if ($max_filas === 0): ?>
                <tr>
                    <?php foreach ($armadores as $idx => $arm):
                        $uid = intval($arm['id']);
                        $sep = $idx > 0 ? ' sep-arm' : '';
                        $nl = $no_lab[$uid][$dia['ymd']] ?? ($no_lab[0][$dia['ymd']] ?? null);
                    ?>
                        <td colspan="3" class="sin-asig<?= $sep ?>"><?= $nl ? 'No laborado · ' . htmlspecialchars($nl) : 'Sin asignación' ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php else: ?>
                <?php for ($i = 0; $i < $max_filas; $i++): ?>
                <tr>
                    <?php foreach ($armadores as $idx => $arm):
                        $uid = intval($arm['id']);
                        $sep = $idx > 0 ? ' sep-arm' : '';
                        $item = $grid[$uid][$dia['ymd']][$i] ?? null;
                        if ($item):
                            $comp = ($item['estatus'] === 'Completado');
                    ?>
                            <td class="<?= $sep ?>"><?= htmlspecialchars($item['modelo']) ?></td>
                            <td class="num"><?= intval($item['cantidad']) ?></td>
                            <td style="text-align:center;">
                                <span class="pill <?= $comp ? 'pill-comp' : 'pill-proc' ?>"><?= $comp ? 'Completo' : 'En Proceso' ?></span>
                            </td>
                        <?php else: ?>
                            <td class="<?= $sep ?>">&nbsp;</td>
                            <td>&nbsp;</td>
                            <td>&nbsp;</td>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
                <?php endfor; ?>
            <?php endif; ?>

            <!-- Subtotal del día -->
            <tr class="row-sub">
                <?php foreach ($armadores as $idx => $arm):
                    $uid = intval($arm['id']);
                    $sep = $idx > 0 ? ' sep-arm' : '';
                    $sum_dia = 0;
                    foreach ($grid[$uid][$dia['ymd']] ?? [] as $it) $sum_dia += intval($it['cantidad']);
                ?>
                    <td class="<?= $sep ?>">Total <?= $dia['nombre'] ?></td>
                    <td class="row-sub-val"><?= $sum_dia ?></td>
                    <td>&nbsp;</td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>

        <!-- Cierre Semanal -->
        <tr>
            <td colspan="<?= $total_cols ?>" style="height:10px; border:none; background:#ffffff;"></td>
        </tr>
        <tr class="cierre-row">
            <?php foreach ($armadores as $idx => $arm):
                $uid = intval($arm['id']);
                $sep = $idx > 0 ? ' sep-arm' : '';
            ?>
                <td class="<?= $sep ?>">Total Asignado en la Semana</td>
                <td class="cierre-val" style="color:#0f172a;"><?= number_format($totales[$uid]['asignado']) ?></td>
                <td style="font-size:11px; color:#64748b;">piezas</td>
            <?php endforeach; ?>
        </tr>
        <tr class="cierre-row">
            <?php foreach ($armadores as $idx => $arm):
                $uid = intval($arm['id']);
                $sep = $idx > 0 ? ' sep-arm' : '';
            ?>
                <td class="<?= $sep ?>">Logrado (Completado)</td>
                <td class="cierre-val" style="color:#047857;"><?= number_format($totales[$uid]['logrado']) ?></td>
                <td style="font-size:11px; color:#64748b;">piezas</td>
            <?php endforeach; ?>
        </tr>
        <tr class="cierre-row">
            <?php foreach ($armadores as $idx => $arm):
                $uid = intval($arm['id']);
                $sep = $idx > 0 ? ' sep-arm' : '';
                $obj = max(1, $totales[$uid]['meta']);
                $pct = round(($totales[$uid]['logrado'] / $obj) * 100);
                $pct_bar = min(100, $pct);
                $color_pct = $pct >= 95 ? '#047857' : ($pct >= 75 ? '#c7990f' : '#D90D98');
            ?>
                <td class="<?= $sep ?>" colspan="3">
                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <span>% de Avance (vs Objetivo <?= $totales[$uid]['meta'] ?> pzas)</span>
                        <span style="font-size:14px; font-weight:900; color:<?= $color_pct ?>;"><?= $pct ?>%</span>
                    </div>
                    <?php if (!$es_excel): ?>
                    <div class="bar-wrap">
                        <div class="bar-fill" style="width:<?= $pct_bar ?>%; background:<?= $color_pct ?>;"></div>
                    </div>
                    <?php endif; ?>
                </td>
            <?php endforeach; ?>
        </tr>
    </tbody>
</table>

<?php if (!$es_excel): ?>
<div class="doc-footer">
    <div>Piñatas Bolita · Sistema de Administración · <?= htmlspecialchars($titulo_semana) ?></div>
    <div class="firma-linea">Revisado / Visto Bueno</div>
</div>
<?php endif; ?>

</div>
</body>
</html>
