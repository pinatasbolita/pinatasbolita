<?php
$cn = $conexion ?? $conn ?? $mysqli ?? null;
if (!$cn) {
    echo '<div class="p-4 bg-red-50 text-red-700 rounded-lg font-bold">Error: sin conexión a la base de datos.</div>';
    return;
}

// Fecha de arranque oficial: Lunes 4 de enero de 2027
$FECHA_INICIO_REG = '2027-01-04';
$ts_inicio_reg    = strtotime($FECHA_INICIO_REG);
$ts_lunes_hoy     = strtotime('monday this week');
$offset_min       = (int)round(($ts_inicio_reg - $ts_lunes_hoy) / 604800);
$offset_default   = max(0, $offset_min);
$offset_sem       = isset($_GET['sem']) ? max($offset_min, (int)$_GET['sem']) : $offset_default;
$ts_lunes         = strtotime('monday this week ' . ($offset_sem >= 0 ? "+{$offset_sem}" : $offset_sem) . ' weeks');
$ts_domingo       = strtotime('+6 days', $ts_lunes);
$puede_anterior   = ($offset_sem > $offset_min);

$semana_inicio = date('Y-m-d', $ts_lunes);
$semana_fin    = date('Y-m-d', $ts_domingo);
$meses = [
    '01'=>'Ene','02'=>'Feb','03'=>'Mar','04'=>'Abr','05'=>'May','06'=>'Jun',
    '07'=>'Jul','08'=>'Ago','09'=>'Sep','10'=>'Oct','11'=>'Nov','12'=>'Dic'
];
$rango_label = date('d', $ts_lunes) . ' ' . $meses[date('m', $ts_lunes)]
             . ' al ' . date('d', $ts_domingo) . ' ' . $meses[date('m', $ts_domingo)]
             . ' ' . date('Y', $ts_domingo);

$dias_normal = [
    'lunes'     => 'Lunes',
    'martes'    => 'Martes',
    'miercoles' => 'Miércoles',
    'jueves'    => 'Jueves',
    'viernes'   => 'Viernes',
];
$dias_extra = [
    'sabado'  => 'Sábado',
    'domingo' => 'Domingo',
];

$metas_diarias = [
    'Mariela' => 22,
    'Jesica'  => 22,
    'Liliana' => 22,
    'Martha'  => 20,
];
$empleados_normal = array_keys($metas_diarias);
$empleados_extra  = ['Mariela', 'Jesica', 'Liliana', 'Martha', 'Verónica', 'Monserrat'];

// Materiales vinculados directo a inventario_materiales / material_compras
$materiales_emp = [
    6 => ['nombre' => 'Minagris', 'unidad' => 'paquete'],
    7 => ['nombre' => 'Kraft',    'unidad' => 'paquete'],
    1 => ['nombre' => 'Pasta',    'unidad' => 'otro'],
];

$mensaje_ok  = '';
$mensaje_err = '';

