<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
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
    body { margin: 0; padding: 20px; background: #ffffff; color: #1e293b; font-size: 12px; }
    .toolbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; padding-bottom: 12px; border-bottom: 2px solid #f1f5f9; }
    .btn { display: inline-block; padding: 8px 14px; border-radius: 8px; font-weight: 700; font-size: 12px; text-decoration: none; cursor: pointer; border: none; }
    .btn-fiusha { background: #D90D98; color: #ffffff; }
    .btn-morado { background: #6a0973; color: #ffffff; }
    .btn-gris { background: #f1f5f9; color: #334155; }
    table.reporte { width: 100%; border-collapse: collapse; table-layout: fixed; }
    table.reporte th, table.reporte td { border: 1px solid #cbd5e1; padding: 5px 8px; vertical-align: middle; }
    .hdr-marca { background: #6a0973; color: #ffffff; font-size: 16px; font-weight: 900; text-align: center; padding: 10px !important; }
    .hdr-sub { background: #D90D98; color: #ffffff; font-size: 12px; font-weight: 700; text-align: center; }
    .arm-nombre { background: #f8fafc; color: #6a0973; font-size: 14px; font-weight: 900; text-align: left; }
    .arm-obj { background: #fef3c7; color: #92400e; font-weight: 800; text-align: center; }
    .banda-dia { background: #09cddb; color: #ffffff; font-weight: 900; text-align: center; font-size: 12px; letter-spacing: .3px; }
    .banda-finde { background: #c7990f; color: #ffffff; font-weight: 900; text-align: center; font-size: 12px; }
    .col-hdr { background: #f1f5f9; color: #334155; font-weight: 800; font-size: 11px; text-transform: uppercase; }
    .num { text-align: right; font-variant-numeric: tabular-nums; font-weight: 700; }
    .st-comp { color: #047857; font-weight: 800; text-align: center; background: #ecfdf5; }
    .st-proc { color: #1e3a8a; font-weight: 700; text-align: center; background: #eff6ff; }
    .row-sub { background: #f8fafc; font-weight: 800; color: #0f172a; }
    .row-sub-val { background: #cffafe; color: #155e75; font-weight: 900; text-align: right; }
    .cierre-lbl { background: #f8fafc; font-weight: 800; color: #334155; }
    .cierre-asig { background: #e0f2fe; color: #0c4a6e; font-weight: 900; text-align: right; }
    .cierre-logr { background: #dcfce7; color: #166534; font-weight: 900; text-align: right; }
    .cierre-pct { background: #fce7f3; color: #9d174d; font-weight: 900; text-align: right; }
    .sin-asig { color: #94a3b8; font-style: italic; text-align: center; }
    @media print {
        body { padding: 0; }
        .no-print { display: none !important; }
        @page { size: landscape; margin: 10mm; }
    }
</style>
</head>
<body>

<?php if (!$es_excel): ?>
<div class="toolbar no-print">
    <div>
        <strong style="color:#6a0973; font-size:15px;">Piñatas Bolita</strong>
        <span style="color:#64748b; margin-left:8px;">Reporte Semanal de Producción</span>
    </div>
    <div style="display:flex; gap:8px;">
        <button onclick="window.print()" class="btn btn-fiusha">Imprimir / Guardar PDF</button>
        <a href="reporte_produccion_semanal.php?semana=<?= urlencode($semana_inicio) ?>&formato=excel" class="btn btn-morado">Descargar Excel</a>
        <button onclick="window.close()" class="btn btn-gris">Cerrar</button>
    </div>
</div>
<?php endif; ?>

<?php
$num_arm = count($armadores);
$total_cols = max(3, $num_arm * 3);
?>

<table class="reporte">
    <thead>
        <tr>
            <th colspan="<?= $total_cols ?>" class="hdr-marca">PIÑATAS BOLITA — REPORTE DE PRODUCCIÓN SEMANAL</th>
        </tr>
        <tr>
            <th colspan="<?= $total_cols ?>" class="hdr-sub"><?= htmlspecialchars($titulo_semana) ?> · Emitido: <?= date('d/m/Y H:i') ?></th>
        </tr>
        <tr>
            <?php foreach ($armadores as $arm):
                $uid = intval($arm['id']);
                $obj = $totales[$uid]['meta'];
            ?>
                <th colspan="2" class="arm-nombre">Armador: <?= htmlspecialchars($arm['nombre']) ?></th>
                <th class="arm-obj">Objetivo: <?= number_format($obj) ?> pzas</th>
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
            // Omitir sábado y domingo en el reporte impreso si nadie tiene asignaciones ese día
            if ($es_finde && $max_filas === 0) continue;
        ?>
            <tr>
                <td colspan="<?= $total_cols ?>" class="<?= $es_finde ? 'banda-finde' : 'banda-dia' ?>">
                    <?= $dia['nombre'] ?> (<?= date('d/m/Y', strtotime($dia['ymd'])) ?>)<?= $es_finde ? ' · TIEMPO EXTRA' : '' ?>
                </td>
            </tr>
            <tr>
                <?php foreach ($armadores as $arm): ?>
                    <td class="col-hdr">Modelo</td>
                    <td class="col-hdr" style="width:65px; text-align:right;">Cantidad</td>
                    <td class="col-hdr" style="width:95px; text-align:center;">Estatus</td>
                <?php endforeach; ?>
            </tr>

            <?php if ($max_filas === 0): ?>
                <tr>
                    <?php foreach ($armadores as $arm):
                        $uid = intval($arm['id']);
                        $nl = $no_lab[$uid][$dia['ymd']] ?? ($no_lab[0][$dia['ymd']] ?? null);
                    ?>
                        <td colspan="3" class="sin-asig"><?= $nl ? 'No laborado · ' . htmlspecialchars($nl) : 'Sin asignación' ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php else: ?>
                <?php for ($i = 0; $i < $max_filas; $i++): ?>
                <tr>
                    <?php foreach ($armadores as $arm):
                        $uid = intval($arm['id']);
                        $item = $grid[$uid][$dia['ymd']][$i] ?? null;
                        if ($item):
                            $comp = ($item['estatus'] === 'Completado');
                    ?>
                            <td><?= htmlspecialchars($item['modelo']) ?></td>
                            <td class="num"><?= intval($item['cantidad']) ?></td>
                            <td class="<?= $comp ? 'st-comp' : 'st-proc' ?>"><?= $comp ? 'Completo' : 'En Proceso' ?></td>
                        <?php else: ?>
                            <td>&nbsp;</td>
                            <td>&nbsp;</td>
                            <td>&nbsp;</td>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
                <?php endfor; ?>
            <?php endif; ?>

            <!-- Subtotal del día -->
            <tr>
                <?php foreach ($armadores as $arm):
                    $uid = intval($arm['id']);
                    $sum_dia = 0;
                    foreach ($grid[$uid][$dia['ymd']] ?? [] as $it) $sum_dia += intval($it['cantidad']);
                ?>
                    <td class="row-sub">Total <?= $dia['nombre'] ?></td>
                    <td class="row-sub-val"><?= $sum_dia ?></td>
                    <td class="row-sub">&nbsp;</td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>

        <!-- Cierre Semanal -->
        <tr>
            <td colspan="<?= $total_cols ?>" style="height:8px; background:#ffffff; border-left:none; border-right:none;"></td>
        </tr>
        <tr>
            <?php foreach ($armadores as $arm):
                $uid = intval($arm['id']);
            ?>
                <td class="cierre-lbl">Total de Producción de la Semana</td>
                <td class="cierre-asig"><?= number_format($totales[$uid]['asignado']) ?></td>
                <td class="cierre-lbl">pzas asignadas</td>
            <?php endforeach; ?>
        </tr>
        <tr>
            <?php foreach ($armadores as $arm):
                $uid = intval($arm['id']);
            ?>
                <td class="cierre-lbl">Logrado</td>
                <td class="cierre-logr"><?= number_format($totales[$uid]['logrado']) ?></td>
                <td class="cierre-lbl">pzas completadas</td>
            <?php endforeach; ?>
        </tr>
        <tr>
            <?php foreach ($armadores as $arm):
                $uid = intval($arm['id']);
                $obj = max(1, $totales[$uid]['meta']);
                $pct = round(($totales[$uid]['logrado'] / $obj) * 100);
            ?>
                <td class="cierre-lbl">% de Avance (vs Objetivo <?= $totales[$uid]['meta'] ?>)</td>
                <td class="cierre-pct"><?= $pct ?>%</td>
                <td class="cierre-lbl">&nbsp;</td>
            <?php endforeach; ?>
        </tr>
    </tbody>
</table>

</body>
</html>
