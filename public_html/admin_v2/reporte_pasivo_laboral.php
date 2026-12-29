<?php
require_once __DIR__ . '/includes/session_init.php';
if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true || ($_SESSION['admin_rol'] ?? '') !== 'superadmin') {
    http_response_code(403);
    exit('Acceso denegado');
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

$fecha_corte = trim($_GET['fecha_corte'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_corte)) {
    $fecha_corte = date('Y-m-d');
}
$incluir_20 = intval($_GET['incluir_20'] ?? 0) === 1;
$export_csv = isset($_GET['export']) && $_GET['export'] === 'csv';

$anio_corte     = (int)substr($fecha_corte, 0, 4);
$salario_minimo = ($anio_corte >= 2027) ? 348.12 : 315.04;
$tope_prima_dia = round($salario_minimo * 2, 2);

$dt_corte    = new DateTime($fecha_corte);
$inicio_anio = new DateTime($anio_corte . '-01-01');

// Empleados activos ordenados alfabéticamente
$sql = "
    SELECT id, nombre, apellido_paterno, apellido_materno, posicion_actual, fecha_ingreso, salario
    FROM empleados
    WHERE deleted_at IS NULL AND (fecha_salida IS NULL OR fecha_salida = '')
    ORDER BY nombre ASC, apellido_paterno ASC
";
$res = $conexion->query($sql);

$filas = [];
$totales = [
    'salario_diario'  => 0.0,
    'dias_pend'       => 0.0,
    'aguinaldo'       => 0.0,
    'vacaciones'      => 0.0,
    'prima_vac'       => 0.0,
    'prima_ant_ren'   => 0.0,
    'total_finiquito' => 0.0,
    'indemnizacion'   => 0.0,
    'prima_ant_liq'   => 0.0,
    'veinte_dias'     => 0.0,
    'total_liq'       => 0.0,
];

$stmt_sal = $conexion->prepare("SELECT salario_semanal FROM empleado_salarios_historial WHERE empleado_id = ? AND fecha_inicio <= ? ORDER BY fecha_inicio DESC, id DESC LIMIT 1");
$stmt_nom = $conexion->prepare("SELECT MAX(semana_fin) AS ult_fin FROM empleado_pagos WHERE empleado_id = ? AND tipo_pago = 'nomina' AND deleted_at IS NULL AND semana_inicio <= ?");
$stmt_ag  = $conexion->prepare("SELECT COALESCE(SUM(monto_neto), 0) AS pagado FROM empleado_pagos WHERE empleado_id = ? AND tipo_pago = 'aguinaldo' AND deleted_at IS NULL AND (anio_correspondiente = ? OR (anio_correspondiente IS NULL AND YEAR(fecha_pago) = ?))");
$stmt_vac = $conexion->prepare("SELECT fecha_inicio, fecha_fin FROM empleado_ausencias WHERE empleado_id = ? AND tipo = 'vacaciones' AND deleted_at IS NULL AND fecha_fin >= ? AND fecha_inicio <= ?");

while ($emp = $res->fetch_assoc()) {
    $eid = (int)$emp['id'];

    // Salario vigente a la fecha de corte
    $stmt_sal->bind_param('is', $eid, $fecha_corte);
    $stmt_sal->execute();
    $r_sal = $stmt_sal->get_result()->fetch_assoc();
    $sal_sem = $r_sal ? floatval($r_sal['salario_semanal']) : floatval($emp['salario']);
    $sal_dia = round($sal_sem / 7, 2);

    // Antigüedad
    $f_ing  = $emp['fecha_ingreso'] ?: $fecha_corte;
    $dt_ing = new DateTime($f_ing);
    $dt_sal = ($dt_corte < $dt_ing) ? clone $dt_ing : clone $dt_corte;
    $dias_totales  = (int)$dt_ing->diff($dt_sal)->days + 1;
    $anios_exactos = round($dias_totales / 365.0, 4);

    // Días trabajados pendientes desde última nómina pagada
    $stmt_nom->bind_param('is', $eid, $fecha_corte);
    $stmt_nom->execute();
    $r_nom = $stmt_nom->get_result()->fetch_assoc();
    $dias_pend = 0;
    if (!empty($r_nom['ult_fin'])) {
        $dt_ult = new DateTime($r_nom['ult_fin']);
        if ($dt_sal > $dt_ult) {
            $dias_pend = (int)$dt_ult->diff($dt_sal)->days;
        }
    }
    $m_pend = round($dias_pend * $sal_dia, 2);

    // Aguinaldo proporcional menos pagado en BD
    $base_ag   = ($dt_ing > $inicio_anio) ? $dt_ing : $inicio_anio;
    $dias_anio = (int)$base_ag->diff($dt_sal)->days + 1;
    $stmt_ag->bind_param('iii', $eid, $anio_corte, $anio_corte);
    $stmt_ag->execute();
    $r_ag = $stmt_ag->get_result()->fetch_assoc();
    $ag_pagado = round(floatval($r_ag['pagado'] ?? 0), 2);
    $ag_bruto  = round(round(($dias_anio / 365.0) * 15.0, 2) * $sal_dia, 2);
    $m_ag      = max(0.00, round($ag_bruto - $ag_pagado, 2));
    if ($m_ag <= 0.01) $m_ag = 0.00;

    // Vacaciones proporcionales menos tomadas en empleado_ausencias
    $aniv_str = sprintf('%04d-%s', $anio_corte, $dt_ing->format('m-d'));
    $dt_aniv  = DateTime::createFromFormat('Y-m-d', $aniv_str) ?: clone $dt_ing;
    if ($dt_aniv > $dt_sal) $dt_aniv->modify('-1 year');
    if ($dt_aniv < $dt_ing) $dt_aniv = clone $dt_ing;
    $dias_desde_aniv = (int)$dt_aniv->diff($dt_sal)->days + 1;
    $aniv_f = $dt_aniv->format('Y-m-d');

    $stmt_vac->bind_param('iss', $eid, $aniv_f, $fecha_corte);
    $stmt_vac->execute();
    $res_v = $stmt_vac->get_result();
    $vac_tom = 0;
    while ($v = $res_v->fetch_assoc()) {
        $vi = max($aniv_f, $v['fecha_inicio']);
        $vf = min($fecha_corte, $v['fecha_fin']);
        $vac_tom += (int)(new DateTime($vi))->diff(new DateTime($vf))->days + 1;
    }
    $dias_vac_tabla = diasVacacionesLFT($anios_exactos);
    $dias_vac_pend  = max(0, round(round(($dias_desde_aniv / 365.0) * $dias_vac_tabla, 2) - $vac_tom, 2));
    $m_vac          = round($dias_vac_pend * $sal_dia, 2);
    $m_pvac         = round($m_vac * 0.25, 2);

    // Prima de antigüedad
    $base_prima    = min($sal_dia, $tope_prima_dia);
    $dias_prima    = round($anios_exactos * 12.0, 2);
    $m_prima_liq   = round($dias_prima * $base_prima, 2);
    $m_prima_ren   = ($anios_exactos >= 15.0) ? $m_prima_liq : 0.00;

    // Indemnización 90 días y 20 días/año opcional
    $m_indem  = round(90 * $sal_dia, 2);
    $m_20dias = $incluir_20 ? round(round($anios_exactos * 20.0, 2) * $sal_dia, 2) : 0.00;

    // Totales por empleado
    $tot_fin = round($m_pend + $m_ag + $m_vac + $m_pvac + $m_prima_ren, 2);
    $tot_liq = round($m_pend + $m_ag + $m_vac + $m_pvac + $m_indem + $m_prima_liq + $m_20dias, 2);

    $filas[] = [
        'nombre'          => trim($emp['nombre'] . ' ' . $emp['apellido_paterno'] . ' ' . ($emp['apellido_materno'] ?? '')),
        'puesto'          => $emp['posicion_actual'] ?? '',
        'fecha_ingreso'   => $f_ing,
        'anios'           => round($anios_exactos, 2),
        'salario_diario'  => $sal_dia,
        'dias_pend'       => $m_pend,
        'aguinaldo'       => $m_ag,
        'vacaciones'      => $m_vac,
        'prima_vac'       => $m_pvac,
        'prima_ant_ren'   => $m_prima_ren,
        'total_finiquito' => $tot_fin,
        'indemnizacion'   => $m_indem,
        'prima_ant_liq'   => $m_prima_liq,
        'veinte_dias'     => $m_20dias,
        'total_liq'       => $tot_liq,
    ];

    $totales['salario_diario']  += $sal_dia;
    $totales['dias_pend']       += $m_pend;
    $totales['aguinaldo']       += $m_ag;
    $totales['vacaciones']      += $m_vac;
    $totales['prima_vac']       += $m_pvac;
    $totales['prima_ant_ren']   += $m_prima_ren;
    $totales['total_finiquito'] += $tot_fin;
    $totales['indemnizacion']   += $m_indem;
    $totales['prima_ant_liq']   += $m_prima_liq;
    $totales['veinte_dias']     += $m_20dias;
    $totales['total_liq']       += $tot_liq;
}

$stmt_sal->close();
$stmt_nom->close();
$stmt_ag->close();
$stmt_vac->close();

if ($export_csv) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="pasivo_laboral_' . $fecha_corte . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    $cols = ['Empleado', 'Puesto', 'Ingreso', 'Antigüedad (años)', 'Salario Diario', 'Días Pendientes', 'Aguinaldo Pend.', 'Vacaciones', 'Prima Vac. (25%)', 'Total Finiquito (Renuncia)', 'Indemnización (90d)', 'Prima Antigüedad'];
    if ($incluir_20) $cols[] = '20 días/año';
    $cols[] = 'Total Liquidación (Despido)';
    fputcsv($out, $cols);
    foreach ($filas as $f) {
        $row = [$f['nombre'], $f['puesto'], $f['fecha_ingreso'], $f['anios'], $f['salario_diario'], $f['dias_pend'], $f['aguinaldo'], $f['vacaciones'], $f['prima_vac'], $f['total_finiquito'], $f['indemnizacion'], $f['prima_ant_liq']];
        if ($incluir_20) $row[] = $f['veinte_dias'];
        $row[] = $f['total_liq'];
        fputcsv($out, $row);
    }
    $gt = ['GRAN TOTAL (' . count($filas) . ' empleados)', '', '', '', round($totales['salario_diario'],2), round($totales['dias_pend'],2), round($totales['aguinaldo'],2), round($totales['vacaciones'],2), round($totales['prima_vac'],2), round($totales['total_finiquito'],2), round($totales['indemnizacion'],2), round($totales['prima_ant_liq'],2)];
    if ($incluir_20) $gt[] = round($totales['veinte_dias'],2);
    $gt[] = round($totales['total_liq'],2);
    fputcsv($out, $gt);
    fclose($out);
    exit;
}