// Guardado transaccional de producción semanal
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['guardar_empapelado'])) {
    $sem_post = $_POST['semana_inicio'] ?? $semana_inicio;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sem_post) || $sem_post < $FECHA_INICIO_REG) {
        $mensaje_err = 'Semana inválida para registro.';
    } else {
        $cn->begin_transaction();
        try {
            $stmtP = $cn->prepare(
                "INSERT INTO empapelado_produccion
                    (semana_inicio, empleado, tipo_turno, lunes, martes, miercoles, jueves, viernes, sabado, domingo)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    lunes=VALUES(lunes), martes=VALUES(martes), miercoles=VALUES(miercoles),
                    jueves=VALUES(jueves), viernes=VALUES(viernes), sabado=VALUES(sabado), domingo=VALUES(domingo)"
            );
            if (!$stmtP) {
                throw new Exception('Error preparando consulta de producción: ' . $cn->error);
            }

            // Turno Normal (estrictamente Lun-Vie)
            $tipo = 'normal';
            foreach ($empleados_normal as $emp) {
                $lu = max(0, (int)($_POST['prod']['normal'][$emp]['lunes'] ?? 0));
                $ma = max(0, (int)($_POST['prod']['normal'][$emp]['martes'] ?? 0));
                $mi = max(0, (int)($_POST['prod']['normal'][$emp]['miercoles'] ?? 0));
                $ju = max(0, (int)($_POST['prod']['normal'][$emp]['jueves'] ?? 0));
                $vi = max(0, (int)($_POST['prod']['normal'][$emp]['viernes'] ?? 0));
                $sa = 0;
                $do = 0;
                $stmtP->bind_param('sssiiiiiii', $sem_post, $emp, $tipo, $lu, $ma, $mi, $ju, $vi, $sa, $do);
                if (!$stmtP->execute()) {
                    throw new Exception($stmtP->error);
                }
            }

            // Tiempo Extra / Acuerdo Especial (estrictamente Sáb-Dom)
            $tipo = 'extra';
            foreach ($empleados_extra as $emp) {
                $lu = 0;
                $ma = 0;
                $mi = 0;
                $ju = 0;
                $vi = 0;
                $sa = max(0, (int)($_POST['prod']['extra'][$emp]['sabado'] ?? 0));
                $do = max(0, (int)($_POST['prod']['extra'][$emp]['domingo'] ?? 0));
                $stmtP->bind_param('sssiiiiiii', $sem_post, $emp, $tipo, $lu, $ma, $mi, $ju, $vi, $sa, $do);
                if (!$stmtP->execute()) {
                    throw new Exception($stmtP->error);
                }
            }
            $stmtP->close();

            $cn->commit();
            $mensaje_ok = 'Producción semanal de Empapelado guardada correctamente.';
        } catch (Exception $e) {
            $cn->rollback();
            $mensaje_err = 'Error al guardar: ' . $e->getMessage();
        }
    }
}

// Lectura de producción de la semana
$datos_prod = ['normal' => [], 'extra' => []];
$stmt = $cn->prepare("SELECT empleado, tipo_turno, lunes, martes, miercoles, jueves, viernes, sabado, domingo FROM empapelado_produccion WHERE semana_inicio = ?");
$stmt->bind_param('s', $semana_inicio);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $datos_prod[$r['tipo_turno']][$r['empleado']] = $r;
}
$stmt->close();

// Lectura automática de material comprado en la semana + saldo inicial registrado
$datos_mat = [];
$nombre_a_id = [];
foreach ($materiales_emp as $mid => $info) {
    $datos_mat[$mid] = ['cantidad' => 0.0, 'monto' => 0.0, 'saldo_ini' => 0.0];
    $nombre_a_id[$info['nombre']] = $mid;
}
$stmt = $cn->prepare(
    "SELECT material_id, COALESCE(SUM(cantidad), 0) AS tot_cant, COALESCE(SUM(subtotal), 0) AS tot_monto
     FROM material_compras
     WHERE deleted_at IS NULL
       AND material_id IN (6, 7, 1)
       AND DATE(fecha_compra) BETWEEN ? AND ?
     GROUP BY material_id"
);
$stmt->bind_param('ss', $semana_inicio, $semana_fin);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $mid = (int)$r['material_id'];
    if (isset($datos_mat[$mid])) {
        $datos_mat[$mid]['cantidad'] = (float)$r['tot_cant'];
        $datos_mat[$mid]['monto']    = (float)$r['tot_monto'];
    }
}
$stmt->close();

// Sumar saldo inicial / arrastre de empapelado_materiales para la semana
$stmt = $cn->prepare("SELECT material, monto FROM empapelado_materiales WHERE semana_inicio = ?");
$stmt->bind_param('s', $semana_inicio);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    if (isset($nombre_a_id[$r['material']])) {
        $mid = $nombre_a_id[$r['material']];
        $ini = (float)$r['monto'];
        $datos_mat[$mid]['saldo_ini'] = $ini;
        $datos_mat[$mid]['monto']    += $ini;
    }
}
$stmt->close();