header('Content-Type: text/html; charset=UTF-8');
$diferencia = round($totales['total_liq'] - $totales['total_finiquito'], 2);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Pasivo Laboral — Piñatas Bolita</title>
<style>
  @page { size: landscape; margin: 12mm; }
  body { font-family: Arial, sans-serif; color: #1e293b; margin: 20px; font-size: 12px; background: #f8fafc; }
  .wrap { max-width: 1320px; margin: 0 auto; background: #fff; padding: 20px 24px; border-radius: 12px; border: 1px solid #e2e8f0; }
  .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #6a0973; padding-bottom: 12px; margin-bottom: 16px; }
  .header img { height: 48px; }
  h1 { font-size: 18px; margin: 0; color: #6a0973; }
  .sub { font-size: 11px; color: #64748b; margin-top: 3px; }
  .toolbar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 14px; margin-bottom: 16px; }
  .toolbar form { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin: 0; }
  .toolbar input[type="date"] { padding: 5px 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; }
  .btn { padding: 7px 12px; border-radius: 6px; border: none; font-weight: bold; font-size: 12px; cursor: pointer; text-decoration: none; display: inline-block; }
  .btn-primary { background: #6a0973; color: #fff; }
  .btn-pink { background: #d90d98; color: #fff; }
  .btn-gray { background: #e2e8f0; color: #334155; }
  .kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 16px; }
  .kpi { border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px; background: #fff; }
  .kpi .lbl { font-size: 10px; text-transform: uppercase; font-weight: bold; color: #64748b; }
  .kpi .val { font-size: 19px; font-weight: 900; margin-top: 4px; color: #0f172a; }
  .kpi.fin { border-left: 4px solid #6a0973; }
  .kpi.liq { border-left: 4px solid #d90d98; }
  .kpi.dif { border-left: 4px solid #c7990f; }
  table { width: 100%; border-collapse: collapse; font-size: 11.5px; }
  th, td { border-bottom: 1px solid #e2e8f0; padding: 7px 6px; text-align: left; }
  th { background: #f1f5f9; font-size: 10px; text-transform: uppercase; color: #475569; }
  th.num, td.num { text-align: right; white-space: nowrap; }
  .col-fin { background: #faf5ff; font-weight: bold; color: #6a0973; }
  .col-liq { background: #fdf2f8; font-weight: bold; color: #be185d; }
  tfoot tr td { border-top: 2px solid #6a0973; background: #f1f5f9; font-weight: 900; font-size: 12px; padding: 9px 6px; color: #0f172a; }
  tfoot tr td.col-fin { background: #f3e8ff; color: #6a0973; }
  tfoot tr td.col-liq { background: #fce7f3; color: #be185d; }
  @media print { .no-print { display: none !important; } body { margin: 0; background: #fff; } .wrap { border: none; padding: 0; } }
</style>
</head>
<body>
<div class="wrap">
  <div class="header">
    <div>
      <h1>PASIVO LABORAL</h1>
      <div class="sub">Piñatas Bolita · Corte al <?= htmlspecialchars($fecha_corte) ?> · Salario mínimo referencia: $<?= number_format($salario_minimo, 2) ?> · Conforme a la LFT</div>
    </div>
    <img src="https://www.pinatasbolita.com/Logo%20Pi%C3%B1atas%20Bolita_A.png" alt="Piñatas Bolita">
  </div>

  <div class="toolbar no-print">
    <form method="GET">
      <label style="font-weight:bold;">Fecha de corte:</label>
      <input type="date" name="fecha_corte" value="<?= htmlspecialchars($fecha_corte) ?>">
      <label style="display:flex; align-items:center; gap:5px; cursor:pointer;">
        <input type="checkbox" name="incluir_20" value="1" <?= $incluir_20 ? 'checked' : '' ?>>
        Incluir 20 días/año en liquidación
      </label>
      <button type="submit" class="btn btn-primary">Calcular</button>
    </form>
    <div style="display:flex; gap:8px;">
      <a href="?fecha_corte=<?= urlencode($fecha_corte) ?>&incluir_20=<?= $incluir_20 ? 1 : 0 ?>&export=csv" class="btn btn-gray">Exportar CSV</a>
      <button type="button" class="btn btn-pink" onclick="window.print()">Imprimir / PDF</button>
      <button type="button" class="btn btn-gray" onclick="window.close(); if(!window.closed) history.back();">Cerrar</button>
    </div>
  </div>

  <div class="kpis">
    <div class="kpi">
      <div class="lbl">Empleados Activos</div>
      <div class="val"><?= count($filas) ?></div>
    </div>
    <div class="kpi fin">
      <div class="lbl">Total Finiquito (Renuncia Voluntaria)</div>
      <div class="val" style="color:#6a0973;">$<?= number_format($totales['total_finiquito'], 2) ?></div>
    </div>
    <div class="kpi liq">
      <div class="lbl">Total Liquidación (Indemnización)</div>
      <div class="val" style="color:#d90d98;">$<?= number_format($totales['total_liq'], 2) ?></div>
    </div>
    <div class="kpi dif">
      <div class="lbl">Costo Adicional por Indemnizar</div>
      <div class="val" style="color:#b45309;">$<?= number_format($diferencia, 2) ?></div>
    </div>
  </div>

  <table>
    <thead>
      <tr>
        <th>Empleado</th>
        <th>Ingreso</th>
        <th class="num">Antig.</th>
        <th class="num">Sal. Diario</th>
        <th class="num">Días Pend.</th>
        <th class="num">Aguinaldo Pend.</th>
        <th class="num">Vacaciones</th>
        <th class="num">Prima Vac.</th>
        <th class="num col-fin">Total Finiquito</th>
        <th class="num">Indem. 90d</th>
        <th class="num">Prima Antig.</th>
        <?php if ($incluir_20): ?><th class="num">20 d/año</th><?php endif; ?>
        <th class="num col-liq">Total Liquidación</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($filas as $f): ?>
      <tr>
        <td><strong><?= htmlspecialchars($f['nombre']) ?></strong><br><span style="font-size:10px;color:#64748b;"><?= htmlspecialchars($f['puesto']) ?></span></td>
        <td><?= htmlspecialchars($f['fecha_ingreso']) ?></td>
        <td class="num"><?= number_format($f['anios'], 2) ?> a</td>
        <td class="num">$<?= number_format($f['salario_diario'], 2) ?></td>
        <td class="num">$<?= number_format($f['dias_pend'], 2) ?></td>
        <td class="num">$<?= number_format($f['aguinaldo'], 2) ?></td>
        <td class="num">$<?= number_format($f['vacaciones'], 2) ?></td>
        <td class="num">$<?= number_format($f['prima_vac'], 2) ?></td>
        <td class="num col-fin">$<?= number_format($f['total_finiquito'], 2) ?></td>
        <td class="num">$<?= number_format($f['indemnizacion'], 2) ?></td>
        <td class="num">$<?= number_format($f['prima_ant_liq'], 2) ?></td>
        <?php if ($incluir_20): ?><td class="num">$<?= number_format($f['veinte_dias'], 2) ?></td><?php endif; ?>
        <td class="num col-liq">$<?= number_format($f['total_liq'], 2) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr>
        <td colspan="3">GRAN TOTAL (<?= count($filas) ?> empleados)</td>
        <td class="num">$<?= number_format($totales['salario_diario'], 2) ?></td>
        <td class="num">$<?= number_format($totales['dias_pend'], 2) ?></td>
        <td class="num">$<?= number_format($totales['aguinaldo'], 2) ?></td>
        <td class="num">$<?= number_format($totales['vacaciones'], 2) ?></td>
        <td class="num">$<?= number_format($totales['prima_vac'], 2) ?></td>
        <td class="num col-fin">$<?= number_format($totales['total_finiquito'], 2) ?></td>
        <td class="num">$<?= number_format($totales['indemnizacion'], 2) ?></td>
        <td class="num">$<?= number_format($totales['prima_ant_liq'], 2) ?></td>
        <?php if ($incluir_20): ?><td class="num">$<?= number_format($totales['veinte_dias'], 2) ?></td><?php endif; ?>
        <td class="num col-liq">$<?= number_format($totales['total_liq'], 2) ?></td>
      </tr>
    </tfoot>
  </table>
</div>
</body>
</html>