// Totales y Metas iniciales
$tot_normal_dia    = array_fill_keys(array_keys($dias_normal), 0);
$tot_extra_dia     = array_fill_keys(array_keys($dias_extra), 0);
$total_normal      = 0;
$total_extra       = 0;
$meta_total_normal = 0;

foreach ($empleados_normal as $emp) {
    $meta_total_normal += ($metas_diarias[$emp] * 5);
    foreach (array_keys($dias_normal) as $d) {
        $v = (int)($datos_prod['normal'][$emp][$d] ?? 0);
        $tot_normal_dia[$d] += $v;
        $total_normal += $v;
    }
}
foreach ($empleados_extra as $emp) {
    foreach (array_keys($dias_extra) as $d) {
        $v = (int)($datos_prod['extra'][$emp][$d] ?? 0);
        $tot_extra_dia[$d] += $v;
        $total_extra += $v;
    }
}
$total_bolitas    = $total_normal + $total_extra;
$dif_total_normal = $total_normal - $meta_total_normal;

$total_material = 0.0;
foreach ($datos_mat as $dm) {
    $total_material += $dm['monto'];
}
$costo_por_bolita = $total_bolitas > 0 ? ($total_material / $total_bolitas) : 0.0;
?>

<div class="space-y-5">
    <!-- Encabezado y Navegación Semanal -->
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-xl font-extrabold text-[#6a0973]">Empapelado</h2>
            <p class="text-xs text-slate-500">Producción semanal de bolitas (Lun&ndash;Vie Normal &middot; Sáb&ndash;Dom Extra / Acuerdo Especial) cruzada automáticamente con Compras</p>
        </div>
        <div class="flex items-center gap-2">
            <?php if ($puede_anterior): ?>
                <a href="index.php?modulo=empapelado&sem=<?= $offset_sem - 1 ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-sm font-bold text-slate-700">&larr; Anterior</a>
            <?php else: ?>
                <span class="px-3 py-1.5 rounded-lg bg-slate-50 text-sm font-bold text-slate-300 cursor-not-allowed">&larr; Anterior</span>
            <?php endif; ?>
            <span class="px-3 py-1.5 rounded-lg bg-purple-50 text-[#6a0973] text-sm font-extrabold border border-purple-200">
                Semana del <?= htmlspecialchars($rango_label) ?>
            </span>
            <a href="index.php?modulo=empapelado&sem=<?= $offset_sem + 1 ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-sm font-bold text-slate-700">Siguiente &rarr;</a>
        </div>
    </div>

    <?php if ($mensaje_ok): ?>
        <div class="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold">
            <?= htmlspecialchars($mensaje_ok) ?>
        </div>
    <?php endif; ?>
    <?php if ($mensaje_err): ?>
        <div class="p-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm font-bold">
            <?= htmlspecialchars($mensaje_err) ?>
        </div>
    <?php endif; ?>

    <!-- Tarjetas Resumen -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs font-bold text-slate-500 uppercase">Total Bolitas Semana</div>
            <div id="kpi-total-bolitas" class="text-2xl font-extrabold text-slate-900 mt-1"><?= number_format($total_bolitas) ?></div>
            <div class="text-xs text-slate-500 mt-0.5">Normal: <b id="kpi-total-normal"><?= number_format($total_normal) ?></b> (meta <?= number_format($meta_total_normal) ?>) &middot; Extra: <b id="kpi-total-extra"><?= number_format($total_extra) ?></b></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs font-bold text-slate-500 uppercase">Material Registrado (Compras)</div>
            <div class="text-2xl font-extrabold text-[#6a0973] mt-1">$<?= number_format($total_material, 2) ?></div>
            <div class="text-xs text-slate-500 mt-0.5">Minagris + Kraft + Pasta</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs font-bold text-slate-500 uppercase">Costo Material / Bolita</div>
            <div id="kpi-costo-bolita" class="text-2xl font-extrabold text-emerald-700 mt-1">$<?= number_format($costo_por_bolita, 2) ?></div>
            <div class="text-xs text-slate-500 mt-0.5">Promedio semanal MXN</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4 flex items-center justify-center">
            <button type="submit" form="formEmpapelado" style="background-color:#6a0973;color:#ffffff;" class="w-full py-3 px-4 rounded-lg text-sm font-extrabold hover:opacity-90 cursor-pointer shadow-sm">
                Guardar Semana
            </button>
        </div>
    </div>

    <form id="formEmpapelado" method="POST" action="index.php?modulo=empapelado&sem=<?= $offset_sem ?>" class="space-y-5">
        <input type="hidden" name="guardar_empapelado" value="1">
        <input type="hidden" name="semana_inicio" value="<?= htmlspecialchars($semana_inicio) ?>">

        <!-- Tabla 1: Turno Normal (Lunes a Viernes) -->
        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
            <div class="px-4 py-3 bg-slate-50 border-b border-slate-200">
                <h3 class="text-sm font-extrabold text-slate-800 uppercase">Producción de Bolitas &mdash; Turno Normal (Lunes a Viernes)</h3>
                <span class="text-xs font-bold text-slate-500">Estándar diario: Mariela, Jesica y Liliana (22) &middot; Martha (20) &mdash; Meta semanal: 430</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm border-collapse">
                    <thead>
                        <tr class="bg-slate-100 text-slate-700 text-xs uppercase border-b border-slate-200">
                            <th class="py-2.5 px-3 text-left font-extrabold w-44">Empleado</th>
                            <?php foreach ($dias_normal as $d_key => $lbl): ?>
                                <th class="py-2 px-2 text-center font-extrabold">
                                    <div><?= $lbl ?></div>
                                    <button type="button" onclick="llenarDiaEmpapelado('<?= $d_key ?>')" style="background-color:#09cddb;color:#0f172a;" class="mt-1 px-2 py-0.5 rounded text-[10px] font-extrabold hover:opacity-90 cursor-pointer">
                                        Llenar
                                    </button>
                                </th>
                            <?php endforeach; ?>
                            <th class="py-2.5 px-3 text-center font-extrabold bg-purple-50 text-[#6a0973]">Total</th>
                            <th class="py-2.5 px-3 text-center font-extrabold text-slate-600">Meta Sem.</th>
                            <th class="py-2.5 px-3 text-center font-extrabold text-slate-600">Dif.</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <?php foreach ($empleados_normal as $emp):
                            $fila_tot = 0;
                            $meta_dia = $metas_diarias[$emp];
                            $meta_sem = $meta_dia * 5;
                        ?>
                        <tr class="hover:bg-slate-50 fila-normal" data-meta-sem="<?= $meta_sem ?>">
                            <td class="py-2 px-3 font-bold text-slate-900">
                                <?= htmlspecialchars($emp) ?>
                                <span class="text-[11px] font-semibold text-slate-400 ml-1">(<?= $meta_dia ?>/d)</span>
                            </td>
                            <?php foreach (array_keys($dias_normal) as $d):
                                $val = (int)($datos_prod['normal'][$emp][$d] ?? 0);
                                $fila_tot += $val;
                            ?>
                            <td class="py-1.5 px-1.5 text-center">
                                <input type="number" min="0" data-dia="<?= $d ?>" data-meta="<?= $meta_dia ?>" oninput="recalcularEmpapelado()" name="prod[normal][<?= htmlspecialchars($emp) ?>][<?= $d ?>]" value="<?= $val > 0 ? $val : '' ?>" placeholder="0" class="input-normal-emp w-20 text-center py-1 px-2 border border-slate-300 rounded-md text-sm font-semibold focus:outline-none focus:border-[#6a0973]">
                            </td>
                            <?php endforeach; ?>
                            <?php
                                $dif = $fila_tot - $meta_sem;
                                $dif_cls = $dif > 0 ? 'text-emerald-700' : ($dif < 0 ? 'text-rose-600' : 'text-slate-500');
                                $dif_txt = $dif > 0 ? ('+' . $dif) : (string)$dif;
                            ?>
                            <td class="py-2 px-3 text-center font-extrabold text-[#6a0973] bg-purple-50/60 tot-fila-normal"><?= number_format($fila_tot) ?></td>
                            <td class="py-2 px-3 text-center font-bold text-slate-500"><?= number_format($meta_sem) ?></td>
                            <td class="py-2 px-3 text-center font-extrabold <?= $dif_cls ?> dif-fila-normal"><?= $dif_txt ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <?php
                            $dif_tot_cls = $dif_total_normal > 0 ? 'text-emerald-700' : ($dif_total_normal < 0 ? 'text-rose-600' : 'text-slate-600');
                            $dif_tot_txt = $dif_total_normal > 0 ? ('+' . $dif_total_normal) : (string)$dif_total_normal;
                        ?>
                        <tr class="bg-slate-100 font-extrabold text-slate-900 border-t-2 border-slate-300">
                            <td class="py-2.5 px-3">Total Normal</td>
                            <?php foreach (array_keys($dias_normal) as $d): ?>
                                <td id="tot-normal-<?= $d ?>" class="py-2.5 px-2 text-center"><?= number_format($tot_normal_dia[$d]) ?></td>
                            <?php endforeach; ?>
                            <td id="tot-normal-sem" class="py-2.5 px-3 text-center bg-purple-100 text-[#6a0973]"><?= number_format($total_normal) ?></td>
                            <td class="py-2.5 px-3 text-center text-slate-600"><?= number_format($meta_total_normal) ?></td>
                            <td id="dif-normal-sem" class="py-2.5 px-3 text-center <?= $dif_tot_cls ?>"><?= $dif_tot_txt ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Fila inferior: Tiempo Extra (Sáb-Dom) + Material Ocupado (automático desde Compras) -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-start">
            <!-- Tabla 2: Tiempo Extra / Acuerdo Especial (Sábado y Domingo) -->
            <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div class="px-4 py-3 bg-amber-50 border-b border-amber-200">
                    <h3 class="text-sm font-extrabold text-amber-900 uppercase">Tiempo Extra / Acuerdo Especial (Sábado y Domingo)</h3>
                    <span class="text-xs font-bold text-amber-700">Equipo base + Verónica y Monserrat</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm border-collapse">
                        <thead>
                            <tr class="bg-slate-100 text-slate-700 text-xs uppercase border-b border-slate-200">
                                <th class="py-2.5 px-3 text-left font-extrabold">Empleado</th>
                                <th class="py-2.5 px-2 text-center font-extrabold bg-amber-100/70 text-amber-900">Sábado</th>
                                <th class="py-2.5 px-2 text-center font-extrabold bg-amber-100/70 text-amber-900">Domingo</th>
                                <th class="py-2.5 px-3 text-center font-extrabold bg-amber-50 text-amber-900">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <?php foreach ($empleados_extra as $emp):
                                $fila_tot = 0;
                            ?>
                            <tr class="hover:bg-slate-50 fila-extra">
                                <td class="py-2 px-3 font-bold text-slate-900"><?= htmlspecialchars($emp) ?></td>
                                <?php foreach (array_keys($dias_extra) as $d):
                                    $val = (int)($datos_prod['extra'][$emp][$d] ?? 0);
                                    $fila_tot += $val;
                                ?>
                                <td class="py-1.5 px-2 text-center bg-amber-50/30">
                                    <input type="number" min="0" data-dia-extra="<?= $d ?>" oninput="recalcularEmpapelado()" name="prod[extra][<?= htmlspecialchars($emp) ?>][<?= $d ?>]" value="<?= $val > 0 ? $val : '' ?>" placeholder="0" class="input-extra-emp w-20 text-center py-1 px-2 border border-slate-300 rounded-md text-sm font-semibold focus:outline-none focus:border-amber-600">
                                </td>
                                <?php endforeach; ?>
                                <td class="py-2 px-3 text-center font-extrabold text-amber-900 bg-amber-50/60 tot-fila-extra"><?= number_format($fila_tot) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr class="bg-slate-100 font-extrabold text-slate-900 border-t-2 border-slate-300">
                                <td class="py-2.5 px-3">Total Extra</td>
                                <td id="tot-extra-sabado" class="py-2.5 px-2 text-center"><?= number_format($tot_extra_dia['sabado']) ?></td>
                                <td id="tot-extra-domingo" class="py-2.5 px-2 text-center"><?= number_format($tot_extra_dia['domingo']) ?></td>
                                <td id="tot-extra-sem" class="py-2.5 px-3 text-center bg-amber-100 text-amber-900"><?= number_format($total_extra) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- Tabla 3: Material Ocupado (automático desde Compras) -->
            <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-800 uppercase">Material Registrado en la Semana</h3>
                        <span class="text-xs font-bold text-slate-500">Automático desde el módulo de Compras</span>
                    </div>
                    <a href="index.php?modulo=compras" class="px-3 py-1.5 rounded-lg bg-slate-200 hover:bg-slate-300 text-xs font-extrabold text-slate-800">
                        Ir a Compras &rarr;
                    </a>
                </div>
                <table class="w-full text-sm border-collapse">
                    <thead>
                        <tr class="bg-slate-100 text-slate-700 text-xs uppercase border-b border-slate-200">
                            <th class="py-2.5 px-4 text-left font-extrabold">Material</th>
                            <th class="py-2.5 px-3 text-center font-extrabold">Cant.</th>
                            <th class="py-2.5 px-4 text-right font-extrabold">Monto ($ MXN)</th>
                            <th class="py-2.5 px-4 text-right font-extrabold">Costo / Bolita</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <?php foreach ($materiales_emp as $mid => $info):
                            $cant = $datos_mat[$mid]['cantidad'];
                            $m    = $datos_mat[$mid]['monto'];
                            $unit = $total_bolitas > 0 ? ($m / $total_bolitas) : 0;
                        ?>
                        <tr class="fila-mat" data-monto="<?= number_format($m, 2, '.', '') ?>">
                            <td class="py-2.5 px-4 font-bold text-slate-900"><?= htmlspecialchars($info['nombre']) ?><?php if ($datos_mat[$mid]['saldo_ini'] > 0): ?><div class="text-[11px] font-semibold text-purple-700">Incl. saldo inicial: $<?= number_format($datos_mat[$mid]['saldo_ini'], 2) ?></div><?php endif; ?></td>
                            <td class="py-2.5 px-3 text-center text-slate-600 font-semibold">
                                <?= $cant > 0 ? rtrim(rtrim(number_format($cant, 2), '0'), '.') : '0' ?>
                            </td>
                            <td class="py-2.5 px-4 text-right font-bold text-slate-900">$<?= number_format($m, 2) ?></td>
                            <td class="py-2.5 px-4 text-right font-bold text-slate-700 unit-mat-emp">$<?= number_format($unit, 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="bg-purple-50 font-extrabold text-[#6a0973] border-t-2 border-purple-200">
                            <td class="py-2.5 px-4" colspan="2">Total Material</td>
                            <td class="py-2.5 px-4 text-right">$<?= number_format($total_material, 2) ?></td>
                            <td id="foot-costo-bolita" class="py-2.5 px-4 text-right">$<?= number_format($costo_por_bolita, 2) ?> / bolita</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div>
            <button type="submit" style="background-color:#6a0973;color:#ffffff;" class="px-6 py-2.5 rounded-lg text-sm font-extrabold hover:opacity-90 cursor-pointer shadow-sm">
                Guardar Semana
            </button>
        </div>
    </form>
</div>

<script>
const META_TOTAL_NORMAL = <?= (int)$meta_total_normal ?>;
const TOTAL_MATERIAL_SEM = <?= number_format($total_material, 2, '.', '') ?>;

function llenarDiaEmpapelado(dia) {
    document.querySelectorAll('.input-normal-emp[data-dia="' + dia + '"]').forEach(function(inp) {
        if (inp.value === '' || parseInt(inp.value, 10) === 0) {
            inp.value = inp.getAttribute('data-meta');
        }
    });
    recalcularEmpapelado();
}

function fmtNum(n) {
    return n.toLocaleString('en-US');
}
function fmtMoney(n) {
    return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function recalcularEmpapelado() {
    const diasNormal = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes'];
    const totDiaN = { lunes: 0, martes: 0, miercoles: 0, jueves: 0, viernes: 0 };
    let totalNormal = 0;

    document.querySelectorAll('.fila-normal').forEach(function(tr) {
        let suma = 0;
        const metaSem = parseInt(tr.getAttribute('data-meta-sem'), 10) || 0;
        tr.querySelectorAll('.input-normal-emp').forEach(function(inp) {
            const v = Math.max(0, parseInt(inp.value, 10) || 0);
            const d = inp.getAttribute('data-dia');
            suma += v;
            totDiaN[d] += v;
        });
        totalNormal += suma;
        tr.querySelector('.tot-fila-normal').textContent = fmtNum(suma);
        const dif = suma - metaSem;
        const difEl = tr.querySelector('.dif-fila-normal');
        difEl.textContent = dif > 0 ? ('+' + dif) : String(dif);
        difEl.className = 'py-2 px-3 text-center font-extrabold dif-fila-normal ' + (dif > 0 ? 'text-emerald-700' : (dif < 0 ? 'text-rose-600' : 'text-slate-500'));
    });

    diasNormal.forEach(function(d) {
        document.getElementById('tot-normal-' + d).textContent = fmtNum(totDiaN[d]);
    });
    document.getElementById('tot-normal-sem').textContent = fmtNum(totalNormal);
    const difTot = totalNormal - META_TOTAL_NORMAL;
    const difTotEl = document.getElementById('dif-normal-sem');
    difTotEl.textContent = difTot > 0 ? ('+' + difTot) : String(difTot);
    difTotEl.className = 'py-2.5 px-3 text-center ' + (difTot > 0 ? 'text-emerald-700' : (difTot < 0 ? 'text-rose-600' : 'text-slate-600'));

    // Tiempo Extra
    const totDiaE = { sabado: 0, domingo: 0 };
    let totalExtra = 0;
    document.querySelectorAll('.fila-extra').forEach(function(tr) {
        let suma = 0;
        tr.querySelectorAll('.input-extra-emp').forEach(function(inp) {
            const v = Math.max(0, parseInt(inp.value, 10) || 0);
            const d = inp.getAttribute('data-dia-extra');
            suma += v;
            totDiaE[d] += v;
        });
        totalExtra += suma;
        tr.querySelector('.tot-fila-extra').textContent = fmtNum(suma);
    });
    document.getElementById('tot-extra-sabado').textContent = fmtNum(totDiaE.sabado);
    document.getElementById('tot-extra-domingo').textContent = fmtNum(totDiaE.domingo);
    document.getElementById('tot-extra-sem').textContent = fmtNum(totalExtra);

    const totalBolitas = totalNormal + totalExtra;

    // Recalcular Costo / Bolita con los montos jalados de Compras
    document.querySelectorAll('.fila-mat').forEach(function(tr) {
        const m = parseFloat(tr.getAttribute('data-monto')) || 0;
        const unit = totalBolitas > 0 ? (m / totalBolitas) : 0;
        tr.querySelector('.unit-mat-emp').textContent = fmtMoney(unit);
    });
    const costoBolita = totalBolitas > 0 ? (TOTAL_MATERIAL_SEM / totalBolitas) : 0;

    document.getElementById('kpi-total-bolitas').textContent = fmtNum(totalBolitas);
    document.getElementById('kpi-total-normal').textContent = fmtNum(totalNormal);
    document.getElementById('kpi-total-extra').textContent = fmtNum(totalExtra);
    document.getElementById('kpi-costo-bolita').textContent = fmtMoney(costoBolita);
    document.getElementById('foot-costo-bolita').textContent = fmtMoney(costoBolita) + ' / bolita';
}
</script>
